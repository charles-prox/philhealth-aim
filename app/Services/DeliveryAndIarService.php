<?php

namespace App\Services;

use App\Models\InspectionAcceptanceReport;
use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Notifications\PoDeliveryDueAlertNotification;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Facades\Pdf;

class DeliveryAndIarService
{
    /**
     * Extracts max delivery days from strings like "15 days", "15 Working days", "30 calendar days".
     * Defaults to 15 days when not explicitly numeric.
     */
    public function parseDeliveryDays(?string $deliveryPeriod): int
    {
        if ($deliveryPeriod && preg_match('/(\d+)/', $deliveryPeriod, $matches)) {
            $days = (int) $matches[1];
            if ($days > 0 && $days <= 365) {
                return $days;
            }
        }

        return 15;
    }

    /**
     * Records the supplier acknowledgement / PO received date and starts the delivery aging countdown.
     * - LHIO PO: LHIO Admin Designate (from that PR's office), Procurement Officer, or System Admin.
     * - Non-LHIO (Regional Office) PO: Procurement Officer or System Admin once physical signed PO returns.
     */
    public function markServedToSupplier(
        PurchaseOrder $po,
        User $actor,
        string $supplierReceivedDate,
        ?string $supplierReceiverName = null
    ): PurchaseOrder {
        if (!$po->isIssued()) {
            throw new \RuntimeException('Only issued (non-cancelled, non-reserved) PO/JO records can be marked as received by supplier.');
        }

        if (!$po->isPoApprovedForDelivery()) {
            throw new \RuntimeException("{$po->order_type} {$po->po_number} must finish CU → Budget → MSD → RVP approval before delivery aging can begin.");
        }

        $po->loadMissing('folder.office');
        $isLhio = (bool) $po->folder?->isFromLhio();
        $isAdminOrProc = $actor->hasAnyRole(['System Admin', 'Procurement Officer']);

        if ($isLhio) {
            $isOwnLhioDesignate = $actor->hasRole('Admin Designate')
                && ((int) $actor->office_id === (int) $po->folder?->office_id || (int) $actor->id === (int) $po->folder?->created_by_id);
            if (!$isAdminOrProc && !$isOwnLhioDesignate) {
                throw new \RuntimeException('For LHIO POs, only the LHIO Admin Designate (from the requesting office), Procurement Officer, or System Admin may record the supplier receipt date.');
            }
        } else {
            if (!$isAdminOrProc) {
                throw new \RuntimeException('For Regional/Non-LHIO POs, only the Procurement Officer or System Admin may record the supplier receipt date after the physical signed PO is returned.');
            }
        }

        $receivedDate = Carbon::parse($supplierReceivedDate, 'Asia/Manila')->startOfDay();
        $maxDays = $this->parseDeliveryDays($po->delivery_period);
        $dueDate = $receivedDate->copy()->addDays($maxDays);

        $updated = DB::transaction(function () use ($po, $actor, $receivedDate, $supplierReceiverName, $maxDays, $dueDate) {
            $po->update([
                'served_to_supplier_at' => now('Asia/Manila'),
                'served_by_id' => $actor->employee_id,
                'supplier_received_at' => $receivedDate->toDateString(),
                'supplier_receiver_name' => $supplierReceiverName ? trim($supplierReceiverName) : null,
                'delivery_max_days' => $maxDays,
                'delivery_due_date' => $dueDate->toDateString(),
                'delivery_status' => 'SERVED_TO_SUPPLIER',
            ]);

            $receiverNote = $supplierReceiverName ? " (signed by {$supplierReceiverName})" : '';
            ProcurementLog::create([
                'procurement_folder_id' => $po->folder_id,
                'action' => 'PO_SERVED_TO_SUPPLIER',
                'actor_id' => $actor->employee_id,
                'remarks' => "{$po->order_type} {$po->po_number} acknowledged & received by {$po->supplier?->name} on {$receivedDate->format('M d, Y')}{$receiverNote}. Delivery aging started ({$maxDays} days max · Due: {$dueDate->format('M d, Y')}).",
            ]);

            return $po->fresh(['folder', 'supplier']);
        });

        // Immediately check if this PO is already within 3 days of its deadline
        $this->checkAndSendDeliveryAlerts();

        return $updated->fresh(['folder', 'supplier']);
    }

