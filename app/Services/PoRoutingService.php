<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\PurchaseOrder;
use App\Models\SignatoryRegistry;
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
