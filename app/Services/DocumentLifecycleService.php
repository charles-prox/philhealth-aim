<?php

namespace App\Services;

use App\Jobs\GenerateProcurementDocumentsJob;
use App\Models\ApprovalTask;
use App\Models\Employee;
use App\Models\Office;
use App\Models\ProcurementAttachment;
use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\ProcurementRevision;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\SignatoryRegistry;
use App\Models\SupplierIncident;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPdf\Facades\Pdf;

class DocumentLifecycleService
{
    /**
     * Resolve the Head of Office signatory for a given requesting Office via SignatoryRegistry,
     * falling back to the folder's Recommended By / parent office head if needed.
     *
     * @return array{name: string, designation: string, office: string}
     */
    public function resolveOfficeHeadForFolder(ProcurementFolder $folder): array
    {
        $folder->loadMissing(['office.parent', 'recommendedBy']);
        $office = $folder->office;
        $officeName = $office?->name ?? $folder->requesting_unit ?? 'Requesting Office';

        $headEmployee = null;
        if ($office) {
            foreach (['LHIO_HEAD', 'DIVISION_CHIEF', 'SECTION_HEAD', 'UNIT_HEAD'] as $code) {
                $empId = SignatoryRegistry::getActiveSignatoryFor($code, $office->id);
                if ($empId) {
                    $headEmployee = Employee::find($empId);
                    if ($headEmployee) {
                        break;
                    }
                }
            }

            if (!$headEmployee && $office->parent_id) {
                foreach (['LHIO_HEAD', 'DIVISION_CHIEF', 'SECTION_HEAD', 'UNIT_HEAD'] as $code) {
                    $empId = SignatoryRegistry::getActiveSignatoryFor($code, $office->parent_id);
                    if ($empId) {
                        $headEmployee = Employee::find($empId);
                        if ($headEmployee) {
                            break;
                        }
                    }
                }
            }
        }

        if (!$headEmployee && $folder->recommendedBy) {
            $headEmployee = $folder->recommendedBy;
        }

        return [
            'name' => $headEmployee?->fullname ?? 'Head of Office',
            'designation' => $headEmployee?->designation ?: ('Head, ' . ($office?->acronym ?: $officeName)),
            'office' => $officeName,
        ];
    }

    /**
     * Resolve the full signatory chain for Cancellation / Postponement Notices:
     * - Prepared by: End-User / Creator
     * - Endorsed by: If PR -> PR Requested/Prepared By; If PO/JO -> Head of Office of End-User
     * - Noted by: Budget Officer
     * - Approved by: GSU Head
     *
     * @return array{preparedBy: array{name: string, designation: string, office: string}, endorsedBy: array{name: string, designation: string, office: string}, budgetOfficer: array{name: string, designation: string}, gsuHead: array{name: string, designation: string}}
     */
    public function resolveNoticeSignatories(ProcurementFolder $folder, bool $isPoStage): array
    {
        $folder->loadMissing(['office.parent', 'creator.employee', 'requestedBy', 'recommendedBy']);
        $officeName = $folder->office?->name ?? $folder->requesting_unit ?? 'Requesting Office';

        $preparedBy = $this->resolveEndUserForFolder($folder);

        if ($isPoStage) {
            $endorsedBy = $this->resolveOfficeHeadForFolder($folder);
        } else {
            $reqEmp = $folder->requestedBy ?? $folder->creator?->employee;
            $endorsedBy = [
                'name' => $reqEmp?->fullname ?? $preparedBy['name'],
                'designation' => $folder->requested_by_designation ?: ($reqEmp?->designation ?: $preparedBy['designation']),
                'office' => $officeName,
            ];
        }

        $budgetId = SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER');
        $budgetEmp = $budgetId ? Employee::find($budgetId) : null;

        $gsuOfficeId = Office::where('acronym', 'GSU')->value('id');
        $gsuHeadId = $gsuOfficeId
            ? (SignatoryRegistry::getActiveSignatoryFor('UNIT_HEAD', $gsuOfficeId) ?: SignatoryRegistry::getActiveSignatoryFor('GSU_HEAD'))
            : SignatoryRegistry::getActiveSignatoryFor('GSU_HEAD');
        $gsuHeadEmp = $gsuHeadId ? Employee::find($gsuHeadId) : null;

        return [
            'preparedBy' => $preparedBy,
            'endorsedBy' => $endorsedBy,
            'budgetOfficer' => [
                'name' => $budgetEmp?->fullname ?? 'Budget Officer',
                'designation' => $budgetEmp?->designation ?: 'Budget Officer, Comptrollership Unit',
            ],
            'gsuHead' => [
                'name' => $gsuHeadEmp?->fullname ?? 'Head, General Services Unit',
                'designation' => $gsuHeadEmp?->designation ?: 'Head, General Services Unit',
            ],
        ];
    }

    /**
     * Resolve the End-User / Creator signatory block details for generated notices.
     *
     * @return array{name: string, designation: string, office: string}
     */
    public function resolveEndUserForFolder(ProcurementFolder $folder): array
    {
        $folder->loadMissing(['creator.employee', 'requestedBy', 'office']);
        $emp = $folder->creator?->employee ?? $folder->requestedBy;
        $officeName = $folder->office?->name ?? $folder->requesting_unit ?? 'Requesting Office';

        return [
            'name' => $emp?->fullname ?? $folder->creator?->name ?? 'End-User / Creator',
            'designation' => $emp?->designation ?: 'End-User / Admin Designate',
            'office' => $officeName,
        ];
    }

    /**
     * Archive the current PR PDF snapshot before overwriting during a RETURNED_FOR_EDIT revision,
     * increment revision_no, record a ProcurementRevision diff, and clear invalidated signatures
     * when items/prices/quantities change.
     *
     * @param  array<string, mixed>  $changes
     */
    public function archivePrRevision(
        ProcurementFolder $folder,
        string $reason,
        array $changes = [],
        ?int $actorEmployeeId = null,
        bool $clearDownstreamSignatures = true
    ): ProcurementRevision {
        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $folder->tracking_number);
        $nextRev = ((int) $folder->revision_no) + 1;
        $archivedPdfPath = null;

        $existingPrAttachment = $folder->attachments()
            ->where('attachment_type', 'SYSTEM_PR')
            ->first();

        if ($existingPrAttachment && $disk->exists($existingPrAttachment->file_path)) {
            if (!$disk->exists("{$folderDir}/revisions")) {
                $disk->makeDirectory("{$folderDir}/revisions");
            }
            $prevRev = (int) $folder->revision_no;
            $stamp = now()->format('Ymd_His');
            $archivedPdfPath = "{$folderDir}/revisions/PR_rev{$prevRev}_{$stamp}.pdf";
            $disk->copy($existingPrAttachment->file_path, $archivedPdfPath);
        }