    /**
     * Scans all active served POs that are within 3 days before their max delivery deadline (or overdue)
     * and dispatches automatic database alerts to Procurement Officer, System Admin, GSU Head (+ LHIO creator).
     */
    public function checkAndSendDeliveryAlerts(): int
    {
        $today = now('Asia/Manila')->startOfDay();
        $thresholdDate = $today->copy()->addDays(3)->toDateString();

        $dueOrders = PurchaseOrder::with(['folder.creator', 'supplier'])
            ->where('status', 'ISSUED')
            ->where('delivery_status', 'SERVED_TO_SUPPLIER')
            ->whereNotNull('delivery_due_date')
            ->whereNull('delivery_alert_sent_at')
            ->whereDate('delivery_due_date', '<=', $thresholdDate)
            ->get();

        if ($dueOrders->isEmpty()) {
            return 0;
        }

        $notifiedCount = 0;
        foreach ($dueOrders as $po) {
            $recipients = $this->resolveAlertRecipientsForPo($po);
            if ($recipients->isEmpty()) {
                continue;
            }

            $due = $po->delivery_due_date->copy()->timezone('Asia/Manila')->startOfDay();
            $daysRemaining = (int) $today->diffInDays($due, false);

            foreach ($recipients as $user) {
                $user->notify(new PoDeliveryDueAlertNotification($po, $daysRemaining));
            }

            $po->update(['delivery_alert_sent_at' => now('Asia/Manila')]);
            $notifiedCount++;
        }

        return $notifiedCount;
    }

    /**
     * Resolves unique User recipients for a specific PO delivery alert:
     * Procurement Officer, System Admin, active GSU Head, and (for LHIO POs) the LHIO Admin Designate/creator.
     */
    public function resolveAlertRecipientsForPo(PurchaseOrder $po): \Illuminate\Support\Collection
    {
        $roleUsers = User::role(['Procurement Officer', 'System Admin'])->where('is_active', true)->get();

        $gsuHeadEmpId = SignatoryService::getGsuHeadSignatory();
        $gsuHeadUsers = $gsuHeadEmpId
            ? User::where('employee_id', $gsuHeadEmpId)->where('is_active', true)->get()
            : collect();

        $lhioUsers = collect();
        if ($po->folder && $po->folder->isFromLhio()) {
            if ($po->folder->created_by_id) {
                $lhioUsers = User::where('id', $po->folder->created_by_id)->where('is_active', true)->get();
            }
            if ($po->folder->office_id) {
                $lhioUsers = $lhioUsers->merge(
                    User::role('Admin Designate')->where('office_id', $po->folder->office_id)->where('is_active', true)->get()
                );
            }
        }

        return $roleUsers
            ->concat($gsuHeadUsers)
            ->concat($lhioUsers)
            ->unique('id')
            ->values();
    }

    /**
     * Backward-compatible alias returning global alert recipients.
     */
    public function resolveAlertRecipients(): \Illuminate\Support\Collection
    {
        $roleUsers = User::role(['Procurement Officer', 'System Admin'])->where('is_active', true)->get();
        $gsuHeadEmpId = SignatoryService::getGsuHeadSignatory();
        $gsuHeadUsers = $gsuHeadEmpId
            ? User::where('employee_id', $gsuHeadEmpId)->where('is_active', true)->get()
            : collect();

        return $roleUsers->concat($gsuHeadUsers)->unique('id')->values();
    }

