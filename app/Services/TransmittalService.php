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
use App\Notifications\DocumentReadyToForwardNotification;
use App\Notifications\IncomingTransmittalNotification;
use App\Notifications\TransmittalReceivedNotification;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TransmittalService
{
    /**
     * Resolve the Small Value Procurement (SVP1–SVP4) category and its official checklist
     * based on the PR creator's selected procurement category.
     *
     * @return array{svp_code: string, name: string, items: array<int, array<string, mixed>>}
     */
    public function resolveSvpCategory(ProcurementFolder $folder): array
    {
        $selected = trim((string) ($folder->procurement_category ?? ''));

        if ($selected !== '') {
            $category = ProcurementCategory::svpOnly()
                ->where(function ($q) use ($selected) {
                    $q->where('name', $selected)
                        ->orWhere('svp_code', strtoupper($selected));
                })
                ->first();

            if ($category && !empty($category->checklist_items)) {
                return [
                    'svp_code' => (string) $category->svp_code,
                    'name' => (string) $category->name,
                    'items' => $category->checklist_items,
                ];
            }

            $canonical = ProcurementCategory::findSvpDefinition($selected);
            if ($canonical) {
                return [
                    'svp_code' => $canonical['svp_code'],
                    'name' => $canonical['name'],
                    'items' => $canonical['checklist_items'],
                ];
            }
        }

        // Fallback mapping for legacy/unmapped category labels so GSU always sees an official SVP checklist
        $lower = mb_strtolower($selected);
        $fallbackCode = match (true) {
            str_contains($lower, 'catering') || str_contains($lower, 'training') || str_contains($lower, 'marketing') || str_contains($lower, 'give-away') || str_contains($lower, 'giveaway') || str_contains($lower, 'leasehold') => 'SVP1',
            str_contains($lower, 'repair') || str_contains($lower, 'maintenance') => 'SVP2',
            str_contains($lower, 'common-use') || str_contains($lower, 'office supplies') || str_contains($lower, 'office_supplies') || str_contains($lower, '(cse)') => 'SVP4',
            default => 'SVP3',
        };

        $fallbackDb = ProcurementCategory::svpOnly()->where('svp_code', $fallbackCode)->first();
        if ($fallbackDb && !empty($fallbackDb->checklist_items)) {
            return [
                'svp_code' => (string) $fallbackDb->svp_code,
                'name' => (string) $fallbackDb->name,
                'items' => $fallbackDb->checklist_items,
            ];
        }

        $fallbackDef = ProcurementCategory::findSvpDefinition($fallbackCode) ?? ProcurementCategory::svpDefinitions()[2];

        return [
            'svp_code' => $fallbackDef['svp_code'],
            'name' => $fallbackDef['name'],
            'items' => $fallbackDef['checklist_items'],
        ];
    }

    /**
     * Build the Small Value Procurement (SVP1–SVP4) manual verification checklist items
     * for GSU Procurement Officer review based on the PR's selected category,
     * plus mandatory MPhilGEPS Posting Notice when total PR amount exceeds ₱50,000.00.
     *
     * @return array<int, array{key: string, number: int, svp_code: string, label: string, presentation: string, sublabel: string, required: bool, requires_philgeps_ref: bool}>
     */
    public function buildAttachmentChecklist(ProcurementFolder $folder): array
    {
        $folder->loadMissing('prItems');
        $svp = $this->resolveSvpCategory($folder);

        $items = array_values(array_map(static function (array $item) use ($svp): array {
            $presentation = (string) ($item['presentation'] ?? 'original');

            return [
                'key' => (string) $item['key'],
                'number' => (int) ($item['number'] ?? 0),
                'svp_code' => $svp['svp_code'],
                'label' => (string) $item['label'],
                'presentation' => $presentation,
                'sublabel' => "Presentation: {$presentation}",
                'required' => (bool) ($item['required'] ?? true),
                'requires_philgeps_ref' => false,
            ];
        }, $svp['items']));

        if ($folder->requiresPhilgepsPosting()) {
            $items[] = [
                'key' => 'philgeps_posting_notice',
                'number' => count($items) + 1,
                'svp_code' => $svp['svp_code'],
                'label' => 'PhilGEPS Posting Notice (MPhilGEPS) — Mandatory posting by Procurement Officer for PRs ₱50,000.00 and above',
                'presentation' => 'Procurement Officer Action — MPhilGEPS Ref. No. required',
                'sublabel' => 'Mandatory MPhilGEPS posting with PhilGEPS Reference Number as proof of posting.',
                'required' => true,
                'requires_philgeps_ref' => true,
            ];
        }

        return $items;
    }

    /**
     * Validate GSU receipt + required SVP checklist completion (+ PhilGEPS reference number when > ₱50,000),
     * assign official PR number, and queue for CU transmittal.
     */
    public function verifyAndAssignPrNumber(
        ProcurementFolder $folder,
        string $prNumber,
        array $checkedKeys,
        int $actorEmployeeId,
        ?string $philgepsReferenceNumber = null
    ): ProcurementFolder {
        if ($folder->status !== 'SUBMITTED_TO_GSU') {
            throw new \RuntimeException('This PR is not pending GSU checklist verification.');
        }

        if (is_null($folder->gsu_received_at)) {
            throw new \RuntimeException('You must receive this Purchase Request first before verifying attachments or assigning an official PR Number.');
        }

        $folder->loadMissing('prItems');
        $svp = $this->resolveSvpCategory($folder);
        $checklist = $this->buildAttachmentChecklist($folder);
        $missing = collect($checklist)
            ->filter(fn ($item) => $item['required'] && !in_array($item['key'], $checkedKeys, true))
            ->pluck('label')
            ->all();

        if (!empty($missing)) {
            throw new \RuntimeException("All required {$svp['svp_code']} checklist items must be manually checked before assigning an official PR number.");
        }

        $requiresPhilgeps = $folder->requiresPhilgepsPosting();
        $cleanPhilgepsRef = $philgepsReferenceNumber !== null ? trim($philgepsReferenceNumber) : '';
        if ($requiresPhilgeps && $cleanPhilgepsRef === '') {
            throw new \RuntimeException('PhilGEPS Reference Number is required as proof of MPhilGEPS posting for Purchase Requests ₱50,000.00 and above.');
        }

        $verifiedAt = now()->toIso8601String();
        $verifiedSnapshot = collect($checklist)->map(fn ($item) => [
            'key' => $item['key'],
            'number' => $item['number'],
            'svp_code' => $item['svp_code'],
            'label' => $item['label'],
            'presentation' => $item['presentation'],
            'required' => $item['required'],
            'checked' => in_array($item['key'], $checkedKeys, true),
            'verified_at' => in_array($item['key'], $checkedKeys, true) ? $verifiedAt : null,
            'philgeps_reference_number' => !empty($item['requires_philgeps_ref']) ? $cleanPhilgepsRef : null,
        ])->values()->all();

        $requiredCount = collect($checklist)->where('required', true)->count();
        $optionalCheckedCount = collect($verifiedSnapshot)->where('required', false)->where('checked', true)->count();

        DB::transaction(function () use ($folder, $prNumber, $verifiedSnapshot, $actorEmployeeId, $svp, $requiredCount, $optionalCheckedCount, $requiresPhilgeps, $cleanPhilgepsRef) {
            $folder->update([
                'pr_number' => $prNumber,
                'status' => 'READY_FOR_TRANSMITTAL',
                'gsu_accepted_at' => now(),
                'gsu_accepted_by_id' => $actorEmployeeId,
                'gsu_checklist' => $verifiedSnapshot,
                'philgeps_reference_number' => $requiresPhilgeps ? $cleanPhilgepsRef : null,
                'philgeps_posted_at' => $requiresPhilgeps ? now() : null,
            ]);

            $optionalNote = $optionalCheckedCount > 0 ? " + {$optionalCheckedCount} if-applicable" : '';
            $philgepsNote = $requiresPhilgeps ? " MPhilGEPS Ref. No.: {$cleanPhilgepsRef}." : '';

            ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'GSU_VERIFIED',
                'actor_id' => $actorEmployeeId,
                'remarks' => "Verified {$svp['svp_code']} document checklist ({$requiredCount}/{$requiredCount} required{$optionalNote}).{$philgepsNote} Assigned official PR Number: {$prNumber}. Ready for transmittal to Comptrollership Unit (CU Admin Officer).",
            ]);
        });

        GenerateProcurementDocumentsJob::dispatchSync($folder->fresh());

        $freshFolder = $folder->fresh();
        $this->notifyReadyToForward($freshFolder);

        return $freshFolder;
    }

    protected function resolveActiveGsuHeadId(): ?int
    {
        $gsuId = Office::where('acronym', 'GSU')->value('id');
        if ($gsuId) {
            $id = SignatoryRegistry::getActiveSignatoryFor('UNIT_HEAD', $gsuId);
            if ($id) {
                return $id;
            }
        }

        return SignatoryRegistry::getActiveSignatoryFor('GSU_HEAD');
    }

    protected function resolveActiveAssHeadId(): ?int
    {
        $assId = Office::where('acronym', 'ASS')->value('id');
        if ($assId) {
            $id = SignatoryRegistry::getActiveSignatoryFor('SECTION_HEAD', $assId);
            if ($id) {
                return $id;
            }
        }

        return SignatoryRegistry::getActiveSignatoryFor('ASS_HEAD');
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

    public function buildRecipientKey(?int $toEmployeeId, ?string $toRole, ?string $toOffice): string
    {
        if ($toEmployeeId) {
            return 'EMP:' . $toEmployeeId;
        }

        if ($toRole) {
            return 'ROLE:' . $toRole;
        }

        return 'OFFICE:' . mb_strtolower(trim((string) $toOffice));
    }

    /**
     * Resolve the next workflow transmittal stage and recipient details for a signed/ready PR folder.
     *
     * @return array{stage: string, to_office: string, to_employee_id: int|null, to_role: string|null, group_key: string, recipient_key: string}|null
     */
    public function resolveWorkflowForwardMeta(ProcurementFolder $folder): ?array
    {
        $folder->loadMissing(['recommendedBy', 'approvedBy', 'creator.employee', 'office']);

        $meta = match ($folder->status) {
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
                'to_office' => 'Comptrollership Unit (CU Admin Officer)',
                'to_employee_id' => null,
                'to_role' => 'CU Admin Officer',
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
            'APPROVED' => !$folder->requiresPoJo()
                ? (function () use ($folder) {
                    $creatorEmp = $folder->creator?->employee;
                    $officeLabel = $folder->office_display_label !== '—' ? $folder->office_display_label : 'Requesting Office';

                    return [
                        'stage' => 'APPROVING_TO_CREATOR',
                        'to_office' => $creatorEmp
                            ? ($creatorEmp->fullname . " ({$officeLabel} — End-User / Creator)")
                            : "End-User / Creator ({$officeLabel})",
                        'to_employee_id' => $creatorEmp?->id,
                        'to_role' => null,
                        'group_key' => 'APPROVING_TO_CREATOR:' . ($creatorEmp?->id ?? $folder->created_by_id ?? '0'),
                    ];
                })()
                : (is_null($folder->returned_to_procurement_at)
                    ? (function () {
                        $procOfficer = $this->resolveActiveProcurementOfficer();

                        return [
                            'stage' => 'APPROVING_TO_GSU',
                            'to_office' => $procOfficer
                                ? ($procOfficer->fullname . ' (' . ($procOfficer->designation ?: 'Procurement Officer') . ')')
                                : 'Procurement Officer (GSU)',
                            'to_employee_id' => $procOfficer?->id,
                            'to_role' => 'Procurement Officer',
                            'group_key' => 'APPROVING_TO_GSU:' . ($procOfficer?->id ?? 'GSU'),
                        ];
                    })()
                    : (function () {
                        $regionalCanvasserId = SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', null);
                        $regionalCanvasser = $regionalCanvasserId ? Employee::find($regionalCanvasserId) : null;

                        return [
                            'stage' => 'GSU_TO_REGIONAL_CANVASSER',
                            'to_office' => $regionalCanvasser
                                ? ($regionalCanvasser->fullname . ' (Regional Office Canvasser)')
                                : 'Regional Office Canvasser',
                            'to_employee_id' => $regionalCanvasserId,
                            'to_role' => 'Regional Canvasser',
                            'group_key' => 'GSU_TO_REGIONAL_CANVASSER:' . ($regionalCanvasserId ?? 'CANVASS'),
                        ];
                    })()),
            'AOC_FOR_GSU_TRANSMITTAL' => (function () {
                $gsuHeadId = $this->resolveActiveGsuHeadId();
                $gsuHead = $gsuHeadId ? Employee::find($gsuHeadId) : null;

                return [
                    'stage' => 'AOC_CANVASSER_TO_GSU_HEAD',
                    'to_office' => $gsuHead
                        ? ($gsuHead->fullname . ' (GSU Head — Recommending)')
                        : 'GSU Head (Recommending Officer)',
                    'to_employee_id' => $gsuHeadId,
                    'to_role' => null,
                    'group_key' => 'AOC_CANVASSER_TO_GSU_HEAD:' . ($gsuHeadId ?? '0'),
                ];
            })(),
            'AOC_GSU_SIGNED' => (function () {
                $assHeadId = $this->resolveActiveAssHeadId();
                $assHead = $assHeadId ? Employee::find($assHeadId) : null;

                return [
                    'stage' => 'AOC_GSU_HEAD_TO_ASS_HEAD',
                    'to_office' => $assHead
                        ? ($assHead->fullname . ' (ASS Head — Approving)')
                        : 'ASS Head (Approving Officer)',
                    'to_employee_id' => $assHeadId,
                    'to_role' => null,
                    'group_key' => 'AOC_GSU_HEAD_TO_ASS_HEAD:' . ($assHeadId ?? '0'),
                ];
            })(),
            'AOC_APPROVED' => (function () {
                $procOfficer = $this->resolveActiveProcurementOfficer();

                return [
                    'stage' => 'AOC_ASS_HEAD_TO_PROCUREMENT',
                    'to_office' => $procOfficer
                        ? ($procOfficer->fullname . ' (Procurement Officer — GSU)')
                        : 'Procurement Officer (GSU)',
                    'to_employee_id' => $procOfficer?->id,
                    'to_role' => 'Procurement Officer',
                    'group_key' => 'AOC_ASS_HEAD_TO_PROCUREMENT:' . ($procOfficer?->id ?? 'GSU'),
                ];
            })(),
            'PO_RELEASED' => (function () use ($folder) {
                $hasUnforwardedPo = $folder->purchaseOrders()
                    ->where('status', 'ISSUED')
                    ->where('delivery_status', 'PENDING_FORWARD')
                    ->exists();
                if (!$hasUnforwardedPo) {
                    return null;
                }

                $canvasserId = SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', $folder->office_id)
                    ?? SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', null);
                $canvasser = $canvasserId ? Employee::find($canvasserId) : null;

                return [
                    'stage' => 'PO_TO_CANVASSER',
                    'to_office' => $canvasser
                        ? ($canvasser->fullname . ' (Official Canvasser — PO Serving)')
                        : 'Official Canvasser (PO Serving)',
                    'to_employee_id' => $canvasserId,
                    'to_role' => 'Canvasser',
                    'group_key' => 'PO_TO_CANVASSER:' . ($canvasserId ?? 'CANVASSER'),
                ];
            })(),
            default => null,
        };

        if (!$meta) {
            return null;
        }

        $meta['recipient_key'] = $this->buildRecipientKey(
            $meta['to_employee_id'] ?? null,
            $meta['to_role'] ?? null,
            $meta['to_office'] ?? null
        );

        return $meta;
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

        $transmittal = DB::transaction(function () use ($folderIds, $stage, $actor, $actorEmployeeId, $actorUserId, $remarks) {
            $folders = ProcurementFolder::with(['office.parent', 'recommendedBy', 'approvedBy', 'quotations', 'creator.employee'])
                ->whereIn('id', $folderIds)
                ->lockForUpdate()
                ->get()
                ->sortBy(fn (ProcurementFolder $f) => array_search($f->id, $folderIds, true))
                ->values();

            if ($folders->count() !== count($folderIds)) {
                throw new \RuntimeException('One or more selected Purchase Requests could not be found.');
            }

            $first = $folders->first();
            $budgetOfficerId = SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER');
            $budgetOfficer = $budgetOfficerId ? Employee::find($budgetOfficerId) : null;
            $procOfficer = in_array($stage, ['RECOMMENDING_TO_GSU', 'APPROVING_TO_GSU', 'AOC_ASS_HEAD_TO_PROCUREMENT'], true)
                ? $this->resolveActiveProcurementOfficer()
                : null;
            $regionalCanvasserId = in_array($stage, ['GSU_TO_REGIONAL_CANVASSER', 'PO_TO_CANVASSER'], true)
                ? (
                    $stage === 'PO_TO_CANVASSER'
                        ? (SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', $first->office_id)
                            ?? SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', null))
                        : SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', null)
                )
                : null;
            $regionalCanvasser = $regionalCanvasserId ? Employee::find($regionalCanvasserId) : null;
            $gsuHeadId = $stage === 'AOC_CANVASSER_TO_GSU_HEAD' ? $this->resolveActiveGsuHeadId() : null;
            $gsuHead = $gsuHeadId ? Employee::find($gsuHeadId) : null;
            $assHeadId = $stage === 'AOC_GSU_HEAD_TO_ASS_HEAD' ? $this->resolveActiveAssHeadId() : null;
            $assHead = $assHeadId ? Employee::find($assHeadId) : null;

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
                    'Comptrollership Unit (CU Admin Officer)',
                    Office::where('acronym', 'CU')->value('id'),
                    null,
                    'CU Admin Officer',
                    'TRANSMITTED_TO_CU',
                ],
                'CU_TO_BUDGET' => [
                    'CU_STAMPED',
                    'ROUTING',
                    true,
                    'Comptrollership Unit (CU Admin Officer)',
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
                'APPROVING_TO_GSU' => [
                    'APPROVED',
                    'APPROVED',
                    true,
                    $actor ? ($actor->fullname . ' (' . ($actor->designation ?: 'Approving Officer') . ')') : 'Approving Officer',
                    null,
                    $procOfficer
                        ? ($procOfficer->fullname . ' (' . ($procOfficer->designation ?: 'Procurement Officer') . ')')
                        : 'Procurement Officer',
                    Office::where('acronym', 'GSU')->value('id'),
                    $procOfficer?->id,
                    'Procurement Officer',
                    'FORWARDED_TO_GSU',
                ],
                'APPROVING_TO_CREATOR' => [
                    'APPROVED',
                    'APPROVED',
                    true,
                    $actor ? ($actor->fullname . ' (' . ($actor->designation ?: 'Approving Officer') . ')') : 'Approving Officer',
                    null,
                    $first->creator?->employee
                        ? ($first->creator->employee->fullname . ' (' . ($first->office_display_label !== '—' ? $first->office_display_label : 'End-User') . ' — Creator)')
                        : 'End-User / Creator',
                    $first->office_id,
                    $first->creator?->employee_id,
                    null,
                    'RETURNED_TO_CREATOR',
                ],
                'GSU_TO_REGIONAL_CANVASSER' => [
                    ['APPROVED', 'AWAITING_RFQS', 'FOR_CANVASSING', 'FOR_AOC'],
                    'FOR_CANVASSING',
                    true,
                    'General Services Unit (GSU)',
                    Office::where('acronym', 'GSU')->value('id'),
                    $regionalCanvasser
                        ? ($regionalCanvasser->fullname . ' (Regional Office Canvasser)')
                        : 'Regional Office Canvasser',
                    null,
                    $regionalCanvasserId,
                    'Regional Canvasser',
                    'FORWARDED_TO_CANVASSER',
                ],
                'AOC_CANVASSER_TO_GSU_HEAD' => [
                    'AOC_FOR_GSU_TRANSMITTAL',
                    'AOC_FOR_GSU_REVIEW',
                    true,
                    'GSU — Regional Office Canvasser',
                    Office::where('acronym', 'GSU')->value('id'),
                    $gsuHead ? ($gsuHead->fullname . ' (GSU Head)') : 'GSU Head',
                    Office::where('acronym', 'GSU')->value('id'),
                    $gsuHeadId,
                    null,
                    'AOC_FORWARDED_TO_GSU_HEAD',
                ],
                'AOC_GSU_HEAD_TO_ASS_HEAD' => [
                    'AOC_GSU_SIGNED',
                    'AOC_FOR_ASS_REVIEW',
                    true,
                    'General Services Unit (GSU Head)',
                    Office::where('acronym', 'GSU')->value('id'),
                    $assHead ? ($assHead->fullname . ' (ASS Head)') : 'ASS Head',
                    Office::where('acronym', 'ASS')->value('id'),
                    $assHeadId,
                    null,
                    'AOC_FORWARDED_TO_ASS_HEAD',
                ],
                'AOC_ASS_HEAD_TO_PROCUREMENT' => [
                    'AOC_APPROVED',
                    'AWARDED',
                    true,
                    'Administrative Services Section (ASS)',
                    Office::where('acronym', 'ASS')->value('id'),
                    $procOfficer
                        ? ($procOfficer->fullname . ' (Procurement Officer)')
                        : 'Procurement Officer',
                    Office::where('acronym', 'GSU')->value('id'),
                    $procOfficer?->id,
                    'Procurement Officer',
                    'AOC_RETURNED_TO_PROCUREMENT',
                ],
                'PO_TO_CANVASSER' => [
                    'PO_RELEASED',
                    'PO_RELEASED',
                    true,
                    'General Services Unit (Procurement Officer)',
                    Office::where('acronym', 'GSU')->value('id'),
                    $regionalCanvasser
                        ? ($regionalCanvasser->fullname . ' (Official Canvasser)')
                        : 'Official Canvasser',
                    Office::where('acronym', 'GSU')->value('id'),
                    $regionalCanvasserId,
                    'Canvasser',
                    'PO_FORWARDED_TO_CANVASSER',
                ],
                default => throw new \InvalidArgumentException("Unsupported transmittal stage: {$stage}"),
            };

            $allowedStatuses = is_array($expectedStatus) ? $expectedStatus : [$expectedStatus];

            foreach ($folders as $folder) {
                $ref = $folder->pr_number ?: $folder->tracking_number;
                if (!in_array($folder->status, $allowedStatuses, true)) {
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
                if ($stage === 'GSU_TO_REGIONAL_CANVASSER' && !$folder->requiresPoJo()) {
                    throw new \RuntimeException("PR {$ref} ({$folder->request_type_label}) does not require RFQs or an Abstract of Canvass and should be returned to the creator for payment processing.");
                }
                if ($stage === 'GSU_TO_REGIONAL_CANVASSER' && $folder->isFromLhio() && $folder->quotations->count() < 3) {
                    $rfqCount = $folder->quotations->count();
                    throw new \RuntimeException("PR {$ref} is from an LHIO and requires at least 3 recorded RFQs before forwarding to the Regional Canvasser (currently {$rfqCount}/3).");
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

                $folderNextStatus = $nextStatus;
                if ($stage === 'GSU_TO_REGIONAL_CANVASSER') {
                    $folderNextStatus = $folder->quotations->count() >= 3 ? 'FOR_AOC' : 'FOR_CANVASSING';
                }

                $updateFields = ['status' => $folderNextStatus];
                if ($stage === 'RECOMMENDING_TO_GSU') {
                    $updateFields['gsu_received_at'] = null;
                    $updateFields['gsu_received_by_id'] = null;
                } elseif ($stage === 'APPROVING_TO_GSU') {
                    $updateFields['returned_to_procurement_at'] = $now;
                } elseif ($stage === 'GSU_TO_REGIONAL_CANVASSER') {
                    $updateFields['rfq_status'] = $folderNextStatus === 'FOR_AOC' ? 'READY_FOR_AOC' : 'FOR_REGIONAL_CANVASS';
                } elseif (in_array($stage, ['AOC_CANVASSER_TO_GSU_HEAD', 'AOC_GSU_HEAD_TO_ASS_HEAD'], true)) {
                    $updateFields['current_signatory_id'] = $toEmployeeId;
                } elseif ($stage === 'AOC_ASS_HEAD_TO_PROCUREMENT') {
                    $updateFields['current_signatory_id'] = null;
                    $updateFields['aoc_returned_to_procurement_at'] = $now;
                } elseif ($stage === 'PO_TO_CANVASSER') {
                    $folder->purchaseOrders()
                        ->where('status', 'ISSUED')
                        ->where('delivery_status', 'PENDING_FORWARD')
                        ->update([
                            'delivery_status' => 'FORWARDED_TO_CANVASSER',
                            'forwarded_to_canvasser_at' => $now,
                        ]);
                }
                $folder->update($updateFields);

                if (in_array($stage, ['CREATOR_TO_RECOMMENDING', 'CU_TO_BUDGET', 'BUDGET_TO_APPROVING', 'AOC_CANVASSER_TO_GSU_HEAD', 'AOC_GSU_HEAD_TO_ASS_HEAD'], true) && $toEmployeeId) {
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

        $this->markForwardNotificationsReadForFolders($folderIds);
        $this->notifyIncomingTransmittal($transmittal);

        return $transmittal;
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

        $transmittal = DB::transaction(function () use (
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

        $this->notifyIncomingTransmittal($transmittal);

        return $transmittal;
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

        $receivedCount = 0;
        $remainingUnreceived = 0;

        $updated = DB::transaction(function () use ($transmittal, $receivedFolderIds, $actorEmployeeId, $actorUserId, $remarks, &$receivedCount, &$remainingUnreceived) {
            $now = now();
            $transmittal->load(['items.folder', 'items.purchaseOrder']);

            $receivedIdStrings = array_map(fn ($id) => (string) $id, $receivedFolderIds);
            $matchingItems = $transmittal->items
                ->filter(fn ($item) => (
                    in_array((string) $item->id, $receivedIdStrings, true)
                    || in_array((string) $item->procurement_folder_id, $receivedIdStrings, true)
                ) && is_null($item->received_at));

            if ($matchingItems->isEmpty()) {
                throw new \RuntimeException('The selected document(s) have already been received or do not belong to this transmittal.');
            }

            $receivedCount = $matchingItems->count();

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

                $effectiveStage = $item->item_stage ?: $transmittal->stage;

                if ($effectiveStage === 'GSU_TO_CU' && $folder->status === 'FOR_CU_RECEIVING') {
                    $folder->update([
                        'status' => 'CU_PROCESSING',
                        'cu_received_at' => $now,
                        'cu_received_by_id' => $actorEmployeeId,
                    ]);
                } elseif ($effectiveStage === 'RECOMMENDING_TO_GSU' && $folder->status === 'SUBMITTED_TO_GSU' && is_null($folder->gsu_received_at)) {
                    $folder->update([
                        'gsu_received_at' => $now,
                        'gsu_received_by_id' => $actorEmployeeId,
                    ]);
                } elseif ($effectiveStage === 'APPROVING_TO_GSU' && is_null($folder->returned_to_procurement_at)) {
                    $folder->update([
                        'returned_to_procurement_at' => $now,
                    ]);
                } elseif ($effectiveStage === 'APPROVING_TO_CREATOR') {
                    $folder->update([
                        'status' => 'FOR_PAYMENT_PROCESSING',
                        'returned_to_procurement_at' => $now,
                    ]);
                } elseif ($effectiveStage === 'GSU_TO_REGIONAL_CANVASSER') {
                    if ($folder->status === 'FOR_CANVASSING' && $folder->quotations()->count() >= 3) {
                        $folder->update(['status' => 'FOR_AOC']);
                    }
                } elseif ($effectiveStage === 'AOC_ASS_HEAD_TO_PROCUREMENT') {
                    if (is_null($folder->aoc_returned_to_procurement_at)) {
                        $folder->update([
                            'aoc_returned_to_procurement_at' => $now,
                        ]);
                    }
                    if ($folder->requiresPoJo()) {
                        app(PoRoutingService::class)->autoGenerateOrdersFromApprovedAoc($folder, $actorEmployeeId);
                    }
                } elseif (in_array($effectiveStage, ['PO_TO_CU', 'PO_CU_TO_BUDGET', 'PO_BUDGET_TO_MSD', 'PO_MSD_TO_RVP', 'PO_RVP_TO_PROCUREMENT', 'PO_TO_CANVASSER', 'PO_TO_LHIO_END_USER'], true)) {
                    $targetPos = $item->purchase_order_id
                        ? \App\Models\PurchaseOrder::where('id', $item->purchase_order_id)->get()
                        : $folder->purchaseOrders()->where('status', 'ISSUED')->get();

                    foreach ($targetPos as $targetPo) {
                        if ($effectiveStage === 'PO_TO_CU' && $targetPo->routing_status === 'PO_FOR_CU_RECEIVING') {
                            $targetPo->update([
                                'routing_status' => 'PO_CU_PROCESSING',
                                'cu_received_at' => $now,
                                'cu_received_by_id' => $actorEmployeeId,
                            ]);
                            ProcurementLog::create([
                                'procurement_folder_id' => $folder->id,
                                'action' => 'PO_RECEIVED_BY_CU',
                                'actor_id' => $actorEmployeeId,
                                'remarks' => "{$targetPo->order_type} {$targetPo->po_number} received by CU Admin Officer under Transmittal {$transmittal->transmittal_number} for Obligation Number stamping.",
                            ]);
                        } elseif (in_array($effectiveStage, ['PO_CU_TO_BUDGET', 'PO_BUDGET_TO_MSD', 'PO_MSD_TO_RVP'], true)) {
                            ApprovalTask::where('document_type', \App\Models\PurchaseOrder::class)
                                ->where('document_id', $targetPo->id)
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
                        } elseif ($effectiveStage === 'PO_RVP_TO_PROCUREMENT') {
                            $targetPo->update([
                                'routing_status' => 'PO_RETURNED_TO_PROCUREMENT',
                                'returned_to_procurement_at' => $now,
                                'delivery_status' => $targetPo->delivery_status === 'PENDING_APPROVAL' ? 'PENDING_FORWARD' : $targetPo->delivery_status,
                            ]);
                            ProcurementLog::create([
                                'procurement_folder_id' => $folder->id,
                                'action' => 'PO_RETURNED_TO_PROCUREMENT',
                                'actor_id' => $actorEmployeeId,
                                'remarks' => "Approved {$targetPo->order_type} {$targetPo->po_number} received back by Procurement Officer under Transmittal {$transmittal->transmittal_number}.",
                            ]);
                        } elseif ($effectiveStage === 'PO_TO_CANVASSER') {
                            $targetPo->update([
                                'delivery_status' => 'RECEIVED_BY_CANVASSER',
                                'canvasser_received_at' => $now,
                                'canvasser_received_by_id' => $actorEmployeeId,
                            ]);
                            ProcurementLog::create([
                                'procurement_folder_id' => $folder->id,
                                'action' => 'PO_RECEIVED_BY_CANVASSER',
                                'actor_id' => $actorEmployeeId,
                                'remarks' => "Approved {$targetPo->order_type} {$targetPo->po_number} received by Canvasser under Transmittal {$transmittal->transmittal_number} for supplier acknowledgement.",
                            ]);
                        } elseif ($effectiveStage === 'PO_TO_LHIO_END_USER') {
                            $targetPo->update([
                                'delivery_status' => 'RECEIVED_BY_LHIO_END_USER',
                                'canvasser_received_at' => $now,
                                'canvasser_received_by_id' => $actorEmployeeId,
                            ]);
                            ProcurementLog::create([
                                'procurement_folder_id' => $folder->id,
                                'action' => 'PO_RECEIVED_BY_LHIO',
                                'actor_id' => $actorEmployeeId,
                                'remarks' => "Approved {$targetPo->order_type} {$targetPo->po_number} received by LHIO End-User under Transmittal {$transmittal->transmittal_number} for supplier serving.",
                            ]);
                        }
                    }
                }

                if (!$item->purchase_order_id) {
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
                }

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
                        ? "Received {$item->resolved_document_type} {$item->document_reference} under Transmittal {$transmittal->transmittal_number} — {$remarks}"
                        : "Received {$item->resolved_document_type} {$item->document_reference} under Transmittal {$transmittal->transmittal_number}.",
                    'logged_at' => $now,
                ]);

                $logAction = match ($effectiveStage) {
                    'GSU_TO_CU' => 'CU_RECEIVED',
                    'RECOMMENDING_TO_GSU' => 'GSU_RECEIVED',
                    'GSU_TO_REGIONAL_CANVASSER' => 'CANVASSER_RECEIVED',
                    'APPROVING_TO_CREATOR' => 'RETURNED_TO_CREATOR',
                    default => 'DOCUMENT_RECEIVED',
                };

                ProcurementLog::create([
                    'procurement_folder_id' => $folder->id,
                    'action' => $logAction,
                    'actor_id' => $actorEmployeeId,
                    'remarks' => "Received {$item->resolved_document_type} {$item->document_reference} by {$transmittal->to_office} under Transmittal {$transmittal->transmittal_number}" . ($remarks ? " — {$remarks}" : '.'),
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

        $this->markIncomingNotificationsReadForTransmittal($updated, $remainingUnreceived === 0 ? null : $actorUserId);
        $this->notifyTransmittalReceived($updated, $actorEmployeeId, $receivedCount, $remainingUnreceived);

        return $updated;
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
     * CU Admin Officer checks and stamps a received PR with Comptrollership details prior to Budget Officer verification and sign-off.
     */
    public function stampPrByCuProcessor(
        ProcurementFolder $folder,
        array $stampData,
        int $actorEmployeeId
    ): ProcurementFolder {
        if (!in_array($folder->status, ['CU_PROCESSING', 'CU_STAMPED'], true)) {
            throw new \RuntimeException('This PR must be received by the CU Admin Officer before stamping.');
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
                'remarks' => "Checked and stamped by Comptrollership Unit (CU Admin Officer) [COB: {$stampData['budget_cob_year']}, Code: {$stampData['budget_code']}, Charge To: {$stampData['budget_ppa_code']}]. Ready for transmittal to Budget Officer.",
            ]);
        });

        GenerateProcurementDocumentsJob::dispatchSync($folder->fresh());

        $freshFolder = $folder->fresh();
        $this->notifyReadyToForward($freshFolder);

        return $freshFolder;
    }

    /**
     * Resolve all active User accounts that are designated receiving officers for a Transmittal.
     *
     * @return Collection<int, User>
     */
    public function resolveIncomingRecipients(Transmittal $transmittal): Collection
    {
        $recipients = collect();

        if ($transmittal->to_employee_id) {
            $recipients = $recipients->merge(
                User::where('employee_id', $transmittal->to_employee_id)
                    ->where('is_active', true)
                    ->get()
            );
        }

        if ($transmittal->to_role) {
            $recipients = $recipients->merge(
                User::role($transmittal->to_role)
                    ->where('is_active', true)
                    ->get()
            );
        }

        if ($transmittal->to_office_id && !$transmittal->to_employee_id && !$transmittal->to_role) {
            $recipients = $recipients->merge(
                User::where('office_id', $transmittal->to_office_id)
                    ->where('is_active', true)
                    ->get()
            );
        }

        return $recipients->unique('id')->values();
    }

    /**
     * Notify all designated receiving officer(s) when a transmittal is forwarded to them.
     */
    public function notifyIncomingTransmittal(Transmittal $transmittal): void
    {
        $recipients = $this->resolveIncomingRecipients($transmittal);

        foreach ($recipients as $user) {
            $user->notify(new IncomingTransmittalNotification($transmittal));
        }
    }

    /**
     * Notify the responsible user(s) when a PR becomes signed/processed and ready to be forwarded via Transmittal.
     */
    public function notifyReadyToForward(ProcurementFolder $folder): void
    {
        $meta = $this->resolveWorkflowForwardMeta($folder);
        if (!$meta) {
            return;
        }

        $recipients = collect();

        switch ($folder->status) {
            case 'CREATOR_SIGNED':
                if ($folder->created_by_id) {
                    $creator = User::where('id', $folder->created_by_id)->where('is_active', true)->first();
                    if ($creator) {
                        $recipients->push($creator);
                    }
                }
                if ($folder->requested_by_id) {
                    $recipients = $recipients->merge(
                        User::where('employee_id', $folder->requested_by_id)->where('is_active', true)->get()
                    );
                }
                break;

            case 'RECOMMENDED_SIGNED':
                if ($folder->recommended_by_id) {
                    $recipients = $recipients->merge(
                        User::where('employee_id', $folder->recommended_by_id)->where('is_active', true)->get()
                    );
                }
                break;

            case 'READY_FOR_TRANSMITTAL':
                $recipients = $recipients->merge(
                    User::role('Procurement Officer')->where('is_active', true)->get()
                );
                break;

            case 'CU_STAMPED':
                $recipients = $recipients->merge(
                    User::role('CU Admin Officer')->where('is_active', true)->get()
                );
                break;

            case 'BUDGET_SIGNED':
                $budgetOfficerId = SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER');
                if ($budgetOfficerId) {
                    $recipients = $recipients->merge(
                        User::where('employee_id', $budgetOfficerId)->where('is_active', true)->get()
                    );
                }
                $recipients = $recipients->merge(
                    User::role('Budget Officer')->where('is_active', true)->get()
                );
                break;

            case 'APPROVED':
                if (is_null($folder->returned_to_procurement_at) && $folder->approved_by_id) {
                    $recipients = $recipients->merge(
                        User::where('employee_id', $folder->approved_by_id)->where('is_active', true)->get()
                    );
                } elseif (!is_null($folder->returned_to_procurement_at)) {
                    $recipients = $recipients->merge(
                        User::role('Procurement Officer')->where('is_active', true)->get()
                    );
                }
                break;

            case 'AOC_FOR_GSU_TRANSMITTAL':
                if ($folder->aoc_signed_by_id) {
                    $recipients = $recipients->merge(
                        User::where('employee_id', $folder->aoc_signed_by_id)->where('is_active', true)->get()
                    );
                }
                break;

            case 'AOC_GSU_SIGNED':
                if ($folder->aoc_gsu_signed_by_id) {
                    $recipients = $recipients->merge(
                        User::where('employee_id', $folder->aoc_gsu_signed_by_id)->where('is_active', true)->get()
                    );
                }
                break;

            case 'AOC_APPROVED':
                if ($folder->aoc_ass_signed_by_id) {
                    $recipients = $recipients->merge(
                        User::where('employee_id', $folder->aoc_ass_signed_by_id)->where('is_active', true)->get()
                    );
                }
                break;
        }

        foreach ($recipients->unique('id') as $user) {
            $user->notify(new DocumentReadyToForwardNotification($folder, $meta['to_office'], $meta['stage']));
        }
    }

    /**
     * Notify the forwarding officer when the receiving officer receives (partially or fully) a transmittal.
     */
    public function notifyTransmittalReceived(
        Transmittal $transmittal,
        int $actorEmployeeId,
        int $receivedCount,
        int $remainingCount
    ): void {
        if (!$transmittal->forwarded_by_id) {
            return;
        }

        $receiverName = Employee::find($actorEmployeeId)?->fullname ?? 'Receiving Officer';
        $senders = User::where('employee_id', $transmittal->forwarded_by_id)
            ->where('is_active', true)
            ->get();

        foreach ($senders as $sender) {
            $sender->notify(new TransmittalReceivedNotification($transmittal, $receiverName, $receivedCount, $remainingCount));
        }
    }

    /**
     * Mark unread "PR Ready to Forward" notifications as read once those folders have been forwarded.
     *
     * @param  array<int, string>  $folderIds
     */
    public function markForwardNotificationsReadForFolders(array $folderIds): void
    {
        if (empty($folderIds)) {
            return;
        }

        DatabaseNotification::whereNull('read_at')
            ->where('type', DocumentReadyToForwardNotification::class)
            ->get()
            ->each(function (DatabaseNotification $notification) use ($folderIds) {
                $folderId = $notification->data['folder_id'] ?? null;
                if ($folderId && in_array($folderId, $folderIds, true)) {
                    $notification->markAsRead();
                }
            });
    }

    /**
     * Mark unread "Incoming Transmittal" notifications as read once received.
     */
    public function markIncomingNotificationsReadForTransmittal(Transmittal $transmittal, ?int $onlyForUserId = null): void
    {
        $query = DatabaseNotification::whereNull('read_at')
            ->where('type', IncomingTransmittalNotification::class);

        if ($onlyForUserId !== null) {
            $query->where('notifiable_type', User::class)
                ->where('notifiable_id', $onlyForUserId);
        }

        $query->get()->each(function (DatabaseNotification $notification) use ($transmittal) {
            if (($notification->data['transmittal_id'] ?? null) === $transmittal->id) {
                $notification->markAsRead();
            }
        });
    }

    /**
     * Count how many workflow-signed PRs are currently waiting for this user to forward via Transmittal.
     */
    public function countWorkflowForwardableForUser(User $user): int
    {
        $empId = $user->employee_id;

        return ProcurementFolder::where(function ($root): void {
            $root->whereIn('status', [
                'CREATOR_SIGNED',
                'RECOMMENDED_SIGNED',
                'READY_FOR_TRANSMITTAL',
                'CU_STAMPED',
                'BUDGET_SIGNED',
                'AOC_FOR_GSU_TRANSMITTAL',
                'AOC_GSU_SIGNED',
                'AOC_APPROVED',
            ])->orWhere(function ($approved): void {
                $approved->where('status', 'APPROVED')
                    ->whereNull('returned_to_procurement_at');
            })->orWhere(function ($poReleased): void {
                $poReleased->where('status', 'PO_RELEASED')
                    ->whereHas('purchaseOrders', function ($po) {
                        $po->where('status', 'ISSUED')
                            ->where('delivery_status', 'PENDING_FORWARD');
                    });
            });
        })
            ->where(function ($q) use ($user, $empId) {
                $q->where(function ($sub) use ($user, $empId) {
                    $sub->where('status', 'CREATOR_SIGNED')
                        ->where(function ($own) use ($user, $empId) {
                            $own->where('created_by_id', $user->id);
                            if ($empId) {
                                $own->orWhere('requested_by_id', $empId);
                            }
                        });
                });

                if ($empId) {
                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'RECOMMENDED_SIGNED')
                            ->where('recommended_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'READY_FOR_TRANSMITTAL')
                            ->where(function ($gsu) use ($empId) {
                                $gsu->where('gsu_accepted_by_id', $empId)
                                    ->orWhere(function ($fallback) use ($empId) {
                                        $fallback->whereNull('gsu_accepted_by_id')
                                            ->where('gsu_received_by_id', $empId);
                                    });
                            });
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'CU_STAMPED')
                            ->where('cu_stamped_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'BUDGET_SIGNED')
                            ->where('budget_signed_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'APPROVED')
                            ->whereNull('returned_to_procurement_at')
                            ->where('approved_by_id', $empId)
                            ->whereDoesntHave('transmittals', function ($t) {
                                $t->whereIn('stage', ['APPROVING_TO_GSU', 'APPROVING_TO_CREATOR']);
                            });
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'AOC_FOR_GSU_TRANSMITTAL')
                            ->where('aoc_signed_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'AOC_GSU_SIGNED')
                            ->where('aoc_gsu_signed_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'AOC_APPROVED')
                            ->where('aoc_ass_signed_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'PO_RELEASED')
                            ->whereHas('purchaseOrders', function ($po) use ($empId) {
                                $po->where('status', 'ISSUED')
                                    ->where('delivery_status', 'PENDING_FORWARD')
                                    ->where('generated_by_id', $empId);
                            });
                    });
                }
            })
            ->count()
            + $this->countWorkflowForwardablePosForUser($user);
    }

    /**
     * Resolve the next PO/JO approval or post-approval routing step for a PurchaseOrder.
     *
     * @return array{stage: string, to_office: string, to_employee_id: int|null, to_role: string|null, group_key: string}|null
     */
    public function resolvePoForwardMeta(\App\Models\PurchaseOrder $po): ?array
    {
        $po->loadMissing(['folder.office', 'folder.creator.employee', 'folder.requestedBy']);

        $meta = match ($po->routing_status) {
            'PO_CREATED' => [
                'stage' => 'PO_TO_CU',
                'to_office' => 'Comptrollership Unit (CU Admin Officer)',
                'to_employee_id' => null,
                'to_role' => 'CU Admin Officer',
                'group_key' => 'PO_TO_CU:CU',
            ],
            'PO_CU_STAMPED' => (function () {
                $budgetId = PoRoutingService::resolveBudgetOfficerEmployeeId();
                $budget = $budgetId ? Employee::find($budgetId) : null;

                return [
                    'stage' => 'PO_CU_TO_BUDGET',
                    'to_office' => $budget ? ($budget->fullname . ' (Budget Officer)') : 'Budget Officer',
                    'to_employee_id' => $budgetId,
                    'to_role' => null,
                    'group_key' => 'PO_CU_TO_BUDGET:' . ($budgetId ?? '0'),
                ];
            })(),
            'PO_BUDGET_SIGNED' => (function () {
                $msdId = PoRoutingService::resolveMsdHeadEmployeeId();
                $msd = $msdId ? Employee::find($msdId) : null;

                return [
                    'stage' => 'PO_BUDGET_TO_MSD',
                    'to_office' => $msd ? ($msd->fullname . ' (MSD Head)') : 'MSD Head',
                    'to_employee_id' => $msdId,
                    'to_role' => null,
                    'group_key' => 'PO_BUDGET_TO_MSD:' . ($msdId ?? '0'),
                ];
            })(),
            'PO_MSD_SIGNED' => (function () {
                $rvpId = PoRoutingService::resolveRvpEmployeeId();
                $rvp = $rvpId ? Employee::find($rvpId) : null;

                return [
                    'stage' => 'PO_MSD_TO_RVP',
                    'to_office' => $rvp ? ($rvp->fullname . ' (Regional Vice President)') : 'Regional Vice President',
                    'to_employee_id' => $rvpId,
                    'to_role' => null,
                    'group_key' => 'PO_MSD_TO_RVP:' . ($rvpId ?? '0'),
                ];
            })(),
            'PO_APPROVED' => (function () {
                $proc = $this->resolveActiveProcurementOfficer();

                return [
                    'stage' => 'PO_RVP_TO_PROCUREMENT',
                    'to_office' => $proc ? ($proc->fullname . ' (Procurement Officer — GSU)') : 'Procurement Officer (GSU)',
                    'to_employee_id' => $proc?->id,
                    'to_role' => 'Procurement Officer',
                    'group_key' => 'PO_RVP_TO_PROCUREMENT:' . ($proc?->id ?? 'GSU'),
                ];
            })(),
            'PO_RETURNED_TO_PROCUREMENT' => (function () use ($po) {
                if ($po->delivery_status !== 'PENDING_FORWARD' || !$po->isIssued()) {
                    return null;
                }

                $folder = $po->folder;
                if ($folder && $folder->isFromLhio()) {
                    $lhioEmpId = $folder->creator?->employee_id ?: $folder->requested_by_id;
                    $lhioEmp = $lhioEmpId ? Employee::find($lhioEmpId) : null;
                    $officeLabel = $folder->office?->acronym ?: ($folder->office?->name ?: 'LHIO Office');

                    return [
                        'stage' => 'PO_TO_LHIO_END_USER',
                        'to_office' => $lhioEmp ? "{$lhioEmp->fullname} ({$officeLabel})" : $officeLabel,
                        'to_employee_id' => $lhioEmpId,
                        'to_role' => null,
                        'group_key' => 'PO_TO_LHIO_END_USER:' . ($lhioEmpId ?: ($folder->office_id ?? 'LHIO')),
                    ];
                }

                $canvasserId = SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', null);
                $canvasser = $canvasserId ? Employee::find($canvasserId) : null;

                return [
                    'stage' => 'PO_TO_CANVASSER',
                    'to_office' => $canvasser ? ($canvasser->fullname . ' (Official Canvasser)') : 'Official Canvasser',
                    'to_employee_id' => $canvasserId,
                    'to_role' => 'Canvasser',
                    'group_key' => 'PO_TO_CANVASSER:' . ($canvasserId ?? 'CANVASSER'),
                ];
            })(),
            default => null,
        };

        if (!$meta) {
            return null;
        }

        $meta['recipient_key'] = $this->buildRecipientKey(
            $meta['to_employee_id'] ?? null,
            $meta['to_role'] ?? null,
            $meta['to_office'] ?? null
        );

        return $meta;
    }

    /**
     * Create a Transmittal batch for Purchase Orders / Job Orders across PO approval and post-approval stages.
     */
    public function createBulkPoTransmittal(
        array $poIds,
        string $stage,
        int $actorEmployeeId,
        ?string $remarks = null
    ): Transmittal {
        $poIds = array_values(array_unique(array_filter($poIds)));
        if (empty($poIds)) {
            throw new \RuntimeException('Please select at least one PO or JO to forward.');
        }

        $actor = Employee::find($actorEmployeeId);
        $actorUserId = auth()->id();

        $transmittal = DB::transaction(function () use ($poIds, $stage, $actor, $actorEmployeeId, $actorUserId, $remarks) {
            $orders = \App\Models\PurchaseOrder::with(['folder.office', 'folder.creator.employee', 'supplier'])
                ->whereIn('id', $poIds)
                ->lockForUpdate()
                ->get();

            if ($orders->count() !== count($poIds)) {
                throw new \RuntimeException('One or more selected PO/JO records could not be found.');
            }

            $first = $orders->first();
            $gsuId = Office::where('acronym', 'GSU')->value('id');
            $cuId = Office::where('acronym', 'CU')->value('id');
            $msdId = Office::where('acronym', 'MSD')->value('id');
            $orvpId = Office::where('acronym', 'ORVP')->value('id');

            $budgetId = PoRoutingService::resolveBudgetOfficerEmployeeId();
            $budget = $budgetId ? Employee::find($budgetId) : null;
            $msdHeadId = PoRoutingService::resolveMsdHeadEmployeeId();
            $msdHead = $msdHeadId ? Employee::find($msdHeadId) : null;
            $rvpId = PoRoutingService::resolveRvpEmployeeId();
            $rvp = $rvpId ? Employee::find($rvpId) : null;
            $proc = $this->resolveActiveProcurementOfficer();
            $canvasserId = SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', null);
            $canvasser = $canvasserId ? Employee::find($canvasserId) : null;

            [$expectedRouting, $nextRouting, $fromOffice, $fromOfficeId, $toOffice, $toOfficeId, $toEmployeeId, $toRole, $logAction] = match ($stage) {
                'PO_TO_CU' => [
                    'PO_CREATED',
                    'PO_FOR_CU_RECEIVING',
                    'General Services Unit (GSU)',
                    $gsuId,
                    'Comptrollership Unit (CU Admin Officer)',
                    $cuId,
                    null,
                    'CU Admin Officer',
                    'PO_FORWARDED_TO_CU',
                ],
                'PO_CU_TO_BUDGET' => [
                    'PO_CU_STAMPED',
                    'PO_BUDGET_REVIEW',
                    'Comptrollership Unit (CU Admin Officer)',
                    $cuId,
                    $budget ? ($budget->fullname . ' (Budget Officer)') : 'Budget Officer',
                    $cuId,
                    $budgetId,
                    null,
                    'PO_FORWARDED_TO_BUDGET',
                ],
                'PO_BUDGET_TO_MSD' => [
                    'PO_BUDGET_SIGNED',
                    'PO_MSD_REVIEW',
                    'Budget Section (Budget Officer)',
                    $cuId,
                    $msdHead ? ($msdHead->fullname . ' (MSD Head)') : 'MSD Head',
                    $msdId,
                    $msdHeadId,
                    null,
                    'PO_FORWARDED_TO_MSD',
                ],
                'PO_MSD_TO_RVP' => [
                    'PO_MSD_SIGNED',
                    'PO_RVP_REVIEW',
                    'Management Services Division (MSD)',
                    $msdId,
                    $rvp ? ($rvp->fullname . ' (Regional Vice President)') : 'Regional Vice President',
                    $orvpId,
                    $rvpId,
                    null,
                    'PO_FORWARDED_TO_RVP',
                ],
                'PO_RVP_TO_PROCUREMENT' => [
                    'PO_APPROVED',
                    'PO_RETURNED_TO_PROCUREMENT',
                    'Office of the Regional Vice President (ORVP)',
                    $orvpId,
                    $proc ? ($proc->fullname . ' (Procurement Officer — GSU)') : 'Procurement Officer (GSU)',
                    $gsuId,
                    $proc?->id,
                    'Procurement Officer',
                    'PO_RETURNED_TO_PROCUREMENT',
                ],
                'PO_TO_CANVASSER' => [
                    'PO_RETURNED_TO_PROCUREMENT',
                    'PO_RETURNED_TO_PROCUREMENT',
                    'General Services Unit (Procurement Officer)',
                    $gsuId,
                    $canvasser ? ($canvasser->fullname . ' (Official Canvasser)') : 'Official Canvasser',
                    $gsuId,
                    $canvasserId,
                    'Canvasser',
                    'PO_FORWARDED_TO_CANVASSER',
                ],
                'PO_TO_LHIO_END_USER' => (function () use ($first, $gsuId) {
                    $lhioEmpId = $first->folder?->creator?->employee_id ?: $first->folder?->requested_by_id;
                    $lhioEmp = $lhioEmpId ? Employee::find($lhioEmpId) : null;
                    $officeName = $first->folder?->office?->acronym ?: ($first->folder?->office?->name ?: 'LHIO Office');

                    return [
                        'PO_RETURNED_TO_PROCUREMENT',
                        'PO_RETURNED_TO_PROCUREMENT',
                        'General Services Unit (Procurement Officer)',
                        $gsuId,
                        $lhioEmp ? "{$lhioEmp->fullname} ({$officeName})" : $officeName,
                        $first->folder?->office_id,
                        $lhioEmpId,
                        null,
                        'PO_FORWARDED_TO_LHIO',
                    ];
                })(),
                default => throw new \InvalidArgumentException("Unsupported PO transmittal stage: {$stage}"),
            };

            foreach ($orders as $po) {
                if (!$po->isIssued()) {
                    throw new \RuntimeException("{$po->po_number} must be an issued PO/JO before forwarding.");
                }
                if ($po->routing_status !== $expectedRouting) {
                    throw new \RuntimeException("{$po->order_type} {$po->po_number} is not ready for this step (current state: {$po->routing_status_label}).");
                }
                if ($stage === 'PO_CU_TO_BUDGET' && empty($po->obligation_number)) {
                    throw new \RuntimeException("{$po->order_type} {$po->po_number} must have an Obligation Number stamped by CU before forwarding to Budget Officer.");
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

            foreach ($orders as $po) {
                $transmittal->items()->create([
                    'procurement_folder_id' => $po->folder_id,
                    'purchase_order_id' => $po->id,
                ]);

                $poUpdates = ['routing_status' => $nextRouting];
                if (in_array($stage, ['PO_CU_TO_BUDGET', 'PO_BUDGET_TO_MSD', 'PO_MSD_TO_RVP'], true) && $toEmployeeId) {
                    $poUpdates['current_signatory_id'] = $toEmployeeId;
                } elseif ($stage === 'PO_TO_CANVASSER') {
                    $poUpdates['delivery_status'] = 'FORWARDED_TO_CANVASSER';
                    $poUpdates['forwarded_to_canvasser_at'] = $now;
                } elseif ($stage === 'PO_TO_LHIO_END_USER') {
                    $poUpdates['delivery_status'] = 'FORWARDED_TO_LHIO_END_USER';
                    $poUpdates['forwarded_to_canvasser_at'] = $now;
                } elseif ($stage === 'PO_RVP_TO_PROCUREMENT') {
                    $poUpdates['current_signatory_id'] = null;
                    $poUpdates['returned_to_procurement_at'] = $now;
                    $poUpdates['delivery_status'] = 'PENDING_FORWARD';
                }
                $po->update($poUpdates);

                if (in_array($stage, ['PO_CU_TO_BUDGET', 'PO_BUDGET_TO_MSD', 'PO_MSD_TO_RVP'], true) && $toEmployeeId) {
                    ApprovalTask::updateOrCreate(
                        [
                            'document_type' => \App\Models\PurchaseOrder::class,
                            'document_id' => $po->id,
                            'target_employee_id' => $toEmployeeId,
                            'status' => 'PENDING',
                        ],
                        [
                            'transmittal_id' => $transmittal->id,
                            'tracking_number' => $po->po_number,
                            'document_label' => $po->order_type === 'JO' ? 'Job Order (JO)' : 'Purchase Order (PO)',
                            'originating_office' => $po->folder?->office?->acronym ?? $po->folder?->requesting_unit ?? 'GSU',
                            'received_at' => null,
                            'received_by_employee_id' => null,
                        ]
                    );
                }

                TransmittalLog::create([
                    'transmittal_id' => $transmittal->id,
                    'procurement_folder_id' => $po->folder_id,
                    'action' => 'FORWARDED',
                    'actor_employee_id' => $actorEmployeeId,
                    'actor_user_id' => $actorUserId,
                    'from_office' => $fromOffice,
                    'to_office' => $toOffice,
                    'to_employee_id' => $toEmployeeId,
                    'remarks' => $remarks ?: "Forwarded {$po->order_type} {$po->po_number} via Transmittal {$transmittal->transmittal_number}.",
                    'logged_at' => $now,
                ]);

                ProcurementLog::create([
                    'procurement_folder_id' => $po->folder_id,
                    'action' => $logAction,
                    'actor_id' => $actorEmployeeId,
                    'remarks' => "Forwarded {$po->order_type} {$po->po_number} to {$toOffice} via Transmittal {$transmittal->transmittal_number}" . ($remarks ? " — {$remarks}" : '.'),
                ]);
            }

            return $transmittal->load(['folders.office', 'folders.prItems', 'forwardedBy', 'toEmployee']);
        });

        $this->notifyIncomingTransmittal($transmittal);

        return $transmittal;
    }

    /**
     * Count workflow-signed/created POs & JOs currently waiting for this user to forward via Transmittal.
     */
    public function countWorkflowForwardablePosForUser(User $user): int
    {
        $empId = $user->employee_id;
        if (!$empId) {
            return 0;
        }

        return \App\Models\PurchaseOrder::where('status', 'ISSUED')
            ->where(function ($q) use ($user, $empId) {
                $q->where(function ($s) use ($empId) {
                    $s->where('routing_status', 'PO_CREATED')
                        ->where('generated_by_id', $empId);
                })->orWhere(function ($s) use ($empId) {
                    $s->where('routing_status', 'PO_CU_STAMPED')
                        ->where('cu_stamped_by_id', $empId);
                })->orWhere(function ($s) use ($empId) {
                    $s->where('routing_status', 'PO_BUDGET_SIGNED')
                        ->where('budget_signed_by_id', $empId);
                })->orWhere(function ($s) use ($empId) {
                    $s->where('routing_status', 'PO_MSD_SIGNED')
                        ->where('msd_signed_by_id', $empId);
                })->orWhere(function ($s) use ($empId) {
                    $s->where('routing_status', 'PO_APPROVED')
                        ->where('rvp_signed_by_id', $empId);
                });

                if ($user->hasRole('Procurement Officer')) {
                    $q->orWhere(function ($s) {
                        $s->where('routing_status', 'PO_RETURNED_TO_PROCUREMENT')
                            ->where('delivery_status', 'PENDING_FORWARD');
                    });
                }
            })
            ->count();
    }

    /**
     * Return live actionable transmittal counts for a user (incoming pending receipt + PRs ready to forward).
     *
     * @return array{incoming: int, forward: int}
     */
    public function getUserActionCounts(User $user): array
    {
        $incoming = Transmittal::incomingForUser($user)
            ->whereNull('received_at')
            ->count();

        $forward = $this->countWorkflowForwardableForUser($user);

        return [
            'incoming' => $incoming,
            'forward' => $forward,
        ];
    }

    /**
     * Collect all documents (PR, AOC, PO, JO) strictly received/owned by the current user
     * and currently pending forwarding to a next recipient, normalized for custom mixed transmittals.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function resolveCustomForwardableItemsForUser(User $user): Collection
    {
        $empId = $user->employee_id;
        $isProc = $user->hasRole('Procurement Officer');

        $folders = ProcurementFolder::with([
            'office',
            'prItems',
            'quotations',
            'recommendedBy',
            'approvedBy',
            'creator.employee',
            'transmittals',
        ])
            ->where(function ($root) use ($isProc) {
                $root->whereIn('status', [
                    'CREATOR_SIGNED',
                    'RECOMMENDED_SIGNED',
                    'READY_FOR_TRANSMITTAL',
                    'CU_STAMPED',
                    'BUDGET_SIGNED',
                    'AOC_FOR_GSU_TRANSMITTAL',
                    'AOC_GSU_SIGNED',
                    'AOC_APPROVED',
                ])->orWhere(function ($approved): void {
                    $approved->where('status', 'APPROVED')
                        ->whereNull('returned_to_procurement_at');
                });

                if ($isProc) {
                    $root->orWhere(function ($toCanvass): void {
                        $toCanvass->whereIn('status', ['APPROVED', 'AWAITING_RFQS'])
                            ->whereNotNull('returned_to_procurement_at');
                    });
                }
            })
            ->where(function ($q) use ($user, $empId, $isProc) {
                $q->where(function ($sub) use ($user, $empId) {
                    $sub->where('status', 'CREATOR_SIGNED')
                        ->where(function ($own) use ($user, $empId) {
                            $own->where('created_by_id', $user->id);
                            if ($empId) {
                                $own->orWhere('requested_by_id', $empId);
                            }
                        });
                });

                if ($empId) {
                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'RECOMMENDED_SIGNED')
                            ->where('recommended_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'READY_FOR_TRANSMITTAL')
                            ->where(function ($gsu) use ($empId) {
                                $gsu->where('gsu_accepted_by_id', $empId)
                                    ->orWhere(function ($fallback) use ($empId) {
                                        $fallback->whereNull('gsu_accepted_by_id')
                                            ->where('gsu_received_by_id', $empId);
                                    });
                            });
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'CU_STAMPED')
                            ->where('cu_stamped_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'BUDGET_SIGNED')
                            ->where('budget_signed_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'APPROVED')
                            ->whereNull('returned_to_procurement_at')
                            ->where('approved_by_id', $empId)
                            ->whereDoesntHave('transmittals', function ($t) {
                                $t->whereIn('stage', ['APPROVING_TO_GSU', 'APPROVING_TO_CREATOR']);
                            });
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'AOC_FOR_GSU_TRANSMITTAL')
                            ->where('aoc_signed_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'AOC_GSU_SIGNED')
                            ->where('aoc_gsu_signed_by_id', $empId);
                    });

                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'AOC_APPROVED')
                            ->where('aoc_ass_signed_by_id', $empId);
                    });

                    if ($isProc) {
                        $q->orWhere(function ($sub) use ($empId) {
                            $sub->whereIn('status', ['APPROVED', 'AWAITING_RFQS'])
                                ->whereNotNull('returned_to_procurement_at')
                                ->where(function ($rcv) use ($empId) {
                                    $rcv->whereHas('transmittals', function ($t) use ($empId) {
                                        $t->where('transmittals.stage', 'APPROVING_TO_GSU')
                                            ->where('transmittals.received_by_id', $empId);
                                    })->orWhere('gsu_accepted_by_id', $empId);
                                });
                        });
                    }
                }
            })
            ->latest('updated_at')
            ->get();

        $items = collect();

        foreach ($folders as $folder) {
            if ($folder->status === 'AWAITING_RFQS' || ($folder->status === 'APPROVED' && !is_null($folder->returned_to_procurement_at))) {
                if (!$folder->requiresPoJo()) {
                    continue;
                }
                if ($folder->isFromLhio() && $folder->quotations->count() < 3) {
                    continue;
                }
            }

            $meta = $this->resolveWorkflowForwardMeta($folder);
            if (!$meta) {
                continue;
            }

            $isAocDoc = str_starts_with($meta['stage'], 'AOC_');
            $docType = $isAocDoc ? 'AOC' : 'PR';

            $items->push([
                'key' => 'PR:' . $folder->id,
                'kind' => 'PR',
                'doc_type' => $docType,
                'id' => (string) $folder->id,
                'folder_id' => (string) $folder->id,
                'purchase_order_id' => null,
                'reference' => $isAocDoc && $folder->aoc_number ? (string) $folder->aoc_number : (string) ($folder->pr_number ?: $folder->tracking_number),
                'secondary_ref' => $isAocDoc
                    ? ('PR: ' . ($folder->pr_number ?: $folder->tracking_number))
                    : (string) ($folder->pr_number ? $folder->tracking_number : 'Unnumbered PR'),
                'office' => $folder->office_display_label,
                'purpose' => (string) ($folder->overall_purpose ?: '—'),
                'amount' => (float) $folder->prItems->sum('estimated_total_cost'),
                'stage' => $meta['stage'],
                'to_office' => $meta['to_office'],
                'to_employee_id' => $meta['to_employee_id'],
                'to_role' => $meta['to_role'],
                'recipient_key' => $meta['recipient_key'],
            ]);
        }

        if ($empId) {
            $orders = \App\Models\PurchaseOrder::with(['folder.office', 'folder.creator.employee', 'folder.requestedBy', 'supplier'])
                ->where('status', 'ISSUED')
                ->where(function ($q) use ($empId, $isProc) {
                    $q->where(function ($s) use ($empId) {
                        $s->where('routing_status', 'PO_CREATED')
                            ->where('generated_by_id', $empId);
                    })->orWhere(function ($s) use ($empId) {
                        $s->where('routing_status', 'PO_CU_STAMPED')
                            ->where('cu_stamped_by_id', $empId);
                    })->orWhere(function ($s) use ($empId) {
                        $s->where('routing_status', 'PO_BUDGET_SIGNED')
                            ->where('budget_signed_by_id', $empId);
                    })->orWhere(function ($s) use ($empId) {
                        $s->where('routing_status', 'PO_MSD_SIGNED')
                            ->where('msd_signed_by_id', $empId);
                    })->orWhere(function ($s) use ($empId) {
                        $s->where('routing_status', 'PO_APPROVED')
                            ->where('rvp_signed_by_id', $empId);
                    });

                    if ($isProc) {
                        $q->orWhere(function ($s) use ($empId) {
                            $s->where('routing_status', 'PO_RETURNED_TO_PROCUREMENT')
                                ->where('delivery_status', 'PENDING_FORWARD')
                                ->where(function ($rcv) use ($empId) {
                                    $rcv->whereHas('transmittalItems', function ($ti) use ($empId) {
                                        $ti->where('received_by_id', $empId);
                                    })->orWhere('generated_by_id', $empId);
                                });
                        });
                    }
                })
                ->latest('updated_at')
                ->get();

            foreach ($orders as $po) {
                $meta = $this->resolvePoForwardMeta($po);
                if (!$meta) {
                    continue;
                }

                $docType = strtoupper((string) ($po->order_type ?: 'PO')) === 'JO' ? 'JO' : 'PO';

                $items->push([
                    'key' => 'PO:' . $po->id,
                    'kind' => 'PO',
                    'doc_type' => $docType,
                    'id' => (string) $po->id,
                    'folder_id' => (string) $po->folder_id,
                    'purchase_order_id' => (string) $po->id,
                    'reference' => (string) $po->po_number,
                    'secondary_ref' => 'PR: ' . ($po->folder?->pr_number ?: $po->folder?->tracking_number ?: '—'),
                    'office' => $po->folder?->office_display_label ?? '—',
                    'purpose' => ($po->supplier?->name ? "{$po->supplier->name} · " : '') . ($po->purpose ?: $po->folder?->overall_purpose ?: '—'),
                    'amount' => (float) $po->total_amount,
                    'stage' => $meta['stage'],
                    'to_office' => $meta['to_office'],
                    'to_employee_id' => $meta['to_employee_id'],
                    'to_role' => $meta['to_role'],
                    'recipient_key' => $meta['recipient_key'],
                ]);
            }
        }

        return $items->values();
    }

    /**
     * Create one mixed-document Transmittal bundling multiple eligible documents (PR, AOC, PO, JO)
     * held by the actor user and addressed to the exact same next recipient.
     *
     * @param  array<int, string>  $selectedKeys
     */
    public function createCustomMixedTransmittal(array $selectedKeys, User $actorUser, ?string $remarks = null): Transmittal
    {
        $selectedKeys = array_values(array_unique(array_filter($selectedKeys)));
        if (empty($selectedKeys)) {
            throw new \RuntimeException('Please select at least one eligible document to include in this transmittal.');
        }

        if (!$actorUser->employee_id) {
            throw new \RuntimeException('Your account must be linked to an HRIS Employee profile to create a transmittal.');
        }

        $eligible = $this->resolveCustomForwardableItemsForUser($actorUser)->keyBy('key');

        $selectedItems = collect();
        foreach ($selectedKeys as $key) {
            if (!$eligible->has($key)) {
                throw new \RuntimeException('One or more selected documents are not currently held by you or are no longer eligible for forwarding.');
            }
            $selectedItems->push($eligible->get($key));
        }

        if ($selectedItems->pluck('recipient_key')->unique()->count() > 1) {
            throw new \RuntimeException('All selected documents in a transmittal must share the same next receiving officer or office.');
        }

        $distinctStages = $selectedItems->pluck('stage')->unique()->values();
        if ($distinctStages->count() === 1) {
            $singleStage = $distinctStages->first();
            $onlyPo = $selectedItems->every(fn ($i) => $i['kind'] === 'PO');
            $onlyPr = $selectedItems->every(fn ($i) => $i['kind'] === 'PR');

            if ($onlyPr) {
                return $this->createBulkTransmittal(
                    $selectedItems->pluck('folder_id')->all(),
                    $singleStage,
                    $actorUser->employee_id,
                    $remarks
                );
            }

            if ($onlyPo) {
                return $this->createBulkPoTransmittal(
                    $selectedItems->pluck('purchase_order_id')->all(),
                    $singleStage,
                    $actorUser->employee_id,
                    $remarks
                );
            }
        }

        $actor = $actorUser->employee;
        $actorEmployeeId = $actorUser->employee_id;
        $actorUserId = $actorUser->id;
        $first = $selectedItems->first();

        $transmittal = DB::transaction(function () use ($selectedItems, $first, $actor, $actorUser, $actorEmployeeId, $actorUserId, $remarks) {
            $fromOffice = $actor?->office?->name
                ?: ($actor?->office_division ?: ($actorUser->office?->name ?: 'Originating Office'));
            if ($actor?->fullname) {
                $fromOffice = "{$actor->fullname} — {$fromOffice}";
            }
            $fromOfficeId = $actor?->office_id ?: $actorUser->office_id;

            $toEmployeeId = $first['to_employee_id'] ? (int) $first['to_employee_id'] : null;
            $toRole = $first['to_role'] ?: null;
            $toOffice = (string) $first['to_office'];
            $toEmp = $toEmployeeId ? Employee::find($toEmployeeId) : null;
            $toOfficeId = $toEmp?->office_id ?: match ($toRole) {
                'CU Admin Officer' => Office::where('acronym', 'CU')->value('id'),
                'Procurement Officer' => Office::where('acronym', 'GSU')->value('id'),
                default => null,
            };

            $now = now();
            $transmittal = Transmittal::create([
                'transmittal_number' => Transmittal::generateNextNumber(),
                'stage' => 'CUSTOM_MIXED',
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

            foreach ($selectedItems as $itemMeta) {
                if ($itemMeta['kind'] === 'PO') {
                    $po = \App\Models\PurchaseOrder::with('folder.office')->lockForUpdate()->findOrFail($itemMeta['purchase_order_id']);
                    $transmittal->items()->create([
                        'procurement_folder_id' => $po->folder_id,
                        'purchase_order_id' => $po->id,
                        'document_type' => $itemMeta['doc_type'],
                        'item_stage' => $itemMeta['stage'],
                    ]);
                    $this->applyMixedPoTransition($po, $itemMeta['stage'], $transmittal, $toEmployeeId, $toOffice, $actorEmployeeId, $actorUserId, $remarks, $now);
                } else {
                    $folder = ProcurementFolder::with(['office', 'quotations'])->lockForUpdate()->findOrFail($itemMeta['folder_id']);
                    $transmittal->items()->create([
                        'procurement_folder_id' => $folder->id,
                        'purchase_order_id' => null,
                        'document_type' => $itemMeta['doc_type'],
                        'item_stage' => $itemMeta['stage'],
                    ]);
                    $this->applyMixedFolderTransition($folder, $itemMeta['stage'], $transmittal, $toEmployeeId, $toOffice, $actorEmployeeId, $actorUserId, $remarks, $now);
                }
            }

            return $transmittal->load([
                'items.folder.office',
                'items.folder.prItems',
                'items.purchaseOrder.supplier',
                'folders.office',
                'folders.prItems',
                'forwardedBy',
                'toEmployee',
            ]);
        });

        $folderIdsToClear = $selectedItems->where('kind', 'PR')->pluck('folder_id')->unique()->values()->all();
        if (!empty($folderIdsToClear)) {
            $this->markForwardNotificationsReadForFolders($folderIdsToClear);
        }
        $this->notifyIncomingTransmittal($transmittal);

        return $transmittal;
    }

    protected function applyMixedFolderTransition(
        ProcurementFolder $folder,
        string $stage,
        Transmittal $transmittal,
        ?int $toEmployeeId,
        string $toOffice,
        int $actorEmployeeId,
        ?int $actorUserId,
        ?string $remarks,
        \Carbon\CarbonInterface $now
    ): void {
        [$nextStatus, $logAction] = match ($stage) {
            'CREATOR_TO_RECOMMENDING' => ['ROUTING', 'FORWARDED_TO_RECOMMENDING'],
            'RECOMMENDING_TO_GSU' => ['SUBMITTED_TO_GSU', 'FORWARDED_TO_GSU'],
            'GSU_TO_CU' => ['FOR_CU_RECEIVING', 'TRANSMITTED_TO_CU'],
            'CU_TO_BUDGET' => ['ROUTING', 'TRANSMITTED_TO_BUDGET'],
            'BUDGET_TO_APPROVING' => ['ROUTING', 'FORWARDED_TO_APPROVING'],
            'APPROVING_TO_GSU' => ['APPROVED', 'FORWARDED_TO_GSU'],
            'APPROVING_TO_CREATOR' => ['APPROVED', 'RETURNED_TO_CREATOR'],
            'GSU_TO_REGIONAL_CANVASSER' => [
                $folder->quotations->count() >= 3 ? 'FOR_AOC' : 'FOR_CANVASSING',
                'FORWARDED_TO_CANVASSER',
            ],
            'AOC_CANVASSER_TO_GSU_HEAD' => ['AOC_FOR_GSU_REVIEW', 'AOC_FORWARDED_TO_GSU_HEAD'],
            'AOC_GSU_HEAD_TO_ASS_HEAD' => ['AOC_FOR_ASS_REVIEW', 'AOC_FORWARDED_TO_ASS_HEAD'],
            'AOC_ASS_HEAD_TO_PROCUREMENT' => ['AWARDED', 'AOC_RETURNED_TO_PROCUREMENT'],
            default => throw new \InvalidArgumentException("Unsupported PR/AOC stage in custom transmittal: {$stage}"),
        };

        $updateFields = ['status' => $nextStatus];
        if ($stage === 'RECOMMENDING_TO_GSU') {
            $updateFields['gsu_received_at'] = null;
            $updateFields['gsu_received_by_id'] = null;
        } elseif ($stage === 'APPROVING_TO_GSU') {
            $updateFields['returned_to_procurement_at'] = $now;
        } elseif ($stage === 'GSU_TO_REGIONAL_CANVASSER') {
            $updateFields['rfq_status'] = $nextStatus === 'FOR_AOC' ? 'READY_FOR_AOC' : 'FOR_REGIONAL_CANVASS';
        } elseif (in_array($stage, ['AOC_CANVASSER_TO_GSU_HEAD', 'AOC_GSU_HEAD_TO_ASS_HEAD'], true)) {
            $updateFields['current_signatory_id'] = $toEmployeeId;
        } elseif ($stage === 'AOC_ASS_HEAD_TO_PROCUREMENT') {
            $updateFields['current_signatory_id'] = null;
            $updateFields['aoc_returned_to_procurement_at'] = $now;
        }

        $folder->update($updateFields);

        if (in_array($stage, ['CREATOR_TO_RECOMMENDING', 'CU_TO_BUDGET', 'BUDGET_TO_APPROVING', 'AOC_CANVASSER_TO_GSU_HEAD', 'AOC_GSU_HEAD_TO_ASS_HEAD'], true) && $toEmployeeId) {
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

        $docKind = str_starts_with($stage, 'AOC_') ? 'AOC' : 'PR';
        $docRef = $docKind === 'AOC' && $folder->aoc_number ? $folder->aoc_number : ($folder->pr_number ?: $folder->tracking_number);

        TransmittalLog::create([
            'transmittal_id' => $transmittal->id,
            'procurement_folder_id' => $folder->id,
            'action' => 'FORWARDED',
            'actor_employee_id' => $actorEmployeeId,
            'actor_user_id' => $actorUserId,
            'from_office' => $transmittal->from_office,
            'to_office' => $toOffice,
            'to_employee_id' => $toEmployeeId,
            'remarks' => $remarks ?: "Forwarded {$docKind} {$docRef} via Transmittal {$transmittal->transmittal_number}.",
            'logged_at' => $now,
        ]);

        ProcurementLog::create([
            'procurement_folder_id' => $folder->id,
            'action' => $logAction,
            'actor_id' => $actorEmployeeId,
            'remarks' => "Forwarded {$docKind} {$docRef} to {$toOffice} via Transmittal {$transmittal->transmittal_number}" . ($remarks ? " — {$remarks}" : '.'),
        ]);
    }

    protected function applyMixedPoTransition(
        \App\Models\PurchaseOrder $po,
        string $stage,
        Transmittal $transmittal,
        ?int $toEmployeeId,
        string $toOffice,
        int $actorEmployeeId,
        ?int $actorUserId,
        ?string $remarks,
        \Carbon\CarbonInterface $now
    ): void {
        if ($stage === 'PO_CU_TO_BUDGET' && empty($po->obligation_number)) {
            throw new \RuntimeException("{$po->order_type} {$po->po_number} must have an Obligation Number stamped by CU before forwarding to Budget Officer.");
        }

        [$nextRouting, $logAction] = match ($stage) {
            'PO_TO_CU' => ['PO_FOR_CU_RECEIVING', 'PO_FORWARDED_TO_CU'],
            'PO_CU_TO_BUDGET' => ['PO_BUDGET_REVIEW', 'PO_FORWARDED_TO_BUDGET'],
            'PO_BUDGET_TO_MSD' => ['PO_MSD_REVIEW', 'PO_FORWARDED_TO_MSD'],
            'PO_MSD_TO_RVP' => ['PO_RVP_REVIEW', 'PO_FORWARDED_TO_RVP'],
            'PO_RVP_TO_PROCUREMENT' => ['PO_RETURNED_TO_PROCUREMENT', 'PO_RETURNED_TO_PROCUREMENT'],
            'PO_TO_CANVASSER' => ['PO_RETURNED_TO_PROCUREMENT', 'PO_FORWARDED_TO_CANVASSER'],
            'PO_TO_LHIO_END_USER' => ['PO_RETURNED_TO_PROCUREMENT', 'PO_FORWARDED_TO_LHIO'],
            default => throw new \InvalidArgumentException("Unsupported PO/JO stage in custom transmittal: {$stage}"),
        };

        $poUpdates = ['routing_status' => $nextRouting];
        if (in_array($stage, ['PO_CU_TO_BUDGET', 'PO_BUDGET_TO_MSD', 'PO_MSD_TO_RVP'], true) && $toEmployeeId) {
            $poUpdates['current_signatory_id'] = $toEmployeeId;
        } elseif ($stage === 'PO_TO_CANVASSER') {
            $poUpdates['delivery_status'] = 'FORWARDED_TO_CANVASSER';
            $poUpdates['forwarded_to_canvasser_at'] = $now;
        } elseif ($stage === 'PO_TO_LHIO_END_USER') {
            $poUpdates['delivery_status'] = 'FORWARDED_TO_LHIO_END_USER';
            $poUpdates['forwarded_to_canvasser_at'] = $now;
        } elseif ($stage === 'PO_RVP_TO_PROCUREMENT') {
            $poUpdates['current_signatory_id'] = null;
            $poUpdates['returned_to_procurement_at'] = $now;
            $poUpdates['delivery_status'] = 'PENDING_FORWARD';
        }
        $po->update($poUpdates);

        if (in_array($stage, ['PO_CU_TO_BUDGET', 'PO_BUDGET_TO_MSD', 'PO_MSD_TO_RVP'], true) && $toEmployeeId) {
            ApprovalTask::updateOrCreate(
                [
                    'document_type' => \App\Models\PurchaseOrder::class,
                    'document_id' => $po->id,
                    'target_employee_id' => $toEmployeeId,
                    'status' => 'PENDING',
                ],
                [
                    'transmittal_id' => $transmittal->id,
                    'tracking_number' => $po->po_number,
                    'document_label' => $po->order_type === 'JO' ? 'Job Order (JO)' : 'Purchase Order (PO)',
                    'originating_office' => $po->folder?->office?->acronym ?? $po->folder?->requesting_unit ?? 'GSU',
                    'received_at' => null,
                    'received_by_employee_id' => null,
                ]
            );
        }

        TransmittalLog::create([
            'transmittal_id' => $transmittal->id,
            'procurement_folder_id' => $po->folder_id,
            'action' => 'FORWARDED',
            'actor_employee_id' => $actorEmployeeId,
            'actor_user_id' => $actorUserId,
            'from_office' => $transmittal->from_office,
            'to_office' => $toOffice,
            'to_employee_id' => $toEmployeeId,
            'remarks' => $remarks ?: "Forwarded {$po->order_type} {$po->po_number} via Transmittal {$transmittal->transmittal_number}.",
            'logged_at' => $now,
        ]);

        ProcurementLog::create([
            'procurement_folder_id' => $po->folder_id,
            'action' => $logAction,
            'actor_id' => $actorEmployeeId,
            'remarks' => "Forwarded {$po->order_type} {$po->po_number} to {$toOffice} via Transmittal {$transmittal->transmittal_number}" . ($remarks ? " — {$remarks}" : '.'),
        ]);
    }
}
