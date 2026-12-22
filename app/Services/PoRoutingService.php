<?php

namespace App\Services;

use App\Models\ApprovalTask;
use App\Models\Employee;
use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\PurchaseOrder;
use App\Models\SignatoryRegistry;
use App\Models\User;
use App\Notifications\DocumentReturnedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\LaravelPdf\Facades\Pdf;

class PoRoutingService
{
    /**
     * Renders and stores the official PO or JO PDF, syncing the folder's SYSTEM_PO / SYSTEM_JO attachment.
     */
    public function regeneratePoPdf(PurchaseOrder $po): string
    {
        $po->loadMissing([
            'supplier',
            'generatedBy',
            'cuStampedBy',
            'budgetSignedBy',
            'msdSignedBy',
            'rvpSignedBy',
        ]);

        $freshFolder = $po->folder()->with([
            'office.parent',
            'prItems',
            'quotations.supplier',
            'quotations.items',
            'purchaseOrders.supplier',
            'approvedBy',
        ])->firstOrFail();

        $orderType = strtoupper((string) ($po->order_type ?: $freshFolder->order_document_type));
        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $freshFolder->tracking_number);
        if (!$disk->exists("{$folderDir}/generated")) {
            $disk->makeDirectory("{$folderDir}/generated");
        }

        $safeSup = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) ($po->supplier_id ?: $po->id));
        $pdfPath = "{$folderDir}/generated/{$orderType}_{$freshFolder->id}_{$safeSup}.pdf";

        Pdf::view('pdf.templates.purchase-or-job-order', [
            'folder' => $freshFolder,
            'po' => $po->fresh(['supplier', 'budgetSignedBy', 'msdSignedBy', 'rvpSignedBy', 'cuStampedBy']),
        ])->format('a4')->save($disk->path($pdfPath));

        $po->update(['pdf_path' => $pdfPath]);

        $freshFolder->attachments()->updateOrCreate(
            [
                'attachment_type' => $orderType === 'JO' ? 'SYSTEM_JO' : 'SYSTEM_PO',
                'original_name' => "{$orderType}_{$po->po_number}.pdf",
            ],
            [
                'file_path' => $pdfPath,
                'mime_type' => 'application/pdf',
                'file_size' => $disk->exists($pdfPath) ? $disk->size($pdfPath) : 0,
                'uploaded_by_employee_id' => $po->generated_by_id ?: (auth()->user()?->employee_id ?: 1),
            ]
        );

        return $pdfPath;
    }

    /**
     * CU Admin Officer stamps a received PO/JO with a unique Obligation Number & COB/Expense codes.
     *
     * @param  array{obligation_number: string, budget_cob_year: string, budget_code: string, budget_ppa_code: string, budget_remarks?: ?string}  $data
     */
    public function stampByCuAdminOfficer(PurchaseOrder $po, array $data, int $actorEmployeeId): PurchaseOrder
    {
        if (!in_array($po->routing_status, ['PO_CU_PROCESSING', 'PO_CU_STAMPED'], true)) {
            throw new \RuntimeException('This PO/JO must be received by the CU Admin Officer via Transmittals before stamping.');
        }

        $obligationNo = trim((string) ($data['obligation_number'] ?? ''));
        if ($obligationNo === '') {
            throw ValidationException::withMessages([
                'poObligationNumber' => 'Obligation Number is required.',
            ]);
        }

        $duplicate = PurchaseOrder::where('obligation_number', $obligationNo)
            ->where('id', '!=', $po->id)
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'poObligationNumber' => "Obligation Number '{$obligationNo}' is already assigned to another PO/JO.",
            ]);
        }

        $updated = DB::transaction(function () use ($po, $data, $obligationNo, $actorEmployeeId) {
            $now = now();
            $po->update([
                'obligation_number' => $obligationNo,
                'budget_cob_year' => trim((string) $data['budget_cob_year']),
                'budget_code' => trim((string) $data['budget_code']),
                'budget_ppa_code' => trim((string) $data['budget_ppa_code']),
                'budget_remarks' => filled($data['budget_remarks'] ?? null) ? trim((string) $data['budget_remarks']) : null,
                'cu_stamped_at' => $now,
                'cu_stamped_by_id' => $actorEmployeeId,
                'routing_status' => 'PO_CU_STAMPED',
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $po->folder_id,
                'action' => 'PO_CU_STAMPED',
                'actor_id' => $actorEmployeeId,
                'remarks' => "CU Admin Officer stamped {$po->order_type} {$po->po_number} with Obligation No. {$obligationNo} [COB: {$data['budget_cob_year']}, Code: {$data['budget_code']}, Budget: {$data['budget_ppa_code']}]. Ready to forward to Budget Officer.",
            ]);

            return $po->fresh();
        });

        $this->regeneratePoPdf($updated);

        return $updated->fresh();
    }

    /**
     * Applies digital signature at Budget Officer, MSD Head, or RVP stage on a routed PO/JO.
     * Budget Officer may also recheck & edit obligation/expense/budget codes prior to signing.
     *
     * @param  array<string, mixed>|null  $budgetEdits
     */
    public function applySignature(PurchaseOrder $po, int $actorEmployeeId, ?array $budgetEdits = null): PurchaseOrder
    {
        $now = now();
        $updated = DB::transaction(function () use ($po, $actorEmployeeId, $budgetEdits, $now) {
            if ($po->routing_status === 'PO_BUDGET_REVIEW') {
                $fields = [
                    'budget_signed_at' => $now,
                    'budget_signed_by_id' => $actorEmployeeId,
                    'routing_status' => 'PO_BUDGET_SIGNED',
                    'current_signatory_id' => null,
                ];

                if ($budgetEdits !== null) {
                    if (array_key_exists('obligation_number', $budgetEdits) && filled($budgetEdits['obligation_number'])) {
                        $obl = trim((string) $budgetEdits['obligation_number']);
                        $exists = PurchaseOrder::where('obligation_number', $obl)
                            ->where('id', '!=', $po->id)
                            ->exists();
                        if ($exists) {
                            throw ValidationException::withMessages([
                                'budgetObligationNumber' => "Obligation Number '{$obl}' is already assigned to another PO/JO.",
                            ]);
                        }
                        $fields['obligation_number'] = $obl;
                    }
                    if (array_key_exists('budget_cob_year', $budgetEdits)) {
                        $fields['budget_cob_year'] = trim((string) $budgetEdits['budget_cob_year']);
                    }
                    if (array_key_exists('budget_code', $budgetEdits)) {
                        $fields['budget_code'] = trim((string) $budgetEdits['budget_code']);
                    }
                    if (array_key_exists('budget_ppa_code', $budgetEdits)) {
                        $fields['budget_ppa_code'] = trim((string) $budgetEdits['budget_ppa_code']);
                    }
                    if (array_key_exists('budget_remarks', $budgetEdits)) {
                        $fields['budget_remarks'] = filled($budgetEdits['budget_remarks'])
                            ? trim((string) $budgetEdits['budget_remarks'])
                            : null;
                    }
                }

                $po->update($fields);
                $signer = Employee::find($actorEmployeeId)?->fullname ?? 'Budget Officer';

                ProcurementLog::create([
                    'procurement_folder_id' => $po->folder_id,
                    'action' => 'PO_BUDGET_SIGNED',
                    'actor_id' => $actorEmployeeId,
                    'remarks' => "Budget Officer ({$signer}) verified and signed {$po->order_type} {$po->po_number} (Obligation No.: " . ($po->obligation_number ?: 'N/A') . ", Expense Code: " . ($po->budget_code ?: 'N/A') . '). Ready to forward to MSD Head.',
                ]);
            } elseif ($po->routing_status === 'PO_MSD_REVIEW') {
                $po->update([
                    'msd_signed_at' => $now,
                    'msd_signed_by_id' => $actorEmployeeId,
                    'routing_status' => 'PO_MSD_SIGNED',
                    'current_signatory_id' => null,
                ]);
                $signer = Employee::find($actorEmployeeId)?->fullname ?? 'MSD Head';

                ProcurementLog::create([
                    'procurement_folder_id' => $po->folder_id,
                    'action' => 'PO_MSD_SIGNED',
                    'actor_id' => $actorEmployeeId,
                    'remarks' => "MSD Head ({$signer}) signed {$po->order_type} {$po->po_number}. Ready to forward to RVP for final approval.",
                ]);
            } elseif ($po->routing_status === 'PO_RVP_REVIEW') {
                $po->update([
                    'rvp_signed_at' => $now,
                    'rvp_signed_by_id' => $actorEmployeeId,
                    'routing_status' => 'PO_APPROVED',
                    'current_signatory_id' => null,
                ]);
                $signer = Employee::find($actorEmployeeId)?->fullname ?? 'Regional Vice President';

                ProcurementLog::create([
                    'procurement_folder_id' => $po->folder_id,
                    'action' => 'PO_RVP_APPROVED',
                    'actor_id' => $actorEmployeeId,
                    'remarks' => "RVP ({$signer}) approved and signed {$po->order_type} {$po->po_number}. Ready to return to Procurement Officer.",
                ]);
            } else {
                throw new \RuntimeException("This PO/JO ({$po->po_number}) is not in an approvable routing stage.");
            }

            return $po->fresh();
        });

        $this->regeneratePoPdf($updated);

        return $updated->fresh();
    }

    /**
     * Returns a routed PO/JO for major revision (clearing CU/Budget/MSD/RVP signatures
     * so it re-follows the full CU -> Budget -> MSD -> RVP approval pipeline after editing)
     * or permanently cancels the PO/JO.
     */
    public function returnForMajorRevision(
        PurchaseOrder $po,
        int $actorEmployeeId,
        string $remarks,
        string $rejectionType = 'EDIT'
    ): PurchaseOrder {
        $remarks = trim($remarks);
        if ($remarks === '') {
            throw ValidationException::withMessages([
                'rejectionRemarks' => 'Please state clear remarks explaining the return or rejection.',
            ]);
        }

        $actorName = Employee::find($actorEmployeeId)?->fullname ?? 'Approving Officer';

        $updated = DB::transaction(function () use ($po, $actorEmployeeId, $actorName, $remarks, $rejectionType) {
            $lockedPo = PurchaseOrder::lockForUpdate()->with(['folder', 'generatedBy'])->findOrFail($po->id);
            $folder = $lockedPo->folder;

            if ($rejectionType === 'PERMANENT') {
                $lockedPo->update([
                    'status' => 'CANCELLED',
                    'routing_status' => 'CANCELLED',
                    'cancelled_at' => now(),
                    'cancelled_by_id' => $actorEmployeeId,
                    'cancellation_reason' => $remarks,
                    'current_signatory_id' => null,
                ]);

                ApprovalTask::where('document_type', PurchaseOrder::class)
                    ->where('document_id', $lockedPo->id)
                    ->where('status', 'PENDING')
                    ->update(['status' => 'REJECTED']);

                if ($folder) {
                    $hasOtherIssued = $folder->purchaseOrders()
                        ->where('id', '!=', $lockedPo->id)
                        ->where('status', 'ISSUED')
                        ->whereNull('cancelled_at')
                        ->exists();

                    if (!$hasOtherIssued && $folder->status === 'PO_RELEASED') {
                        $folder->update(['status' => 'AWARDED']);
                    }

                    ProcurementLog::create([
                        'procurement_folder_id' => $folder->id,
                        'action' => 'PO_PERMANENT_REJECTED',
                        'actor_id' => $actorEmployeeId,
                        'remarks' => "{$lockedPo->order_type} {$lockedPo->po_number} permanently rejected by {$actorName} — Reason: {$remarks}.",
                    ]);
                }

                return $lockedPo->fresh();
            }

            // Major Revision Return: clear all CU/Budget/MSD/RVP signatures/stamps so PO re-enters full approval chain
            $lockedPo->update([
                'routing_status' => 'PO_RETURNED_FOR_EDIT',
                'cu_received_at' => null,
                'cu_received_by_id' => null,
                'cu_stamped_at' => null,
                'cu_stamped_by_id' => null,
                'budget_signed_at' => null,
                'budget_signed_by_id' => null,
                'msd_signed_at' => null,
                'msd_signed_by_id' => null,
                'rvp_signed_at' => null,
                'rvp_signed_by_id' => null,
                'returned_to_procurement_at' => null,
                'current_signatory_id' => null,
            ]);

            ApprovalTask::where('document_type', PurchaseOrder::class)
                ->where('document_id', $lockedPo->id)
                ->where('status', 'PENDING')
                ->update(['status' => 'REJECTED']);

            if ($folder) {
                ProcurementLog::create([
                    'procurement_folder_id' => $folder->id,
                    'action' => 'PO_RETURNED_MAJOR_REVISION',
                    'actor_id' => $actorEmployeeId,
                    'remarks' => "{$lockedPo->order_type} {$lockedPo->po_number} returned for Major Revision by {$actorName} — Reason: {$remarks}. All prior PO signatures cleared; edit PO/JO (or Amend AOC) and re-route CU → Budget → MSD → RVP.",
                ]);
            }

            return $lockedPo->fresh();
        });

        $recipientUsers = collect();
        if ($updated->generated_by_id) {
            $recipientUsers = $recipientUsers->merge(User::where('employee_id', $updated->generated_by_id)->get());
        }
        if ($recipientUsers->isEmpty()) {
            $recipientUsers = User::role('Procurement Officer')->where('is_active', true)->get();
        }
        foreach ($recipientUsers->unique('id') as $notifyUser) {
            $notifyUser->notify(new DocumentReturnedNotification([
                'tracking_number' => $updated->po_number,
                'type' => $rejectionType,
                'remarks' => $remarks,
                'officer_name' => $actorName,
            ]));
        }

        if ($updated->isIssued()) {
            $this->regeneratePoPdf($updated);
        }

        return $updated->fresh();
    }

    /**
     * Automatically generates (or updates pending) one PO/JO per winning supplier from an approved AOC.
     * Each order includes strictly the PR items won by that supplier, uses any reserved PO number &
     * reserved PO date first (or today's date + next sequential number), and compiles its PO/JO PDF
     * ready for Procurement Officer review and finalization.
     */
    public function autoGenerateOrdersFromApprovedAoc(ProcurementFolder $folder, ?int $actorEmployeeId = null): \Illuminate\Support\Collection
    {
        $folder->load(['prItems', 'quotations.supplier', 'quotations.items', 'purchaseOrders']);

        if (!$folder->requiresPoJo()) {
            return collect();
        }

        if (!in_array($folder->status, ['AOC_APPROVED', 'AWARDED', 'PO_RELEASED'], true) && is_null($folder->aoc_ass_signed_at)) {
            return collect();
        }

        $awards = $folder->winningSupplierAwards();
        if ($awards->isEmpty()) {
            return collect();
        }

        $orderType = $folder->order_document_type;
        $generatedByEmpId = self::resolveActiveProcurementOfficerEmployeeId() ?: $actorEmployeeId;
        $todayStr = now('Asia/Manila')->toDateString();

        $touchedOrders = DB::transaction(function () use ($folder, $awards, $orderType, $generatedByEmpId, $actorEmployeeId, $todayStr) {
            $lockedFolder = ProcurementFolder::lockForUpdate()
                ->with(['prItems', 'quotations.supplier', 'quotations.items', 'purchaseOrders'])
                ->findOrFail($folder->id);

            $reservedQueue = $lockedFolder->purchaseOrders
                ->filter(fn (PurchaseOrder $po) => $po->isReserved())
                ->sortBy('created_at')
                ->values();

            $touched = collect();

            foreach ($awards as $supId => $award) {
                $awardItems = $award['items'];
                if ($awardItems->isEmpty()) {
                    continue;
                }

                $finalItems = $awardItems->map(function ($entry) {
                    $prItem = $entry['pr_item'];
                    $qi = $entry['quotation_item'];
                    $qty = (float) ($prItem->total_qty ?: $prItem->quantity ?: 1);
                    $price = round((float) $qi->unit_price, 2);

                    return [
                        'pr_item_id' => (string) $prItem->id,
                        'description' => trim((string) $prItem->item_desc),
                        'unit' => trim((string) ($prItem->unit ?: 'pc')),
                        'qty' => $qty,
                        'unit_price' => $price,
                        'total_price' => round((float) $qi->total_price ?: ($qty * $price), 2),
                    ];
                })->values()->all();

                $totalAmount = round((float) collect($finalItems)->sum('total_price'), 2);
                $winningQuote = $lockedFolder->quotations->first(
                    fn ($q) => (string) $q->supplier_id === (string) $supId && $q->isActive()
                );

                $deliveryPeriod = trim((string) ($winningQuote?->delivery_period ?: $lockedFolder->aoc_delivery_period ?: '15 days'));
                $termOfPayment = trim((string) ($winningQuote?->terms_of_payment ?: $lockedFolder->aoc_terms_of_payment ?: '30 days'));
                $awardRef = $totalAmount >= 50000.0 ? ($lockedFolder->philgeps_award_reference_number ?: null) : null;

                $existingIssued = $lockedFolder->purchaseOrders->first(
                    fn (PurchaseOrder $po) => $po->isIssued() && (string) $po->supplier_id === (string) $supId
                );

                if ($existingIssued) {
                    if ($existingIssued->isPendingFinalization()) {
                        $existingIssued->update([
                            'order_type' => $orderType,
                            'purpose' => trim((string) ($lockedFolder->overall_purpose ?: $existingIssued->purpose)),
                            'items_json' => $finalItems,
                            'total_amount' => $totalAmount,
                            'delivery_period' => $deliveryPeriod,
                            'term_of_payment' => $termOfPayment,
                            'philgeps_award_reference_number' => $awardRef ?: $existingIssued->philgeps_award_reference_number,
                            'budget_cob_year' => $existingIssued->budget_cob_year ?: $lockedFolder->budget_cob_year,
                            'budget_code' => $existingIssued->budget_code ?: $lockedFolder->budget_code,
                            'budget_ppa_code' => $existingIssued->budget_ppa_code ?: $lockedFolder->budget_ppa_code,
                            'budget_remarks' => $existingIssued->budget_remarks ?: $lockedFolder->budget_remarks,
                        ]);
                        $touched->push($existingIssued->fresh('supplier'));
                    }
                    continue;
                }

                $reservedPo = $reservedQueue->shift();
                if ($reservedPo) {
                    $resolvedPoDate = $reservedPo->po_date?->toDateString() ?: $todayStr;
                    $reservedPo->update([
                        'supplier_id' => $supId,
                        'order_type' => trim((string) ($reservedPo->order_type ?: $orderType)),
                        'po_date' => $resolvedPoDate,
                        'purpose' => trim((string) $lockedFolder->overall_purpose),
                        'items_json' => $finalItems,
                        'philgeps_award_reference_number' => $awardRef,
                        'status' => 'ISSUED',
                        'routing_status' => 'PO_PENDING_FINALIZE',
                        'delivery_status' => 'PENDING_APPROVAL',
                        'total_amount' => $totalAmount,
                        'mode_of_procurement' => 'Small value Procurement - Sec 53.9',
                        'delivery_period' => $deliveryPeriod,
                        'term_of_payment' => $termOfPayment,
                        'budget_cob_year' => $lockedFolder->budget_cob_year,
                        'budget_code' => $lockedFolder->budget_code,
                        'budget_ppa_code' => $lockedFolder->budget_ppa_code,
                        'budget_remarks' => $lockedFolder->budget_remarks,
                        'generated_by_id' => $generatedByEmpId,
                    ]);
                    $po = $reservedPo->fresh('supplier');
                    $reservedNote = ' (converted from reserved number)';
                } else {
                    $poNumber = PurchaseOrder::generateNextOrderNumber($orderType, $todayStr);
                    $po = PurchaseOrder::create([
                        'folder_id' => $lockedFolder->id,
                        'supplier_id' => $supId,
                        'po_number' => $poNumber,
                        'order_type' => $orderType,
                        'po_date' => $todayStr,
                        'purpose' => trim((string) $lockedFolder->overall_purpose),
                        'items_json' => $finalItems,
                        'philgeps_award_reference_number' => $awardRef,
                        'status' => 'ISSUED',
                        'routing_status' => 'PO_PENDING_FINALIZE',
                        'delivery_status' => 'PENDING_APPROVAL',
                        'total_amount' => $totalAmount,
                        'mode_of_procurement' => 'Small value Procurement - Sec 53.9',
                        'delivery_period' => $deliveryPeriod,
                        'term_of_payment' => $termOfPayment,
                        'budget_cob_year' => $lockedFolder->budget_cob_year,
                        'budget_code' => $lockedFolder->budget_code,
                        'budget_ppa_code' => $lockedFolder->budget_ppa_code,
                        'budget_remarks' => $lockedFolder->budget_remarks,
                        'generated_by_id' => $generatedByEmpId,
                    ]);
                    $reservedNote = '';
                }

                ProcurementLog::create([
                    'procurement_folder_id' => $lockedFolder->id,
                    'action' => ($po->order_type === 'JO' ? 'JO' : 'PO') . '_AUTO_GENERATED',
                    'actor_id' => $actorEmployeeId ?: $generatedByEmpId,
                    'remarks' => ($po->order_type === 'JO' ? 'Job Order' : 'Purchase Order')
                        . " ({$po->po_number}) automatically generated from approved AOC for {$po->supplier?->name}{$reservedNote}. Ready for Procurement Officer review & finalization.",
                    'created_at' => now(),
                ]);

                $touched->push($po);
            }

            return $touched;
        });

        foreach ($touchedOrders as $po) {
            $this->regeneratePoPdf($po);
        }

        return $folder->fresh()->purchaseOrders()->with('supplier')->orderByLatestOrderNumber()->get();
    }

    public static function resolveActiveProcurementOfficerEmployeeId(): ?int
    {
        return \App\Models\User::role('Procurement Officer')
            ->where('is_active', true)
            ->whereNotNull('employee_id')
            ->orderBy('id')
            ->value('employee_id');
    }

    public static function resolveBudgetOfficerEmployeeId(): ?int
    {
        return SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER');
    }

    public static function resolveMsdHeadEmployeeId(): ?int
    {
        return SignatoryRegistry::getActiveSignatoryFor('MSD_HEAD');
    }

    public static function resolveRvpEmployeeId(): ?int
    {
        return SignatoryRegistry::getActiveSignatoryFor('RVP');
    }
}