        $updateData = ['revision_no' => $nextRev];
        if ($clearDownstreamSignatures) {
            $updateData = array_merge($updateData, [
                'recommended_signed_at' => null,
                'cu_stamped_at' => null,
                'cu_stamped_by_id' => null,
                'budget_signed_at' => null,
                'budget_signed_by_id' => null,
                'approved_signed_at' => null,
            ]);
        }

        $folder->update($updateData);

        $revision = ProcurementRevision::create([
            'procurement_folder_id' => $folder->id,
            'revision_no' => $nextRev,
            'revision_type' => 'PR_EDIT',
            'actor_id' => $actorEmployeeId,
            'reason' => trim($reason) !== '' ? trim($reason) : 'Purchase Request revised and resubmitted.',
            'changes' => $changes,
            'archived_pdf_path' => $archivedPdfPath,
        ]);

        ProcurementLog::create([
            'procurement_folder_id' => $folder->id,
            'action' => 'PR_REVISED',
            'actor_id' => $actorEmployeeId,
            'remarks' => "Saved PR Revision #{$nextRev}" . ($reason !== '' ? " — {$reason}" : '.') . ($archivedPdfPath ? ' Previous PR PDF archived.' : ''),
        ]);

        return $revision;
    }

    /**
     * Step 1 of Two-Step Cancellation:
     * Places the PR/PO in PENDING_CANCELLATION (saving its prior status), keeps COB/APP budget locked,
     * and generates the official Request for Cancellation PDF for End-User, Endorsed By, Budget Officer, and GSU Head signatures.
     */
    public function requestCancellation(
        ProcurementFolder $folder,
        User $actor,
        string $reason,
        ?UploadedFile $supportingMemo = null
    ): array {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('A cancellation reason is required.');
        }

        if (in_array($folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED', 'PENDING_CANCELLATION'], true)) {
            throw new \RuntimeException('This procurement request cannot enter Pending Cancellation from its current status.');
        }

        $isOfficer = $actor->hasAnyRole(['System Admin', 'Procurement Officer'])
            || ($actor->employee_id && (int) $folder->approved_by_id === (int) $actor->employee_id);
        $isCreator = (int) $folder->created_by_id === (int) $actor->id;

        if (!$isOfficer && !$isCreator) {
            throw new \RuntimeException('You are not authorized to request cancellation for this document.');
        }

        $actorEmpId = $actor->employee_id;
        $isPoStage = $folder->status === 'PO_RELEASED'
            || $folder->purchaseOrders()->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'CANCELLED'))->exists();

        return DB::transaction(function () use ($folder, $actorEmpId, $reason, $supportingMemo, $isPoStage) {
            $now = now();
            $folder->loadMissing(['office.parent', 'creator.employee', 'requestedBy', 'recommendedBy', 'approvedBy', 'prItems', 'purchaseOrders.supplier']);

            $activePoNumbers = $folder->purchaseOrders
                ->reject(fn ($po) => $po->isCancelled())
                ->pluck('po_number')
                ->filter()
                ->values()
                ->all();

            $previousStatus = $folder->status;
            $nextRev = ((int) $folder->revision_no) + 1;

            $folder->update([
                'pre_cancellation_status' => $previousStatus,
                'status' => 'PENDING_CANCELLATION',
                'revision_no' => $nextRev,
                'cancellation_reason' => $reason,
                'cancellation_requested_at' => $now,
                'cancellation_requested_by_id' => $actorEmpId,
            ]);

            if ($supportingMemo) {
                $this->storeUploadedNotice($folder, $supportingMemo, 'CANCELLATION_MEMO', $actorEmpId);
            }

            $noticeAttachment = $this->generateCancellationNoticePdf(
                $folder->fresh(['office.parent', 'creator.employee', 'requestedBy', 'recommendedBy', 'approvedBy', 'prItems', 'purchaseOrders.supplier']),
                $reason,
                $isPoStage,
                $activePoNumbers,
                $actorEmpId
            );

            $revision = ProcurementRevision::create([
                'procurement_folder_id' => $folder->id,
                'revision_no' => $nextRev,
                'revision_type' => $isPoStage ? 'PO_CANCELLATION' : 'PR_CANCELLATION',
                'actor_id' => $actorEmpId,
                'reason' => $reason,
                'changes' => [
                    'stage' => 'PENDING_CANCELLATION',
                    'previous_status' => $previousStatus,
                    'active_pos' => $activePoNumbers,
                ],
                'notice_attachment_id' => $noticeAttachment->id,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'CANCELLATION_REQUESTED',
                'actor_id' => $actorEmpId,
                'remarks' => "Cancellation requested (pending confirmation) — Reason: {$reason}. Official Request for Cancellation PDF generated for signatures. Budget remains reserved until confirmed by GSU/Procurement Officer.",
                'created_at' => $now,
            ]);

            return [
                'revision' => $revision,
                'notice_attachment' => $noticeAttachment,
            ];
        });
    }

    /**
     * Withdraw a Pending Cancellation request if the End-User changes their mind BEFORE final confirmation.
     * Restores the exact pre-cancellation status cleanly with zero budget or COA disruption.
     */
    public function withdrawCancellationRequest(
        ProcurementFolder $folder,
        User $actor,
        ?string $remarks = null
    ): ProcurementFolder {
        if ($folder->status !== 'PENDING_CANCELLATION') {
            throw new \RuntimeException('This document is not currently pending cancellation.');
        }

        $isOfficer = $actor->hasAnyRole(['System Admin', 'Procurement Officer']);
        $isCreatorOrRequester = (int) $folder->created_by_id === (int) $actor->id
            || ($actor->employee_id && (int) $folder->cancellation_requested_by_id === (int) $actor->employee_id);

        if (!$isOfficer && !$isCreatorOrRequester) {
            throw new \RuntimeException('Only the requester, Procurement Officer, or System Admin may withdraw a pending cancellation request.');
        }

        $restoreStatus = $folder->pre_cancellation_status ?: 'APPROVED';

        DB::transaction(function () use ($folder, $actor, $restoreStatus, $remarks) {
            $folder->update([
                'status' => $restoreStatus,
                'pre_cancellation_status' => null,
                'cancellation_requested_at' => null,
                'cancellation_requested_by_id' => null,
                'cancellation_reason' => null,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'CANCELLATION_WITHDRAWN',
                'actor_id' => $actor->employee_id,
                'remarks' => 'Cancellation request withdrawn prior to confirmation. Restored status to ' . $folder->fresh()->status_label . ($remarks ? " — {$remarks}" : '.'),
                'created_at' => now(),
            ]);
        });

        return $folder->fresh();
    }

    /**
     * Step 2 of Two-Step Cancellation:
     * Procurement Officer / GSU Head / Approving Officer / System Admin confirms the signed Cancellation Notice,
     * finalizing the cancellation, rolling back COB/APP budget, cancelling active POs/JOs (keeping COA numbers),
     * and flagging MPhilGEPS if >= 50k.
     */
    public function confirmCancellation(
        ProcurementFolder $folder,
        User $actor,
        ?UploadedFile $signedNotice = null
    ): ProcurementFolder {
        if ($folder->status !== 'PENDING_CANCELLATION') {
            throw new \RuntimeException('This document is not awaiting cancellation confirmation.');
        }

        $gsuOfficeId = Office::where('acronym', 'GSU')->value('id');
        $gsuHeadId = $gsuOfficeId
            ? (SignatoryRegistry::getActiveSignatoryFor('UNIT_HEAD', $gsuOfficeId) ?: SignatoryRegistry::getActiveSignatoryFor('GSU_HEAD'))
            : SignatoryRegistry::getActiveSignatoryFor('GSU_HEAD');

        $canConfirm = $actor->hasAnyRole(['System Admin', 'Procurement Officer'])
            || ($actor->employee_id && (int) $actor->employee_id === (int) $gsuHeadId)
            || ($actor->employee_id && (int) $actor->employee_id === (int) $folder->approved_by_id);

        if (!$canConfirm) {
            throw new \RuntimeException('Only the Procurement Officer, GSU Head, Approving Officer, or System Admin may confirm final cancellation.');
        }

        $actorEmpId = $actor->employee_id;
        $reason = trim((string) ($folder->cancellation_reason ?: 'Confirmed cancellation request'));

        $isPoStage = $folder->pre_cancellation_status === 'PO_RELEASED'
            || $folder->purchaseOrders()->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'CANCELLED'))->exists();

        $targetStatus = $isPoStage ? 'PO_CANCELLED' : 'CANCELLED';

        return DB::transaction(function () use ($folder, $actorEmpId, $reason, $signedNotice, $isPoStage, $targetStatus) {
            $now = now();
            $folder->loadMissing(['prItems.appLineItem', 'purchaseOrders']);

            foreach ($folder->prItems as $item) {
                if ($item->appLineItem) {
                    $rollback = (float) ($item->quantity * $item->estimated_unit_cost);
                    if ($rollback > 0) {
                        $item->appLineItem->decrement('utilized_budget', $rollback);
                    }
                }
            }

            $cancelledPoNumbers = [];
            foreach ($folder->purchaseOrders as $po) {
                if (!$po->isCancelled()) {
                    $po->update([
                        'status' => 'CANCELLED',
                        'cancelled_at' => $now,
                        'cancelled_by_id' => $actorEmpId,
                        'cancellation_reason' => $reason,
                    ]);
                    $cancelledPoNumbers[] = $po->po_number;
                }
            }

            ApprovalTask::where('document_type', ProcurementFolder::class)
                ->where('document_id', $folder->id)
                ->where('status', 'PENDING')
                ->update(['status' => 'REJECTED']);

            if ($signedNotice) {
                $this->storeUploadedNotice($folder, $signedNotice, 'SIGNED_CANCELLATION_NOTICE', $actorEmpId);
            }

            $folder->update([
                'status' => $targetStatus,
                'pre_cancellation_status' => null,
                'cancelled_at' => $now,
                'cancelled_by_id' => $actorEmpId,
                'philgeps_cancelled_at' => $folder->requiresPhilgepsPosting() && !empty($folder->philgeps_reference_number) ? $now : $folder->philgeps_cancelled_at,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => $isPoStage ? 'PO_CANCELLED' : 'PR_CANCELLED',
                'actor_id' => $actorEmpId,
                'remarks' => 'Final cancellation confirmed. COB/APP budget released.'
                    . (!empty($cancelledPoNumbers) ? ' Cancelled order(s): ' . implode(', ', $cancelledPoNumbers) . '.' : ''),
                'created_at' => $now,
            ]);

            return $folder->fresh();
        });
    }

    /**
     * Clone / Re-File a formally cancelled PR as a brand-new Draft PR (COA-compliant alternative to undoing cancellation).
     * Re-validates live COB/APP remaining budget for every linked item and leaves the cancelled PR permanently intact.
     */
    public function cloneAsNewPr(ProcurementFolder $source, User $actor): ProcurementFolder
    {
        if (!in_array($source->status, ['CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED'], true)) {
            throw new \RuntimeException('Only formally cancelled Purchase Requests can be cloned as a new PR.');
        }

        $isAuthorized = $actor->hasAnyRole(['System Admin', 'Procurement Officer'])
            || (int) $source->created_by_id === (int) $actor->id
            || ($actor->office_id && (int) $source->office_id === (int) $actor->office_id && $actor->hasRole('Admin Designate'));

        if (!$isAuthorized) {
            throw new \RuntimeException('You are not authorized to clone this cancelled Purchase Request.');
        }

        $source->loadMissing(['prItems.appLineItem']);
        $sourceRef = $source->pr_number ?: $source->tracking_number;

        // Pre-validate live COB/APP remaining budget before creating the cloned draft
        foreach ($source->prItems as $item) {
            if ($item->appLineItem) {
                $needed = (float) ($item->quantity * $item->estimated_unit_cost);
                $available = (float) $item->appLineItem->remaining_budget;
                if ($needed > $available + 0.01) {
                    $desc = $item->item_desc ?: 'Line Item';
                    throw new \RuntimeException(
                        "Insufficient remaining COB/APP budget to clone \"{$desc}\" (needed: ₱" . number_format($needed, 2) . ', available: ₱' . number_format($available, 2) . ').'
                    );
                }
            }
        }

        return DB::transaction(function () use ($source, $actor, $sourceRef) {
            $seq = ProcurementFolder::where('tracking_number', 'LIKE', 'TRK-' . now()->year . '-%')->count() + 1;
            $newTracking = 'TRK-' . now()->year . '-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
            while (ProcurementFolder::where('tracking_number', $newTracking)->exists()) {
                $seq++;
                $newTracking = 'TRK-' . now()->year . '-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
            }

            ProcurementFolder::$skipAutoDocumentGeneration = true;
            try {
                $cloned = ProcurementFolder::create([
                    'tracking_number' => $newTracking,
                    'status' => 'DRAFT',
                    'revision_no' => 0,
                    'cloned_from_folder_id' => $source->id,
                    'office_id' => $source->office_id,
                    'requesting_unit' => $source->requesting_unit,
                    'overall_purpose' => $source->overall_purpose,
                    'project_title' => $source->project_title,
                    'procurement_category' => $source->procurement_category,
                    'procurement_method' => $source->procurement_method,
                    'request_type' => $source->request_type,
                    'created_by_id' => $actor->id,
                    'requested_by_id' => $source->requested_by_id ?? $actor->employee_id,
                    'requested_by_designation' => $source->requested_by_designation,
                    'recommended_by_id' => $source->recommended_by_id,
                    'recommended_by_designation' => $source->recommended_by_designation,
                    'approved_by_id' => $source->approved_by_id,
                    'approved_by_designation' => $source->approved_by_designation,
                ]);
            } finally {
                ProcurementFolder::$skipAutoDocumentGeneration = false;
            }

            foreach ($source->prItems as $item) {
                $newItem = $cloned->prItems()->create([
                    'app_line_item_id' => $item->app_line_item_id,
                    'cob_item_id' => $item->cob_item_id,
                    'item_description_override' => $item->item_description_override,
                    'unit' => $item->unit,
                    'total_qty' => $item->total_qty,
                    'unit_cost' => $item->unit_cost,
                    'estimated_unit_cost' => $item->estimated_unit_cost,
                ]);

                if ($item->appLineItem) {
                    $item->appLineItem->increment('utilized_budget', (float) $newItem->estimated_total_cost);
                }
            }

            ProcurementLog::create([
                'procurement_folder_id' => $cloned->id,
                'action' => 'CLONED_FROM_CANCELLED',
                'actor_id' => $actor->employee_id,
                'remarks' => "Cloned as new Draft PR ({$newTracking}) from cancelled PR {$sourceRef}. Original cancelled PR remains archived for COA audit.",
                'created_at' => now(),
            ]);

            return $cloned->fresh(['prItems']);
        });
    }

    /**
     * Creator recalls a CREATOR_SIGNED PR back to DRAFT for editing before it is forwarded/received by the Recommending Officer.
     */
    public function recallForEdit(ProcurementFolder $folder, User $actor): ProcurementFolder
    {
        if ($folder->status !== 'CREATOR_SIGNED') {
            throw new \RuntimeException('Only signed PRs that have not yet been forwarded to the Recommending Officer can be recalled for editing.');
        }

        $isAuthorized = (int) $folder->created_by_id === (int) $actor->id
            || $actor->hasRole('System Admin');

        if (!$isAuthorized) {
            throw new \RuntimeException('Only the PR creator or System Admin may recall this PR for editing.');
        }

        DB::transaction(function () use ($folder, $actor) {
            $folder->update([
                'status' => 'DRAFT',
                'requested_signed_at' => null,
            ]);

            ApprovalTask::where('document_type', ProcurementFolder::class)
                ->where('document_id', $folder->id)
                ->where('status', 'PENDING')
                ->update(['status' => 'REJECTED']);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'RECALLED_FOR_EDIT',
                'actor_id' => $actor->employee_id,
                'remarks' => 'Creator recalled PR back to Draft for editing prior to Recommending Officer transmittal.',
                'created_at' => now(),
            ]);
        });

        return $folder->fresh();
    }

    /**
     * Procurement Officer / System Admin formally returns an Approved or Canvassing PR to the creator
     * as RETURNED_FOR_EDIT (archiving the current PR PDF and clearing downstream signatures for re-routing).
     */
    public function returnForRevision(ProcurementFolder $folder, User $actor, string $reason): ProcurementFolder
    {
        if (!$actor->hasAnyRole(['Procurement Officer', 'System Admin'])) {
            throw new \RuntimeException('Only the Procurement Officer or System Admin may return an approved/canvassing PR for revision.');
        }

        if (!in_array($folder->status, ['APPROVED', 'AWAITING_RFQS', 'FOR_CANVASSING', 'FOR_AOC'], true)) {
            throw new \RuntimeException('Only Approved or Canvassing PRs (before PO/JO release) can be returned for revision.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Please state the reason for returning this PR for revision.');
        }

        return DB::transaction(function () use ($folder, $actor, $reason) {
            $this->archivePrRevision(
                folder: $folder,
                reason: "Returned for Revision: {$reason}",
                changes: ['previous_status' => $folder->status],
                actorEmployeeId: $actor->employee_id,
                clearDownstreamSignatures: true,
            );

            $folder->update([
                'status' => 'RETURNED_FOR_EDIT',
                'requested_signed_at' => null,
                'returned_to_procurement_at' => null,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'RETURNED_FOR_REVISION',
                'actor_id' => $actor->employee_id,
                'remarks' => "Returned to creator for revision — Reason: {$reason}. Previous PR PDF archived; downstream signatures cleared for re-approval.",
                'created_at' => now(),
            ]);

            return $folder->fresh();
        });
    }

    /**
     * Find all active PO/JO-requiring PRs whose event date is tomorrow or already past
     * and that do not yet have any reserved or issued PO/JO.
     */
    public function findUnreservedImminentEventPrs(?string $excludeFolderId = null): \Illuminate\Support\Collection
    {
        $cutoffDate = now('Asia/Manila')->addDay()->toDateString();

        return ProcurementFolder::query()
            ->whereNotNull('event_start_date')
            ->whereDate('event_start_date', '<=', $cutoffDate)
            ->whereNotIn('status', [
                'DRAFT',
                'PO_RELEASED',
                'CANCELLED',
                'CANCELLED_BY_USER',
                'PO_CANCELLED',
                'FOR_PAYMENT_PROCESSING',
            ])
            ->where(function ($q) {
                $q->whereNull('request_type')
                    ->orWhereNotIn('request_type', ['REIMBURSEMENT_PETTY_CASH', 'CASH_ADVANCE']);
            })
            ->when($excludeFolderId, fn ($q) => $q->where('id', '!=', $excludeFolderId))
            ->whereDoesntHave('purchaseOrders', function ($po) {
                $po->whereIn('status', ['RESERVED', 'ISSUED'])
                    ->whereNull('cancelled_at');
            })
            ->orderBy('event_start_date', 'asc')
            ->get(['id', 'pr_number', 'tracking_number', 'event_start_date']);
    }

    /**
     * Throws a RuntimeException if any PR with an event tomorrow or in the past lacks a reserved PO/JO.
     */
    public function assertNoUnreservedImminentEvents(?string $excludeFolderId = null): void
    {
        $blocking = $this->findUnreservedImminentEventPrs($excludeFolderId);
        if ($blocking->isEmpty()) {
            return;
        }

        $summary = $blocking->take(5)
            ->map(function (ProcurementFolder $f) {
                $ref = $f->pr_number ?: $f->tracking_number;
                $dateStr = $f->event_start_date?->format('M d, Y') ?? '—';

                return "{$ref} ({$dateStr})";
            })
            ->implode(', ');

        if ($blocking->count() > 5) {
            $summary .= ' +' . ($blocking->count() - 5) . ' more';
        }

        throw new \RuntimeException(
            "Action Blocked: There are PR(s) with an event tomorrow or already past that still have no reserved PO/JO number: {$summary}. Please reserve a PO/JO number for those PR(s) first."
        );
    }

    /**
     * Reserve the next sequential PO or JO number for an active PR (e.g. when an event is imminent
     * while the PR is still in approval or canvassing). Cannot be printed or released until formally issued.
     */
    public function reserveOrderNumber(
        ProcurementFolder $folder,
        User $actor,
        string $reason,
        ?string $customOrderType = null,
        ?string $poDate = null
    ): PurchaseOrder {
        if (!$actor->hasAnyRole(['Procurement Officer', 'System Admin'])) {
            throw new \RuntimeException('Only the Procurement Officer or System Admin may reserve a PO/JO number.');
        }

        if (!$folder->requiresPoJo()) {
            throw new \RuntimeException('Reimbursement / Petty Cash and Cash Advance requests do not require a PO or JO.');
        }

        if (in_array($folder->status, ['DRAFT', 'PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED', 'FOR_PAYMENT_PROCESSING'], true)) {
            throw new \RuntimeException('Cannot reserve a PO/JO number for a draft, already-released, or cancelled request.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Please state the reason for reserving a PO/JO number (e.g., imminent event date).');
        }

        $parsedPoDate = $poDate
            ? \Carbon\Carbon::parse($poDate, 'Asia/Manila')->startOfDay()
            : now('Asia/Manila')->startOfDay();

        if ($folder->event_start_date) {
            $eventDate = $folder->event_start_date->copy()->timezone('Asia/Manila')->startOfDay();
            if ($parsedPoDate->gt($eventDate)) {
                throw new \RuntimeException(
                    "Cannot reserve PO/JO: PO Date ({$parsedPoDate->format('M d, Y')}) cannot be past the PR's event date ({$eventDate->format('M d, Y')}). Set the PO Date on or before {$eventDate->format('M d, Y')}."
                );
            }
        }

        $this->assertNoUnreservedImminentEvents($folder->id);

        $orderType = strtoupper((string) ($customOrderType ?: $folder->order_document_type));
        if (!in_array($orderType, ['PO', 'JO'], true)) {
            $orderType = $folder->order_document_type;
        }

        return DB::transaction(function () use ($folder, $actor, $reason, $orderType, $parsedPoDate) {
            $now = now();
            $poDateStr = $parsedPoDate->toDateString();
            $reservedNumber = PurchaseOrder::generateNextOrderNumber($orderType, $poDateStr);

            $po = PurchaseOrder::create([
                'folder_id' => $folder->id,
                'po_number' => $reservedNumber,
                'order_type' => $orderType,
                'po_date' => $poDateStr,
                'status' => 'RESERVED',
                'routing_status' => 'RESERVED',
                'supplier_id' => null,
                'total_amount' => 0,
                'reserved_at' => $now,
                'reserved_by_id' => $actor->employee_id,
                'reservation_reason' => $reason,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'PO_NUMBER_RESERVED',
                'actor_id' => $actor->employee_id,
                'remarks' => "Reserved sequential {$orderType} No. {$reservedNumber} (PO Date: {$parsedPoDate->format('M d, Y')}) — Reason: {$reason}. Order cannot be printed until PR & AOC are approved and formally issued.",
                'created_at' => $now,
            ]);

            return $po;
        });
    }

    /**
     * Stage-gated cancellation for a PR or issued PO/JO.
     * Generates an official Request / Notice of Cancellation PDF requiring End-User & Head of Office signatures,
     * rolls back COB/APP utilized budget, cancels active ApprovalTasks & PurchaseOrders, and logs the revision.
     */
    public function cancelProcurement(
        ProcurementFolder $folder,
        User $actor,
        string $reason,
        ?UploadedFile $supportingMemo = null
    ): array {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('A cancellation reason is required.');
        }

        if (in_array($folder->status, ['CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED'], true)) {
            throw new \RuntimeException('This procurement request is already cancelled.');
        }

        $isPoReleased = $folder->status === 'PO_RELEASED'
            || $folder->purchaseOrders()->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 'CANCELLED'))->exists();

        $isOfficer = $actor->hasAnyRole(['System Admin', 'Procurement Officer'])
            || ($actor->employee_id && (int) $folder->approved_by_id === (int) $actor->employee_id);
        $isCreator = (int) $folder->created_by_id === (int) $actor->id;

        if ($isPoReleased && !$isOfficer) {
            throw new \RuntimeException('Once a PO or JO has been issued, only the Procurement Officer, Approving Officer, or System Admin may cancel it.');
        }

        if (!$isPoReleased && !$isOfficer && !$isCreator) {
            throw new \RuntimeException('You are not authorized to cancel this Purchase Request.');
        }

        $actorEmpId = $actor->employee_id;
        $targetStatus = $isPoReleased
            ? 'PO_CANCELLED'
            : ($isCreator && !$isOfficer ? 'CANCELLED_BY_USER' : 'CANCELLED');

        return DB::transaction(function () use ($folder, $actorEmpId, $reason, $supportingMemo, $isPoReleased, $targetStatus) {
            $now = now();
            $folder->loadMissing(['prItems.appLineItem', 'office.parent', 'creator.employee', 'requestedBy', 'recommendedBy', 'approvedBy', 'purchaseOrders.supplier']);

            // 1. Roll back COB/APP utilized budget
            foreach ($folder->prItems as $item) {
                if ($item->appLineItem) {
                    $rollback = (float) ($item->quantity * $item->estimated_unit_cost);
                    if ($rollback > 0) {
                        $item->appLineItem->decrement('utilized_budget', $rollback);
                    }
                }
            }

            // 2. Cancel any active POs/JOs while preserving sequential numbers & PDFs for COA audit
            $cancelledPoNumbers = [];
            foreach ($folder->purchaseOrders as $po) {
                if (!$po->isCancelled()) {
                    $po->update([
                        'status' => 'CANCELLED',
                        'cancelled_at' => $now,
                        'cancelled_by_id' => $actorEmpId,
                        'cancellation_reason' => $reason,
                    ]);
                    $cancelledPoNumbers[] = $po->po_number;
                }
            }

            // 3. Cancel pending ApprovalTasks
            ApprovalTask::where('document_type', ProcurementFolder::class)
                ->where('document_id', $folder->id)
                ->where('status', 'PENDING')
                ->update(['status' => 'REJECTED']);

            // 4. Update folder status & cancellation metadata
            $nextRev = ((int) $folder->revision_no) + 1;
            $folder->update([
                'status' => $targetStatus,
                'revision_no' => $nextRev,
                'cancellation_reason' => $reason,
                'cancelled_at' => $now,
                'cancelled_by_id' => $actorEmpId,
                'philgeps_cancelled_at' => $folder->requiresPhilgepsPosting() && !empty($folder->philgeps_reference_number) ? $now : $folder->philgeps_cancelled_at,
            ]);

            // 5. Store optional uploaded supporting memo
            if ($supportingMemo) {
                $this->storeUploadedNotice($folder, $supportingMemo, 'CANCELLATION_MEMO', $actorEmpId);
            }

            // 6. Generate official Cancellation Notice / Request PDF (with End-User + Head of Office signature blocks)
            $noticeAttachment = $this->generateCancellationNoticePdf($folder->fresh([
                'office.parent',
                'creator.employee',
                'requestedBy',
                'recommendedBy',
                'approvedBy',
                'prItems',
                'purchaseOrders.supplier',
            ]), $reason, $isPoReleased, $cancelledPoNumbers, $actorEmpId);

            // 7. Record revision & audit trail log
            $revision = ProcurementRevision::create([
                'procurement_folder_id' => $folder->id,
                'revision_no' => $nextRev,
                'revision_type' => $isPoReleased ? 'PO_CANCELLATION' : 'PR_CANCELLATION',
                'actor_id' => $actorEmpId,
                'reason' => $reason,
                'changes' => [
                    'new_status' => $targetStatus,
                    'cancelled_pos' => $cancelledPoNumbers,
                    'requires_philgeps_cancellation' => $folder->requiresPhilgepsPosting() && !empty($folder->philgeps_reference_number),
                ],
                'notice_attachment_id' => $noticeAttachment->id,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => $isPoReleased ? 'PO_CANCELLED' : 'PR_CANCELLED',
                'actor_id' => $actorEmpId,
                'remarks' => ($isPoReleased ? 'PO/JO & PR cancelled' : 'PR cancelled')
                    . " — Reason: {$reason}."
                    . (!empty($cancelledPoNumbers) ? ' Cancelled order(s): ' . implode(', ', $cancelledPoNumbers) . '.' : '')
                    . ' Official Notice of Cancellation generated (requires End-User & Head of Office signatures).',
                'created_at' => $now,
            ]);

            return [
                'revision' => $revision,
                'notice_attachment' => $noticeAttachment,
            ];
        });
    }

    /**
     * Postpone / reschedule event dates on an active PR or PO/JO without cancelling the PR or burning a new PR number.
     * Generates an official Notice of Event Postponement PDF requiring End-User & Head of Office signatures
     * (+ Supplier Conforme block if a PO/JO has been issued) and automatically updates the Events Calendar.
     *
     * @param  array<int, string>  $newEventDates
     */
    public function postponeEvent(
        ProcurementFolder $folder,
        User $actor,
        array $newEventDates,
        string $reason,
        ?UploadedFile $conformeFile = null
    ): array {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Please state the reason for postponing/rescheduling the event.');
        }

        if (in_array($folder->status, ['CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED'], true)) {
            throw new \RuntimeException('Cannot postpone an event on a cancelled request.');
        }

        $normalizedNewDates = ProcurementFolder::normalizeEventDates($newEventDates);
        if (empty($normalizedNewDates)) {
            throw new \InvalidArgumentException('Please select at least one new event date.');
        }

        $actorEmpId = $actor->employee_id;

        return DB::transaction(function () use ($folder, $actorEmpId, $normalizedNewDates, $reason, $conformeFile) {
            $now = now();
            $folder->loadMissing(['office.parent', 'creator.employee', 'requestedBy', 'recommendedBy', 'approvedBy', 'prItems', 'purchaseOrders.supplier']);

            $oldDates = $folder->resolved_event_dates;
            $oldLabel = $folder->formatted_event_dates ?? 'Not set';

            $nextRev = ((int) $folder->revision_no) + 1;
            $folder->update([
                'revision_no' => $nextRev,
                'event_dates' => $normalizedNewDates,
                'event_start_date' => $normalizedNewDates[0],
                'event_end_date' => $normalizedNewDates[count($normalizedNewDates) - 1],
            ]);

            $fresh = $folder->fresh([
                'office.parent',
                'creator.employee',
                'requestedBy',
                'recommendedBy',
                'approvedBy',
                'prItems',
                'purchaseOrders.supplier',
            ]);
            $newLabel = $fresh->formatted_event_dates ?? implode(', ', $normalizedNewDates);

            if ($conformeFile) {
                $this->storeUploadedNotice($fresh, $conformeFile, 'POSTPONEMENT_CONFORME', $actorEmpId);
            }

            $activeOrders = $fresh->purchaseOrders->reject(fn ($po) => $po->isCancelled())->values();
            $noticeAttachment = $this->generatePostponementNoticePdf($fresh, $oldLabel, $newLabel, $reason, $activeOrders, $actorEmpId);

            $revision = ProcurementRevision::create([
                'procurement_folder_id' => $fresh->id,
                'revision_no' => $nextRev,
                'revision_type' => 'EVENT_POSTPONEMENT',
                'actor_id' => $actorEmpId,
                'reason' => $reason,
                'changes' => [
                    'old_dates' => $oldDates,
                    'old_label' => $oldLabel,
                    'new_dates' => $normalizedNewDates,
                    'new_label' => $newLabel,
                ],
                'notice_attachment_id' => $noticeAttachment->id,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $fresh->id,
                'action' => 'EVENT_POSTPONED',
                'actor_id' => $actorEmpId,
                'remarks' => "Event rescheduled from {$oldLabel} to {$newLabel} — Reason: {$reason}. Notice of Postponement generated (requires End-User & Head of Office signatures).",
                'created_at' => $now,
            ]);

            return [
                'revision' => $revision,
                'notice_attachment' => $noticeAttachment,
            ];
        });
    }

    /**
     * Handle Supplier Refusal / Non-Acknowledgement of an issued PO/JO:
     * 1. Cancels the unacknowledged PO/JO (keeping sequential PO number & PDF in COA history).
     * 2. Logs a SupplierIncident on the supplier's profile and marks their quotation WITHDRAWN_REFUSED.
     * 3. Generates an official Notice of PO/JO Cancellation PDF.
     * 4. Either promotes the 2nd lowest active responsive bidder for an Amended AOC ('AWARD_SECOND_LOWEST')
     *    or returns the PR to canvassing ('RECANVASS').
     */
    public function recordSupplierRefusal(
        ProcurementFolder $folder,
        PurchaseOrder $po,
        User $actor,
        string $reason,
        string $nextAction = 'AWARD_SECOND_LOWEST',
        ?UploadedFile $refusalLetter = null
    ): array {
        if (!$actor->hasAnyRole(['Procurement Officer', 'System Admin'])) {
            throw new \RuntimeException('Only the Procurement Officer or System Admin may process a supplier PO refusal.');
        }

        if ((string) $po->folder_id !== (string) $folder->id) {
            throw new \RuntimeException('The selected PO/JO does not belong to this Purchase Request.');
        }

        if ($po->isCancelled()) {
            throw new \RuntimeException("Order {$po->po_number} is already cancelled.");
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Please enter the reason / summary of the supplier refusal letter.');
        }

        if (!in_array($nextAction, ['AWARD_SECOND_LOWEST', 'RECANVASS'], true)) {
            throw new \InvalidArgumentException('Invalid next action specified.');
        }

        $actorEmpId = $actor->employee_id;

        return DB::transaction(function () use ($folder, $po, $actorEmpId, $reason, $nextAction, $refusalLetter) {
            $now = now();
            $folder->loadMissing([
                'office.parent',
                'creator.employee',
                'requestedBy',
                'recommendedBy',
                'approvedBy',
                'prItems',
                'quotations.supplier',
                'quotations.items',
                'purchaseOrders.supplier',
            ]);

            $letterAttachment = $refusalLetter
                ? $this->storeUploadedNotice($folder, $refusalLetter, 'SUPPLIER_REFUSAL_LETTER', $actorEmpId)
                : null;

            // 1. Cancel the unacknowledged PO/JO (COA sequential history preserved)
            $po->update([
                'status' => 'CANCELLED',
                'cancelled_at' => $now,
                'cancelled_by_id' => $actorEmpId,
                'cancellation_reason' => "Supplier Refusal / Non-Acknowledgement: {$reason}",
            ]);

            // 2. Log Supplier Incident
            $incident = SupplierIncident::create([
                'supplier_id' => $po->supplier_id,
                'procurement_folder_id' => $folder->id,
                'purchase_order_id' => $po->id,
                'incident_type' => 'PO_REFUSAL',
                'remarks' => $reason,
                'letter_attachment_id' => $letterAttachment?->id,
                'recorded_by_id' => $actorEmpId,
            ]);

            // 3. Mark refusing supplier's quotation as WITHDRAWN_REFUSED and find affected PR items
            $refusedQuote = $folder->quotations->firstWhere('supplier_id', $po->supplier_id);
            $affectedPrItemIds = [];
            if ($refusedQuote) {
                $affectedPrItemIds = $refusedQuote->items
                    ->where('is_awarded', true)
                    ->pluck('pr_item_id')
                    ->map(fn ($id) => (string) $id)
                    ->all();

                $refusedQuote->update([
                    'bid_status' => 'WITHDRAWN_REFUSED',
                    'is_winning_bid' => false,
                    'refusal_reason' => $reason,
                    'refusal_letter_attachment_id' => $letterAttachment?->id,
                ]);
                $refusedQuote->items()->update(['is_awarded' => false]);
            }

            // 4. Promote 2nd lowest responsive bidder OR return to canvassing
            $promotedSuppliers = [];
            $fallbackToRecanvass = ($nextAction === 'RECANVASS');

            if ($nextAction === 'AWARD_SECOND_LOWEST') {
                $activeQuotes = $folder->quotations->filter(
                    fn (Quotation $q) => (string) $q->supplier_id !== (string) $po->supplier_id && $q->isActive()
                );

                if (empty($affectedPrItemIds)) {
                    $affectedPrItemIds = $folder->nonAprPrItems()->pluck('id')->map(fn ($id) => (string) $id)->all();
                }

                foreach ($affectedPrItemIds as $prItemId) {
                    $bestQuote = null;
                    $bestQi = null;

                    foreach ($activeQuotes as $q) {
                        $qi = $q->items->first(fn ($item) => (string) $item->pr_item_id === $prItemId && $item->isQuoted());
                        if (!$qi) {
                            continue;
                        }
                        if ($bestQi === null || (float) $qi->total_price < (float) $bestQi->total_price) {
                            $bestQi = $qi;
                            $bestQuote = $q;
                        }
                    }

                    if ($bestQi && $bestQuote) {
                        $bestQi->update(['is_awarded' => true]);
                        $bestQuote->update(['is_winning_bid' => true]);
                        $promotedSuppliers[(string) $bestQuote->supplier_id] = $bestQuote->supplier?->name ?? '2nd Lowest Supplier';
                    } else {
                        $fallbackToRecanvass = true;
                    }
                }
            }

            $nextRev = ((int) $folder->revision_no) + 1;
            $newStatus = $fallbackToRecanvass ? 'FOR_CANVASSING' : 'FOR_AOC';

            // Re-open AOC for Amended AOC sign-off (and clear MPhilGEPS award ref so new winner is posted)
            $folder->update([
                'status' => $newStatus,
                'revision_no' => $nextRev,
                'aoc_signed_at' => null,
                'aoc_gsu_signed_at' => null,
                'aoc_ass_signed_at' => null,
                'aoc_returned_to_procurement_at' => null,
                'philgeps_award_reference_number' => null,
                'philgeps_awarded_at' => null,
                'philgeps_awarded_by_id' => null,
            ]);

            // 5. Generate official Notice of PO/JO Cancellation PDF
            $noticeAttachment = $this->generateCancellationNoticePdf(
                $folder->fresh(['office.parent', 'creator.employee', 'requestedBy', 'recommendedBy', 'approvedBy', 'prItems', 'purchaseOrders.supplier']),
                "Supplier ({$po->supplier?->name}) refused / unable to deliver Order {$po->po_number}: {$reason}",
                true,
                [$po->po_number],
                $actorEmpId
            );

            $revision = ProcurementRevision::create([
                'procurement_folder_id' => $folder->id,
                'revision_no' => $nextRev,
                'revision_type' => $fallbackToRecanvass ? 'SUPPLIER_REFUSAL' : 'AMENDED_AOC',
                'actor_id' => $actorEmpId,
                'reason' => $reason,
                'changes' => [
                    'cancelled_po' => $po->po_number,
                    'refused_supplier' => $po->supplier?->name,
                    'next_action' => $fallbackToRecanvass ? 'RECANVASS' : 'AWARD_SECOND_LOWEST',
                    'promoted_suppliers' => array_values($promotedSuppliers),
                ],
                'notice_attachment_id' => $noticeAttachment->id,
            ]);

            $logRemarks = $fallbackToRecanvass
                ? "Supplier {$po->supplier?->name} refused Order {$po->po_number} ({$reason}). Order cancelled and PR returned to Canvassing for new RFQs."
                : "Supplier {$po->supplier?->name} refused Order {$po->po_number} ({$reason}). Order cancelled and 2nd lowest responsive bidder (" . implode(', ', $promotedSuppliers) . ') promoted for Amended AOC.';

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => $fallbackToRecanvass ? 'SUPPLIER_REFUSED_RECANVASS' : 'SUPPLIER_REFUSED_FALLBACK',
                'actor_id' => $actorEmpId,
                'remarks' => $logRemarks,
                'created_at' => $now,
            ]);

            return [
                'incident' => $incident,
                'revision' => $revision,
                'notice_attachment' => $noticeAttachment,
                'new_status' => $newStatus,
                'promoted_suppliers' => array_values($promotedSuppliers),
            ];
        });
    }

    protected function storeUploadedNotice(
        ProcurementFolder $folder,
        UploadedFile $file,
        string $attachmentType,
        ?int $actorEmployeeId
    ): ProcurementAttachment {
        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $folder->tracking_number);
        $targetDir = "{$folderDir}/notices";
        if (!$disk->exists($targetDir)) {
            $disk->makeDirectory($targetDir);
        }

        $safeName = time() . '_' . preg_replace('/[^A-Za-z0-9._\-]/', '_', $file->getClientOriginalName());
        $stored = app(FileCompressionService::class)->storeCompressed($file, $targetDir, $safeName, 'secure_procurement');

        return $folder->attachments()->create([
            'attachment_type' => $attachmentType,
            'file_path' => $stored['path'],
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: 'application/pdf',
            'file_size' => $stored['size'],
            'uploaded_by_employee_id' => $actorEmployeeId,
        ]);
    }

    /**
     * @param  array<int, string>  $cancelledPoNumbers
     */
    protected function generateCancellationNoticePdf(
        ProcurementFolder $folder,
        string $reason,
        bool $isPoCancellation,
        array $cancelledPoNumbers,
        ?int $actorEmployeeId
    ): ProcurementAttachment {
        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $folder->tracking_number);
        if (!$disk->exists("{$folderDir}/notices")) {
            $disk->makeDirectory("{$folderDir}/notices");
        }

        $stamp = now()->format('Ymd_His');
        $prefix = $isPoCancellation ? 'NOTICE_PO_CANCELLATION' : 'NOTICE_PR_CANCELLATION';
        $pdfPath = "{$folderDir}/notices/{$prefix}_{$folder->id}_{$stamp}.pdf";

        $signatories = $this->resolveNoticeSignatories($folder, $isPoCancellation);

        Pdf::view('pdf.templates.notice-cancellation', [
            'folder' => $folder,
            'reason' => $reason,
            'isPoCancellation' => $isPoCancellation,
            'cancelledPoNumbers' => $cancelledPoNumbers,
            'endUser' => $signatories['preparedBy'],
            'endorsedBy' => $signatories['endorsedBy'],
            'budgetOfficer' => $signatories['budgetOfficer'],
            'gsuHead' => $signatories['gsuHead'],
            'officeHead' => $this->resolveOfficeHeadForFolder($folder),
            'noticeDate' => now()->format('F d, Y'),
        ])->format('a4')->save($disk->path($pdfPath));

        return $folder->attachments()->create([
            'attachment_type' => $isPoCancellation ? 'NOTICE_PO_CANCELLATION' : 'NOTICE_PR_CANCELLATION',
            'file_path' => $pdfPath,
            'original_name' => ($isPoCancellation ? 'Notice_of_PO_Cancellation_' : 'Notice_of_PR_Cancellation_') . ($folder->pr_number ?: $folder->tracking_number) . '.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => $disk->exists($pdfPath) ? $disk->size($pdfPath) : 0,
            'uploaded_by_employee_id' => $actorEmployeeId,
        ]);
    }

    protected function generatePostponementNoticePdf(
        ProcurementFolder $folder,
        string $oldDatesLabel,
        string $newDatesLabel,
        string $reason,
        $activeOrders,
        ?int $actorEmployeeId
    ): ProcurementAttachment {
        $disk = Storage::disk('secure_procurement');
        $folderDir = preg_replace('/[^A-Za-z0-9\-]/', '_', (string) $folder->tracking_number);
        if (!$disk->exists("{$folderDir}/notices")) {
            $disk->makeDirectory("{$folderDir}/notices");
        }

        $stamp = now()->format('Ymd_His');
        $pdfPath = "{$folderDir}/notices/NOTICE_POSTPONEMENT_{$folder->id}_{$stamp}.pdf";

        $isPoStage = $activeOrders && $activeOrders->isNotEmpty();
        $signatories = $this->resolveNoticeSignatories($folder, $isPoStage);

        Pdf::view('pdf.templates.notice-postponement', [
            'folder' => $folder,
            'oldDatesLabel' => $oldDatesLabel,
            'newDatesLabel' => $newDatesLabel,
            'reason' => $reason,
            'activeOrders' => $activeOrders,
            'endUser' => $signatories['preparedBy'],
            'endorsedBy' => $signatories['endorsedBy'],
            'budgetOfficer' => $signatories['budgetOfficer'],
            'gsuHead' => $signatories['gsuHead'],
            'officeHead' => $this->resolveOfficeHeadForFolder($folder),
            'noticeDate' => now()->format('F d, Y'),
        ])->format('a4')->save($disk->path($pdfPath));

        return $folder->attachments()->create([
            'attachment_type' => 'NOTICE_POSTPONEMENT',
            'file_path' => $pdfPath,
            'original_name' => 'Notice_of_Event_Postponement_' . ($folder->pr_number ?: $folder->tracking_number) . '.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => $disk->exists($pdfPath) ? $disk->size($pdfPath) : 0,
            'uploaded_by_employee_id' => $actorEmployeeId,
        ]);
    }
}
