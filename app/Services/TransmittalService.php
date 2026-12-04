<?php

namespace App\Services;

use App\Jobs\GenerateProcurementDocumentsJob;
use App\Models\ApprovalTask;
use App\Models\Employee;
use App\Models\Office;
use App\Models\ProcurementCategory;
use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\SignatoryRegistry;
use App\Models\Transmittal;
use App\Models\TransmittalLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TransmittalService
{
    /**
     * Build the manual verification checklist items for GSU Procurement Officer review.
     *
     * @return array<int, array{key: string, label: string, sublabel: string, required: bool}>
     */
    public function buildAttachmentChecklist(ProcurementFolder $folder): array
    {
        $folder->loadMissing(['attachments', 'prItems']);
        $items = [];

        $hasPr = $folder->attachments->contains('attachment_type', 'SYSTEM_PR');
        $items[] = [
            'key' => 'system_pr',
            'label' => 'Purchase Request (PR) Form',
            'sublabel' => $hasPr
                ? 'Verified PR details, quantities, and Creator + Recommending Officer signatures.'
                : 'Purchase Request form generated and verified.',
            'required' => true,
        ];

        $items[] = [
            'key' => 'system_cover',
            'label' => 'Transmittal / Cover Letter',
            'sublabel' => 'Verified requesting office cover letter and signatory.',
            'required' => true,
        ];

        $hasAbc = $folder->prItems->sum(fn ($item) => (float) ($item->estimated_unit_cost ?? $item->unit_cost ?? 0.0)) > 0.0;
        if ($hasAbc) {
            $items[] = [
                'key' => 'system_abc',
                'label' => 'Approved Budget for the Contract (ABC)',
                'sublabel' => 'Verified ABC amounts match the Purchase Request line items.',
                'required' => true,
            ];
        }

        if (!empty($folder->procurement_category)) {
            $category = ProcurementCategory::where('name', $folder->procurement_category)->first();
            if ($category && !empty($category->audit_requirement)) {
                $items[] = [
                    'key' => 'category_audit',
                    'label' => "COA Audit Requirement ({$category->name})",
                    'sublabel' => $category->audit_requirement,
                    'required' => true,
                ];
            }
        }

        $supportingAttachments = $folder->attachments->filter(
            fn ($att) => !str_starts_with((string) $att->attachment_type, 'SYSTEM_')
        );

        foreach ($supportingAttachments as $att) {
            $items[] = [
                'key' => 'attachment_' . $att->id,
                'label' => 'Supporting Attachment: ' . $att->original_name,
                'sublabel' => 'Reviewed uploaded supporting document for completeness and legibility.',
                'required' => true,
            ];
        }

        return $items;
    }

    /**
     * Validate GSU receipt + full checklist completion, assign official PR number, and queue for CU transmittal.
     */
    public function verifyAndAssignPrNumber(
        ProcurementFolder $folder,
        string $prNumber,
        array $checkedKeys,
        int $actorEmployeeId
    ): ProcurementFolder {
        if ($folder->status !== 'SUBMITTED_TO_GSU') {
            throw new \RuntimeException('This PR is not pending GSU checklist verification.');
        }

        if (is_null($folder->gsu_received_at)) {
            throw new \RuntimeException('You must receive this Purchase Request first before verifying attachments or assigning an official PR Number.');
        }

        $checklist = $this->buildAttachmentChecklist($folder);
        $missing = collect($checklist)
            ->filter(fn ($item) => $item['required'] && !in_array($item['key'], $checkedKeys, true))
            ->pluck('label')
            ->all();

        if (!empty($missing)) {
            throw new \RuntimeException('All checklist items must be manually checked before assigning an official PR number.');
        }

        $verifiedSnapshot = collect($checklist)->map(fn ($item) => [
            'key' => $item['key'],
            'label' => $item['label'],
            'checked' => true,
            'verified_at' => now()->toIso8601String(),
        ])->values()->all();

        DB::transaction(function () use ($folder, $prNumber, $verifiedSnapshot, $actorEmployeeId) {
            $folder->update([
                'pr_number' => $prNumber,
                'status' => 'READY_FOR_TRANSMITTAL',
                'gsu_accepted_at' => now(),
                'gsu_accepted_by_id' => $actorEmployeeId,
                'gsu_checklist' => $verifiedSnapshot,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'GSU_VERIFIED',
                'actor_id' => $actorEmployeeId,
                'remarks' => "All attachment checklist items manually verified by Procurement Officer. Assigned official PR Number: {$prNumber}. Ready for transmittal to Comptrollership Unit (CU Processor).",
            ]);
        });

        GenerateProcurementDocumentsJob::dispatchSync($folder->fresh());

        return $folder->fresh();
    }

    protected function resolveActiveProcurementOfficer(): ?Employee
    {
        $user = User::role('Procurement Officer')
            ->where('is_active', true)
            ->whereNotNull('employee_id')
            ->with('employee')
            ->orderBy('id')
            ->first();

        return $user?->employee;
    }

    /**
     * Automatically create a formal Transmittal & log entry when a single PR transitions between workflow stages.
     */
    public function createAutoStageTransmittal(
        ProcurementFolder $folder,
        string $stage,
        int $actorEmployeeId,
        ?string $remarks = null
    ): Transmittal {
        $folder->loadMissing(['office', 'recommendedBy', 'approvedBy']);
        $actor = Employee::find($actorEmployeeId);
        $actorUserId = auth()->id();
        $procOfficer = $stage === 'RECOMMENDING_TO_GSU' ? $this->resolveActiveProcurementOfficer() : null;

        $meta = match ($stage) {
            'CREATOR_TO_RECOMMENDING' => [
                'from_office' => $folder->office?->name ?? $folder->requesting_unit ?? ($actor?->office_division ?: 'Requesting Unit'),
                'from_office_id' => $folder->office_id,
                'to_office' => $folder->recommendedBy
                    ? ($folder->recommendedBy->fullname . ' (' . ($folder->recommendedBy->designation ?: 'Recommending Officer') . ')')
                    : 'Recommending Officer',
                'to_office_id' => null,
                'to_employee_id' => $folder->recommended_by_id,
                'to_role' => null,
                'log_action' => 'FORWARDED_TO_RECOMMENDING',
            ],
            'RECOMMENDING_TO_GSU' => [
                'from_office' => $actor
                    ? ($actor->fullname . ' — ' . ($actor->office_division ?: 'Recommending Office'))
                    : 'Recommending Office',
                'from_office_id' => $folder->office_id,
                'to_office' => $procOfficer
                    ? ($procOfficer->fullname . ' (' . ($procOfficer->designation ?: 'Procurement Officer') . ')')
                    : 'Procurement Officer',
                'to_office_id' => Office::where('acronym', 'GSU')->value('id'),
                'to_employee_id' => $procOfficer?->id,
                'to_role' => 'Procurement Officer',
                'log_action' => 'FORWARDED_TO_GSU',
            ],
            'BUDGET_TO_APPROVING' => [
                'from_office' => 'Comptrollership Unit — Budget Officer',
                'from_office_id' => null,
                'to_office' => $folder->approvedBy
                    ? ($folder->approvedBy->fullname . ' (' . ($folder->approvedBy->designation ?: 'Approving Officer') . ')')
                    : 'Approving Officer',
                'to_office_id' => null,
                'to_employee_id' => $folder->approved_by_id,
                'to_role' => null,
                'log_action' => 'FORWARDED_TO_APPROVING',
            ],
            default => throw new \InvalidArgumentException("Unsupported auto transmittal stage: {$stage}"),
        };

        return DB::transaction(function () use ($folder, $stage, $meta, $actorEmployeeId, $actorUserId, $remarks) {
            $now = now();

            $transmittal = Transmittal::create([
                'transmittal_number' => Transmittal::generateNextNumber(),
                'stage' => $stage,
                'from_office' => $meta['from_office'],
                'from_office_id' => $meta['from_office_id'],
                'to_office' => $meta['to_office'],
                'to_office_id' => $meta['to_office_id'],
                'to_employee_id' => $meta['to_employee_id'],
                'to_role' => $meta['to_role'],
                'forwarded_by_id' => $actorEmployeeId,
                'forwarded_at' => $now,
                'status' => 'IN_TRANSIT',
                'remarks' => $remarks ?: null,
            ]);

            $transmittal->items()->create([
                'procurement_folder_id' => $folder->id,
            ]);

            if ($meta['to_employee_id']) {
                ApprovalTask::where('document_type', ProcurementFolder::class)
                    ->where('document_id', $folder->id)
                    ->where('target_employee_id', $meta['to_employee_id'])
                    ->where('status', 'PENDING')
                    ->update([
                        'transmittal_id' => $transmittal->id,
                        'received_at' => null,
                        'received_by_employee_id' => null,
                    ]);
            }

            TransmittalLog::create([
                'transmittal_id' => $transmittal->id,
                'procurement_folder_id' => $folder->id,
                'action' => 'FORWARDED',
                'actor_employee_id' => $actorEmployeeId,
                'actor_user_id' => $actorUserId,
                'from_office' => $meta['from_office'],
                'to_office' => $meta['to_office'],
                'to_employee_id' => $meta['to_employee_id'],
                'remarks' => $remarks ?: "Forwarded via Transmittal {$transmittal->transmittal_number} ({$transmittal->stage_label}).",
                'logged_at' => $now,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => $meta['log_action'],
                'actor_id' => $actorEmployeeId,
                'remarks' => "Forwarded to {$meta['to_office']} via Transmittal {$transmittal->transmittal_number}" . ($remarks ? " — {$remarks}" : '. Awaiting officer receipt.'),
            ]);

            return $transmittal->load(['folders.office', 'folders.prItems', 'forwardedBy', 'toEmployee']);
        });
    }

    /**
     * Resolve the next workflow transmittal stage and recipient details for a signed/ready PR folder.
     *
     * @return array{stage: string, to_office: string, to_employee_id: int|null, to_role: string|null, group_key: string}|null
     */
    public function resolveWorkflowForwardMeta(ProcurementFolder $folder): ?array
    {
        $folder->loadMissing(['recommendedBy', 'approvedBy']);

        return match ($folder->status) {
            'CREATOR_SIGNED' => [
                'stage' => 'CREATOR_TO_RECOMMENDING',
                'to_office' => $folder->recommendedBy
                    ? ($folder->recommendedBy->fullname . ' (' . ($folder->recommendedBy->designation ?: 'Recommending Officer') . ')')
                    : 'Recommending Officer',
                'to_employee_id' => $folder->recommended_by_id,
                'to_role' => null,
                'group_key' => 'CREATOR_TO_RECOMMENDING:' . ($folder->recommended_by_id ?? '0'),
            ],
            'RECOMMENDED_SIGNED' => (function () {
                $procOfficer = $this->resolveActiveProcurementOfficer();

                return [
                    'stage' => 'RECOMMENDING_TO_GSU',
                    'to_office' => $procOfficer
                        ? ($procOfficer->fullname . ' (' . ($procOfficer->designation ?: 'Procurement Officer') . ')')
                        : 'Procurement Officer',
                    'to_employee_id' => $procOfficer?->id,
                    'to_role' => 'Procurement Officer',
                    'group_key' => 'RECOMMENDING_TO_GSU:' . ($procOfficer?->id ?? 'GSU'),
                ];
            })(),
            'READY_FOR_TRANSMITTAL' => [
                'stage' => 'GSU_TO_CU',
                'to_office' => 'Comptrollership Unit (CU Processor)',
                'to_employee_id' => null,
                'to_role' => 'CU Processor',
                'group_key' => 'GSU_TO_CU:CU',
            ],
            'CU_STAMPED' => (function () {
                $budgetOfficerId = SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER');
                $budgetOfficer = $budgetOfficerId ? Employee::find($budgetOfficerId) : null;

                return [
                    'stage' => 'CU_TO_BUDGET',
                    'to_office' => $budgetOfficer ? ($budgetOfficer->fullname . ' (Budget Officer)') : 'Budget Officer',
                    'to_employee_id' => $budgetOfficerId,
                    'to_role' => null,
                    'group_key' => 'CU_TO_BUDGET:' . ($budgetOfficerId ?? '0'),
                ];
            })(),
            'BUDGET_SIGNED' => [
                'stage' => 'BUDGET_TO_APPROVING',
                'to_office' => $folder->approvedBy
                    ? ($folder->approvedBy->fullname . ' (' . ($folder->approvedBy->designation ?: 'Approving Officer') . ')')
                    : 'Approving Officer',
                'to_employee_id' => $folder->approved_by_id,
                'to_role' => null,
                'group_key' => 'BUDGET_TO_APPROVING:' . ($folder->approved_by_id ?? '0'),
            ],
            default => null,
        };
    }

    /**
     * Create a bulk workflow Transmittal batch for any stage (Creator→Recommending,
     * Recommending→GSU, GSU→CU, CU→Budget, or Budget→Approving) and log every forwarded item.
     */
    public function createBulkTransmittal(
        array $folderIds,
        string $stage,
        int $actorEmployeeId,
        ?string $remarks = null
    ): Transmittal {
        $folderIds = array_values(array_unique(array_filter($folderIds)));
        if (empty($folderIds)) {
            throw new \RuntimeException('Please select at least one Purchase Request to include in the transmittal.');
        }

        $actor = Employee::find($actorEmployeeId);
        $actorUserId = auth()->id();

        return DB::transaction(function () use ($folderIds, $stage, $actor, $actorEmployeeId, $actorUserId, $remarks) {
            $folders = ProcurementFolder::with(['office', 'recommendedBy', 'approvedBy'])
                ->whereIn('id', $folderIds)
                ->lockForUpdate()
                ->get();

            if ($folders->count() !== count($folderIds)) {
                throw new \RuntimeException('One or more selected Purchase Requests could not be found.');
            }

            $first = $folders->first();
            $budgetOfficerId = SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER');
            $budgetOfficer = $budgetOfficerId ? Employee::find($budgetOfficerId) : null;
            $procOfficer = $stage === 'RECOMMENDING_TO_GSU' ? $this->resolveActiveProcurementOfficer() : null;

            [$expectedStatus, $nextStatus, $requiresPrNumber, $fromOffice, $fromOfficeId, $toOffice, $toOfficeId, $toEmployeeId, $toRole, $logAction] = match ($stage) {
                'CREATOR_TO_RECOMMENDING' => [
                    'CREATOR_SIGNED',
                    'ROUTING',
                    false,
                    $first->office?->name ?? $first->requesting_unit ?? ($actor?->office_division ?: 'Requesting Office'),
                    $first->office_id,
                    $first->recommendedBy
                        ? ($first->recommendedBy->fullname . ' (' . ($first->recommendedBy->designation ?: 'Recommending Officer') . ')')
                        : 'Recommending Officer',
                    null,
                    $first->recommended_by_id,
                    null,
                    'FORWARDED_TO_RECOMMENDING',
                ],
                'RECOMMENDING_TO_GSU' => [
                    'RECOMMENDED_SIGNED',
                    'SUBMITTED_TO_GSU',
                    false,
                    $actor ? ($actor->fullname . ' — ' . ($actor->office_division ?: 'Recommending Office')) : 'Recommending Office',
                    $first->office_id,
                    $procOfficer
                        ? ($procOfficer->fullname . ' (' . ($procOfficer->designation ?: 'Procurement Officer') . ')')
                        : 'Procurement Officer',
                    Office::where('acronym', 'GSU')->value('id'),
                    $procOfficer?->id,
                    'Procurement Officer',
                    'FORWARDED_TO_GSU',
                ],
                'GSU_TO_CU' => [
                    'READY_FOR_TRANSMITTAL',
                    'FOR_CU_RECEIVING',
                    true,
                    'General Services Unit (GSU)',
                    Office::where('acronym', 'GSU')->value('id'),
                    'Comptrollership Unit (CU Processor)',
                    Office::where('acronym', 'CU')->value('id'),
                    null,
                    'CU Processor',
                    'TRANSMITTED_TO_CU',
                ],
                'CU_TO_BUDGET' => [
                    'CU_STAMPED',
                    'ROUTING',
                    true,
                    'Comptrollership Unit (CU Processor)',
                    Office::where('acronym', 'CU')->value('id'),
                    $budgetOfficer ? ($budgetOfficer->fullname . ' (Budget Officer)') : 'Budget Officer',
                    null,
                    $budgetOfficerId,
                    null,
                    'TRANSMITTED_TO_BUDGET',
                ],
                'BUDGET_TO_APPROVING' => [
                    'BUDGET_SIGNED',
                    'ROUTING',
                    true,
                    'Comptrollership Unit — Budget Officer',
                    null,
                    $first->approvedBy
                        ? ($first->approvedBy->fullname . ' (' . ($first->approvedBy->designation ?: 'Approving Officer') . ')')
                        : 'Approving Officer',
                    null,
                    $first->approved_by_id,
                    null,
                    'FORWARDED_TO_APPROVING',
                ],
                default => throw new \InvalidArgumentException("Unsupported transmittal stage: {$stage}"),
            };

            foreach ($folders as $folder) {
                if ($folder->status !== $expectedStatus) {
                    $ref = $folder->pr_number ?: $folder->tracking_number;
                    throw new \RuntimeException("PR {$ref} is not ready for this forwarding step (current status: {$folder->status_label}).");
                }
                if ($requiresPrNumber && empty($folder->pr_number)) {
                    throw new \RuntimeException("PR {$folder->tracking_number} must have an official PR Number before forwarding.");
                }
                if ($stage === 'CREATOR_TO_RECOMMENDING' && $folder->recommended_by_id !== $toEmployeeId) {
                    throw new \RuntimeException('Selected Purchase Requests have different Recommending Officers. Please select PRs with the same next recipient.');
                }
                if ($stage === 'BUDGET_TO_APPROVING' && $folder->approved_by_id !== $toEmployeeId) {
                    throw new \RuntimeException('Selected Purchase Requests have different Approving Officers. Please select PRs with the same next recipient.');
                }
            }

            $now = now();

            $transmittal = Transmittal::create([
                'transmittal_number' => Transmittal::generateNextNumber(),
                'stage' => $stage,
                'from_office' => $fromOffice,
                'from_office_id' => $fromOfficeId,
                'to_office' => $toOffice,
                'to_office_id' => $toOfficeId,
                'to_employee_id' => $toEmployeeId,
                'to_role' => $toRole,
                'forwarded_by_id' => $actorEmployeeId,
                'forwarded_at' => $now,
                'status' => 'IN_TRANSIT',
                'remarks' => $remarks ?: null,
            ]);

            foreach ($folders as $folder) {
                $transmittal->items()->create([
                    'procurement_folder_id' => $folder->id,
                ]);

                $updateFields = ['status' => $nextStatus];
                if ($stage === 'RECOMMENDING_TO_GSU') {
                    $updateFields['gsu_received_at'] = null;
                    $updateFields['gsu_received_by_id'] = null;
                }
                $folder->update($updateFields);

                if (in_array($stage, ['CREATOR_TO_RECOMMENDING', 'CU_TO_BUDGET', 'BUDGET_TO_APPROVING'], true) && $toEmployeeId) {
                    ApprovalTask::where('document_type', ProcurementFolder::class)
                        ->where('document_id', $folder->id)
                        ->where('target_employee_id', $toEmployeeId)
                        ->where('status', 'PENDING')
                        ->update([
                            'transmittal_id' => $transmittal->id,
                            'received_at' => null,
                            'received_by_employee_id' => null,
                        ]);
                }

                TransmittalLog::create([
                    'transmittal_id' => $transmittal->id,
                    'procurement_folder_id' => $folder->id,
                    'action' => 'FORWARDED',
                    'actor_employee_id' => $actorEmployeeId,
                    'actor_user_id' => $actorUserId,
                    'from_office' => $fromOffice,
                    'to_office' => $toOffice,
                    'to_employee_id' => $toEmployeeId,
                    'remarks' => $remarks ?: "Forwarded via Transmittal {$transmittal->transmittal_number} ({$transmittal->stage_label}).",
                    'logged_at' => $now,
                ]);

                ProcurementLog::create([
                    'procurement_folder_id' => $folder->id,
                    'action' => $logAction,
                    'actor_id' => $actorEmployeeId,
                    'remarks' => "Forwarded to {$toOffice} via Transmittal {$transmittal->transmittal_number}" . ($remarks ? " — {$remarks}" : '.'),
                ]);
            }

            return $transmittal->load(['folders.office', 'folders.prItems', 'forwardedBy', 'toEmployee']);
        });
    }

    /**
     * Universal Transmittal: allow ANY authenticated user to forward one or multiple documents
     * from their office to any target Employee, Office, or Role, with full movement logging.
     *
     * @param  array{to_employee_id?: int|null, to_office_id?: int|null, to_role?: string|null, to_office?: string|null, from_office?: string|null, from_office_id?: int|null}  $recipient
     */
    public function createGeneralTransmittal(
        array $folderIds,
        User $actorUser,
        array $recipient,
        ?string $remarks = null
    ): Transmittal {
        $folderIds = array_values(array_unique(array_filter($folderIds)));
        if (empty($folderIds)) {
            throw new \RuntimeException('Please select at least one document to forward in the transmittal.');
        }

        $actorEmployeeId = $actorUser->employee_id;
        if (!$actorEmployeeId) {
            throw new \RuntimeException('Your user account must be linked to an HRIS Employee profile before creating a transmittal.');
        }

        $toEmployeeId = !empty($recipient['to_employee_id']) ? (int) $recipient['to_employee_id'] : null;
        $toOfficeId = !empty($recipient['to_office_id']) ? (int) $recipient['to_office_id'] : null;
        $toRole = !empty($recipient['to_role']) ? (string) $recipient['to_role'] : null;

        if (!$toEmployeeId && !$toOfficeId && !$toRole) {
            throw new \RuntimeException('Please choose a recipient Officer, Office, or Unit to forward the document(s) to.');
        }

        $fromOfficeModel = $actorUser->office;
        $fromOffice = $recipient['from_office']
            ?? $fromOfficeModel?->name
            ?? $actorUser->employee?->office_division
            ?? 'Originating Office';
        $fromOfficeId = $recipient['from_office_id'] ?? $actorUser->office_id;

        $toEmployee = $toEmployeeId ? Employee::find($toEmployeeId) : null;
        $toOfficeModel = $toOfficeId ? Office::find($toOfficeId) : null;

        $toOffice = $recipient['to_office']
            ?? ($toEmployee
                ? ($toEmployee->fullname . ($toEmployee->office_division ? " ({$toEmployee->office_division})" : ''))
                : ($toOfficeModel?->name ?? $toRole ?? 'Receiving Office'));

        return DB::transaction(function () use (
            $folderIds,
            $actorEmployeeId,
            $actorUser,
            $fromOffice,
            $fromOfficeId,
            $toOffice,
            $toOfficeId,
            $toEmployeeId,
            $toRole,
            $remarks
        ) {
            $folders = ProcurementFolder::whereIn('id', $folderIds)->lockForUpdate()->get();

            if ($folders->count() !== count($folderIds)) {
                throw new \RuntimeException('One or more selected documents could not be found.');
            }

            $now = now();

            $transmittal = Transmittal::create([
                'transmittal_number' => Transmittal::generateNextNumber(),
                'stage' => 'GENERAL_FORWARD',
                'from_office' => $fromOffice,
                'from_office_id' => $fromOfficeId,
                'to_office' => $toOffice,
                'to_office_id' => $toOfficeId,
                'to_employee_id' => $toEmployeeId,
                'to_role' => $toRole,
                'forwarded_by_id' => $actorEmployeeId,
                'forwarded_at' => $now,
                'status' => 'IN_TRANSIT',
                'remarks' => $remarks ?: null,
            ]);

            foreach ($folders as $folder) {
                $transmittal->items()->create([
                    'procurement_folder_id' => $folder->id,
                ]);

                TransmittalLog::create([
                    'transmittal_id' => $transmittal->id,
                    'procurement_folder_id' => $folder->id,
                    'action' => 'FORWARDED',
                    'actor_employee_id' => $actorEmployeeId,
                    'actor_user_id' => $actorUser->id,
                    'from_office' => $fromOffice,
                    'to_office' => $toOffice,
                    'to_employee_id' => $toEmployeeId,
                    'remarks' => $remarks ?: "Forwarded via General Transmittal {$transmittal->transmittal_number}.",
                    'logged_at' => $now,
                ]);

                ProcurementLog::create([
                    'procurement_folder_id' => $folder->id,
                    'action' => 'TRANSMITTED',
                    'actor_id' => $actorEmployeeId,
                    'remarks' => "Forwarded from {$fromOffice} to {$toOffice} via Transmittal {$transmittal->transmittal_number}" . ($remarks ? " — {$remarks}" : '.'),
                ]);
            }

            return $transmittal->load(['folders.office', 'folders.prItems', 'forwardedBy', 'toEmployee']);
        });
    }

    /**
     * Universal Receive action for ALL remaining unreceived items on a Transmittal.
     */
    public function receiveTransmittal(Transmittal $transmittal, int $actorEmployeeId, ?int $actorUserId = null, ?string $remarks = null): Transmittal
    {
        $pendingFolderIds = $transmittal->items()
            ->whereNull('received_at')
            ->pluck('procurement_folder_id')
            ->all();

        if (empty($pendingFolderIds)) {
            throw new \RuntimeException("Transmittal {$transmittal->transmittal_number} has already been fully received.");
        }

        return $this->receiveTransmittalItems($transmittal, $pendingFolderIds, $actorEmployeeId, $actorUserId, $remarks);
    }

    /**
     * Interactive checklist receipt: receive only the selected documents on a Transmittal.
     * Supports partial receipt when not all listed documents were physically delivered.
     */
    public function receiveTransmittalItems(
        Transmittal $transmittal,
        array $receivedFolderIds,
        int $actorEmployeeId,
        ?int $actorUserId = null,
        ?string $remarks = null
    ): Transmittal {
        $receivedFolderIds = array_values(array_unique(array_filter($receivedFolderIds)));
        if (empty($receivedFolderIds)) {
            throw new \RuntimeException('Please check at least one document that was physically received.');
        }

        if ($transmittal->isFullyReceived()) {
            throw new \RuntimeException("Transmittal {$transmittal->transmittal_number} has already been fully received.");
        }

        $actorUserId = $actorUserId ?? auth()->id();

        return DB::transaction(function () use ($transmittal, $receivedFolderIds, $actorEmployeeId, $actorUserId, $remarks) {
            $now = now();
            $transmittal->load(['items.folder']);

            $matchingItems = $transmittal->items
                ->filter(fn ($item) => in_array($item->procurement_folder_id, $receivedFolderIds, true) && is_null($item->received_at));

            if ($matchingItems->isEmpty()) {
                throw new \RuntimeException('The selected document(s) have already been received or do not belong to this transmittal.');
            }

            foreach ($matchingItems as $item) {
                $item->update([
                    'received_at' => $now,
                    'received_by_id' => $actorEmployeeId,
                    'receive_status' => 'RECEIVED',
                    'item_remarks' => $remarks ?: $item->item_remarks,
                ]);

                $folder = $item->folder;
                if (!$folder) {
                    continue;
                }

                if ($transmittal->stage === 'GSU_TO_CU' && $folder->status === 'FOR_CU_RECEIVING') {
                    $folder->update([
                        'status' => 'CU_PROCESSING',
                        'cu_received_at' => $now,
                        'cu_received_by_id' => $actorEmployeeId,
                    ]);
                } elseif ($transmittal->stage === 'RECOMMENDING_TO_GSU' && $folder->status === 'SUBMITTED_TO_GSU' && is_null($folder->gsu_received_at)) {
                    $folder->update([
                        'gsu_received_at' => $now,
                        'gsu_received_by_id' => $actorEmployeeId,
                    ]);
                }

                ApprovalTask::where('document_type', ProcurementFolder::class)
                    ->where('document_id', $folder->id)
                    ->where('status', 'PENDING')
                    ->whereNull('received_at')
                    ->where(function ($q) use ($transmittal, $actorEmployeeId) {
                        $q->where('transmittal_id', $transmittal->id)
                            ->orWhere('target_employee_id', $actorEmployeeId);
                    })
                    ->update([
                        'received_at' => $now,
                        'received_by_employee_id' => $actorEmployeeId,
                    ]);

                TransmittalLog::create([
                    'transmittal_id' => $transmittal->id,
                    'procurement_folder_id' => $folder->id,
                    'action' => 'RECEIVED',
                    'actor_employee_id' => $actorEmployeeId,
                    'actor_user_id' => $actorUserId,
                    'from_office' => $transmittal->from_office,
                    'to_office' => $transmittal->to_office,
                    'to_employee_id' => $actorEmployeeId,
                    'remarks' => $remarks
                        ? "Received under Transmittal {$transmittal->transmittal_number} — {$remarks}"
                        : "Received under Transmittal {$transmittal->transmittal_number} ({$transmittal->stage_label}).",
                    'logged_at' => $now,
                ]);

                $logAction = match ($transmittal->stage) {
                    'GSU_TO_CU' => 'CU_RECEIVED',
                    'RECOMMENDING_TO_GSU' => 'GSU_RECEIVED',
                    default => 'DOCUMENT_RECEIVED',
                };

                ProcurementLog::create([
                    'procurement_folder_id' => $folder->id,
                    'action' => $logAction,
                    'actor_id' => $actorEmployeeId,
                    'remarks' => "Received by {$transmittal->to_office} under Transmittal {$transmittal->transmittal_number}" . ($remarks ? " — {$remarks}" : '.'),
                ]);
            }

            $remainingUnreceived = $transmittal->items()->whereNull('received_at')->count();

            if ($remainingUnreceived === 0) {
                $transmittal->update([
                    'received_at' => $now,
                    'received_by_id' => $actorEmployeeId,
                    'status' => 'RECEIVED',
                ]);
            } else {
                $transmittal->update([
                    'status' => 'PARTIALLY_RECEIVED',
                ]);
            }

            return $transmittal->fresh(['items.folder', 'folders', 'forwardedBy', 'receivedBy', 'toEmployee']);
        });
    }

    /**
     * Receive an individual ApprovalTask document before the signatory can review & sign it.
     */
    public function receiveApprovalTask(ApprovalTask $task, int $actorEmployeeId, ?int $actorUserId = null): ApprovalTask
    {
        if ($task->received_at) {
            return $task;
        }

        $actorUserId = $actorUserId ?? auth()->id();

        return DB::transaction(function () use ($task, $actorEmployeeId, $actorUserId) {
            $now = now();

            $task->update([
                'received_at' => $now,
                'received_by_employee_id' => $actorEmployeeId,
            ]);

            $transmittal = $task->transmittal_id ? Transmittal::find($task->transmittal_id) : null;

            if ($transmittal) {
                TransmittalLog::create([
                    'transmittal_id' => $transmittal->id,
                    'procurement_folder_id' => $task->document_type === ProcurementFolder::class ? $task->document_id : null,
                    'action' => 'RECEIVED',
                    'actor_employee_id' => $actorEmployeeId,
                    'actor_user_id' => $actorUserId,
                    'from_office' => $transmittal->from_office,
                    'to_office' => $transmittal->to_office,
                    'to_employee_id' => $actorEmployeeId,
                    'remarks' => "Document {$task->tracking_number} received by assigned officer prior to review under Transmittal {$transmittal->transmittal_number}.",
                    'logged_at' => $now,
                ]);

                // If all pending tasks linked to this transmittal are now received, mark the transmittal received
                $hasUnreceivedTasks = ApprovalTask::where('transmittal_id', $transmittal->id)
                    ->where('status', 'PENDING')
                    ->whereNull('received_at')
                    ->exists();

                if (!$hasUnreceivedTasks && is_null($transmittal->received_at)) {
                    $transmittal->update([
                        'received_at' => $now,
                        'received_by_id' => $actorEmployeeId,
                        'status' => 'RECEIVED',
                    ]);
                }
            }

            if ($task->document_type === ProcurementFolder::class) {
                $actorName = Employee::find($actorEmployeeId)?->fullname ?? 'Assigned Officer';
                $trmSuffix = $transmittal ? " under Transmittal {$transmittal->transmittal_number}" : '';

                ProcurementLog::create([
                    'procurement_folder_id' => $task->document_id,
                    'action' => 'DOCUMENT_RECEIVED',
                    'actor_id' => $actorEmployeeId,
                    'remarks' => "Document received by {$actorName}{$trmSuffix} prior to review and signature.",
                ]);
            }

            return $task->fresh(['transmittal', 'receivedByEmployee']);
        });
    }

    /**
     * Receive a submitted PR in GSU Inbox before Procurement Officer checklist verification.
     */
    public function receiveFolderInGsu(ProcurementFolder $folder, int $actorEmployeeId, ?int $actorUserId = null): ProcurementFolder
    {
        if ($folder->gsu_received_at) {
            return $folder;
        }

        $actorUserId = $actorUserId ?? auth()->id();

        return DB::transaction(function () use ($folder, $actorEmployeeId, $actorUserId) {
            $now = now();

            $transmittal = $folder->transmittals()
                ->where('stage', 'RECOMMENDING_TO_GSU')
                ->whereNull('received_at')
                ->latest('forwarded_at')
                ->first();

            if ($transmittal) {
                $this->receiveTransmittal($transmittal, $actorEmployeeId, $actorUserId);
            } else {
                $folder->update([
                    'gsu_received_at' => $now,
                    'gsu_received_by_id' => $actorEmployeeId,
                ]);

                ProcurementLog::create([
                    'procurement_folder_id' => $folder->id,
                    'action' => 'GSU_RECEIVED',
                    'actor_id' => $actorEmployeeId,
                    'remarks' => 'Received by GSU Procurement Officer prior to attachment checklist verification.',
                ]);
            }

            return $folder->fresh(['gsuReceivedBy']);
        });
    }

    /**
     * CU Processor checks and stamps a received PR with Comptrollership details prior to Budget Officer sign-off.
     */
    public function stampPrByCuProcessor(
        ProcurementFolder $folder,
        array $stampData,
        int $actorEmployeeId
    ): ProcurementFolder {
        if (!in_array($folder->status, ['CU_PROCESSING', 'CU_STAMPED'], true)) {
            throw new \RuntimeException('This PR must be received by the CU Processor before stamping.');
        }

        DB::transaction(function () use ($folder, $stampData, $actorEmployeeId) {
            $folder->update([
                'budget_cob_year' => $stampData['budget_cob_year'],
                'budget_code' => $stampData['budget_code'],
                'budget_ppa_code' => $stampData['budget_ppa_code'],
                'budget_remarks' => $stampData['budget_remarks'] ?? null,
                'cu_stamped_at' => now(),
                'cu_stamped_by_id' => $actorEmployeeId,
                'status' => 'CU_STAMPED',
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'CU_STAMPED',
                'actor_id' => $actorEmployeeId,
                'remarks' => "Checked and stamped by Comptrollership Unit (CU Processor) [COB: {$stampData['budget_cob_year']}, Code: {$stampData['budget_code']}, Charge To: {$stampData['budget_ppa_code']}]. Ready for transmittal to Budget Officer.",
            ]);
        });

        GenerateProcurementDocumentsJob::dispatchSync($folder->fresh());

        return $folder->fresh();
    }
}