    /**
     * Returns active undelivered POs/JOs within <= 3 days of max delivery deadline (or overdue)
     * for global in-app banner alerts across all pages, triggering a rate-limited notification scan.
     */
    public function getGlobalDueDeliveryAlertsForUser(?User $user, ?string $orderType = null): \Illuminate\Support\Collection
    {
        if (!$user) {
            return collect();
        }

        $gsuHeadEmpId = SignatoryService::getGsuHeadSignatory();
        $hasRegionalSlot = $user->employee_id && \App\Models\SignatoryRegistry::whereNull('office_id')
            ->get()
            ->contains(fn ($reg) => (int) $reg->getActiveSignatoryId() === (int) $user->employee_id);
        $isGlobalViewer = $user->hasAnyRole([
            'System Admin',
            'Procurement Officer',
            'Regional Canvasser',
            'CU Admin Officer',
            'Budget Officer',
            'Inventory Manager',
            'Inspection Committee Chairman',
            'Inspection Committee Member',
        ]) || ($gsuHeadEmpId && (int) $user->employee_id === (int) $gsuHeadEmpId) || $hasRegionalSlot;

        $userOfficeId = $user->office_id ?: $user->employee?->office_id;

        if (!$isGlobalViewer && !$userOfficeId) {
            return collect();
        }

        if (\Illuminate\Support\Facades\Cache::add('aim_global_po_delivery_alert_scan', true, now()->addMinutes(15))) {
            $this->checkAndSendDeliveryAlerts();
        }

        $today = now('Asia/Manila')->startOfDay();
        $thresholdDate = $today->copy()->addDays(3)->toDateString();

        $query = PurchaseOrder::with(['folder.office', 'supplier'])
            ->where('status', 'ISSUED')
            ->where('delivery_status', 'SERVED_TO_SUPPLIER')
            ->whereNotNull('delivery_due_date')
            ->whereDate('delivery_due_date', '<=', $thresholdDate);

        if ($orderType) {
            $query->where('order_type', strtoupper($orderType));
        }

        if (!$isGlobalViewer && $userOfficeId) {
            $query->whereHas('folder', fn ($fq) => $fq->where('office_id', $userOfficeId));
        }

        return $query->orderBy('delivery_due_date', 'asc')->get();
    }

    /**
     * Records supplier delivery (DR & Sales Invoice; for Food/Catering, Invoice only without IAR/DR)
     * and generates the official Inspection and Acceptance Report (IAR) PDF for non-food procurements.
     *
     * @param  array<string, mixed>  $data
     * @return array{po: PurchaseOrder, iar: ?InspectionAcceptanceReport, skipped_iar_for_food: bool}
     */
    public function recordDeliveryAndGenerateIar(
        PurchaseOrder $po,
        User $actor,
        array $data,
        ?UploadedFile $drFile = null,
        ?UploadedFile $siFile = null
    ): array {
        if (!$po->isIssued()) {
            throw new \RuntimeException('Delivery can only be recorded for an issued PO/JO.');
        }

        if (!$actor->hasAnyRole([
            'System Admin',
            'Procurement Officer',
            'Inventory Manager',
            'Inspection Committee Chairman',
            'Inspection Committee Member',
            'Canvasser',
            'Regional Canvasser',
        ])) {
            throw new \RuntimeException('You are not authorized to record deliveries or generate IAR documents.');
        }

        $folder = $po->folder()->with(['office.parent', 'prItems', 'quotations.supplier', 'quotations.items'])->firstOrFail();
        $isFood = $folder->isFoodCategory();

        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $folder->tracking_number);
        if (!$disk->exists("{$folderDir}/delivery")) {
            $disk->makeDirectory("{$folderDir}/delivery");
        }
        if (!$disk->exists("{$folderDir}/generated")) {
            $disk->makeDirectory("{$folderDir}/generated");
        }

        $drPath = $po->dr_file_path;
        if (!$isFood && $drFile) {
            $ext = strtolower($drFile->getClientOriginalExtension() ?: 'pdf');
            $drFilename = "DR_{$po->po_number}_" . now()->format('YmdHis') . ".{$ext}";
            $drStored = app(FileCompressionService::class)->storeCompressed($drFile, "{$folderDir}/delivery", $drFilename, 'secure_procurement');
            $drPath = $drStored['path'];

            $folder->attachments()->create([
                'attachment_type' => 'DELIVERY_RECEIPT',
                'original_name' => $drFile->getClientOriginalName() ?: $drFilename,
                'file_path' => $drPath,
                'mime_type' => $drFile->getMimeType() ?: 'application/pdf',
                'file_size' => $drStored['size'],
                'uploaded_by_employee_id' => $actor->employee_id,
            ]);
        }

        $siPath = $po->si_file_path;
        if ($siFile) {
            $ext = strtolower($siFile->getClientOriginalExtension() ?: 'pdf');
            $siFilename = "SI_{$po->po_number}_" . now()->format('YmdHis') . ".{$ext}";
            $siStored = app(FileCompressionService::class)->storeCompressed($siFile, "{$folderDir}/delivery", $siFilename, 'secure_procurement');
            $siPath = $siStored['path'];

            $folder->attachments()->create([
                'attachment_type' => 'SALES_INVOICE',
                'original_name' => $siFile->getClientOriginalName() ?: $siFilename,
                'file_path' => $siPath,
                'mime_type' => $siFile->getMimeType() ?: 'application/pdf',
                'file_size' => $siStored['size'],
                'uploaded_by_employee_id' => $actor->employee_id,
            ]);
        }

        $acceptanceType = strtoupper((string) ($data['acceptance_type'] ?? 'COMPLETE'));
        if (!in_array($acceptanceType, ['COMPLETE', 'PARTIAL'], true)) {
            $acceptanceType = 'COMPLETE';
        }

        $drNumber = $isFood ? null : (trim((string) ($data['dr_number'] ?? '')) ?: null);
        $drDate = $isFood ? null : (!empty($data['dr_date']) ? Carbon::parse($data['dr_date'])->toDateString() : null);
        $siNumber = trim((string) ($data['si_number'] ?? '')) ?: null;
        $siDate = !empty($data['si_date']) ? Carbon::parse($data['si_date'])->toDateString() : null;

        $result = DB::transaction(function () use (
            $po,
            $folder,
            $actor,
            $isFood,
            $acceptanceType,
            $drNumber,
            $drDate,
            $drPath,
            $siNumber,
            $siDate,
            $siPath,
            $data
        ) {
            $po->update([
                'delivery_status' => $acceptanceType === 'PARTIAL' ? 'PARTIALLY_DELIVERED' : 'DELIVERED',
                'dr_number' => $drNumber,
                'dr_date' => $drDate,
                'dr_file_path' => $drPath,
                'si_number' => $siNumber,
                'si_date' => $siDate,
                'si_file_path' => $siPath,
                'delivered_at' => now('Asia/Manila'),
                'delivery_recorded_by_id' => $actor->employee_id,
            ]);

            if ($isFood) {
                ProcurementLog::create([
                    'procurement_folder_id' => $folder->id,
                    'action' => 'DELIVERY_RECORDED',
                    'actor_id' => $actor->employee_id,
                    'remarks' => "Food/Catering delivery recorded for {$po->order_type} {$po->po_number} (S.I. No.: " . ($siNumber ?: 'N/A') . "). IAR and DR skipped per Food/Catering rule.",
                ]);

                return [
                    'po' => $po->fresh(['folder', 'supplier']),
                    'iar' => null,
                    'skipped_iar_for_food' => true,
                ];
            }

            $iarNumber = InspectionAcceptanceReport::generateNextIarNumber();
            $iarDate = !empty($data['iar_date'])
                ? Carbon::parse($data['iar_date'])->toDateString()
                : now('Asia/Manila')->toDateString();

            $iar = InspectionAcceptanceReport::create([
                'purchase_order_id' => $po->id,
                'folder_id' => $folder->id,
                'iar_number' => $iarNumber,
                'iar_date' => $iarDate,
                'dr_number' => $drNumber,
                'dr_date' => $drDate,
                'si_number' => $siNumber,
                'si_date' => $siDate,
                'acceptance_type' => $acceptanceType,
                'partial_remarks' => trim((string) ($data['partial_remarks'] ?? '')) ?: null,
                'inspection_verified' => (bool) ($data['inspection_verified'] ?? true),
                'inspection_date' => !empty($data['inspection_date']) ? Carbon::parse($data['inspection_date'])->toDateString() : null,
                'inspection_remarks' => trim((string) ($data['inspection_remarks'] ?? '')) ?: null,
                'acceptance_date' => !empty($data['acceptance_date']) ? Carbon::parse($data['acceptance_date'])->toDateString() : null,
                'acceptance_remarks' => trim((string) ($data['acceptance_remarks'] ?? '')) ?: null,
                'end_user_complied' => (bool) ($data['end_user_complied'] ?? false),
                'end_user_date' => !empty($data['end_user_date']) ? Carbon::parse($data['end_user_date'])->toDateString() : null,
                'end_user_remarks' => trim((string) ($data['end_user_remarks'] ?? '')) ?: null,
                'quality_rating' => !empty($data['quality_rating']) ? (int) $data['quality_rating'] : null,
                'generated_by_id' => $actor->employee_id,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'IAR_GENERATED',
                'actor_id' => $actor->employee_id,
                'remarks' => "Inspection & Acceptance Report (IAR No. {$iar->iar_number}) generated for {$po->order_type} {$po->po_number} (D.R.: " . ($drNumber ?: 'N/A') . ", S.I.: " . ($siNumber ?: 'N/A') . ").",
            ]);

            return [
                'po' => $po->fresh(['folder', 'supplier', 'latestIar']),
                'iar' => $iar,
                'skipped_iar_for_food' => false,
            ];
        });

        if ($result['iar']) {
            $this->generateIarPdf($result['iar'], $actor->employee_id);
            $result['iar']->refresh();
        }

        return $result;
    }

    /**
     * Renders and stores the official IAR PDF for the given InspectionAcceptanceReport.
     */
    public function generateIarPdf(InspectionAcceptanceReport $iar, ?int $actorEmployeeId = null): string
    {
        $iar->loadMissing([
            'purchaseOrder.supplier',
            'folder.office.parent',
            'folder.prItems',
            'folder.quotations.supplier',
            'folder.quotations.items',
        ]);

        $folder = $iar->folder;
        $po = $iar->purchaseOrder;
        $signatories = SignatoryService::getInspectionCommitteeSignatories();

        $awards = $folder->winningSupplierAwards();
        $award = $po->supplier_id ? $awards->get((string) $po->supplier_id) : null;
        $items = $award ? $award['items'] : $folder->prItems;

        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $folder->tracking_number);
        if (!$disk->exists("{$folderDir}/generated")) {
            $disk->makeDirectory("{$folderDir}/generated");
        }

        $safeIar = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $iar->iar_number);
        $pdfPath = "{$folderDir}/generated/IAR_{$safeIar}.pdf";

        Pdf::view('pdf.templates.inspection-acceptance-report', [
            'iar' => $iar,
            'po' => $po,
            'folder' => $folder,
            'items' => $items,
            'chairman' => $signatories['chairman'],
            'members' => $signatories['members'],
            'supplyOfficer' => $signatories['supply_officer'],
        ])->format('a4')->save($disk->path($pdfPath));

        $iar->update(['pdf_path' => $pdfPath]);

        $folder->attachments()->updateOrCreate(
            [
                'attachment_type' => 'SYSTEM_IAR',
                'original_name' => "IAR_{$iar->iar_number}.pdf",
            ],
            [
                'file_path' => $pdfPath,
                'mime_type' => 'application/pdf',
                'file_size' => $disk->exists($pdfPath) ? $disk->size($pdfPath) : 0,
                'uploaded_by_employee_id' => $actorEmployeeId ?? $iar->generated_by_id,
            ]
        );

        return $pdfPath;
    }
}
