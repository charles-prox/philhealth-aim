<?php

namespace App\Livewire\Procurement;

use App\Models\AppHeader;
use App\Models\BudgetYear;
use App\Models\Employee;
use App\Models\Office;
use App\Models\ProcurementFolder;
use App\Models\Transmittal;
use App\Models\TransmittalLog;
use App\Services\TransmittalService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class TransmittalsPortal extends Component
{
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'incoming';

    // Forward composer state
    public string $forwardMode = 'workflow'; // 'workflow' | 'general'

    public string $docSearch = '';

    public string $officeFilter = 'all';

    public array $selectedWorkflowFolders = [];

    public array $selectedWorkflowPos = [];

    public array $selectedDocuments = [];

    public string $recipientMode = 'employee'; // 'employee' | 'office'

    public string $toEmployeeId = '';

    public string $toOfficeId = '';

    public string $forwardRemarks = '';

    // Interactive Receive Checklist Modal state
    public bool $showReceiveModal = false;

    public ?string $receivingTransmittalId = null;

    public array $checkedReceiveFolders = [];

    public string $receiveRemarks = '';

    // Newly created transmittal banner state (for Print 2 Copies reminder)
    public ?string $lastCreatedTransmittalId = null;

    public ?string $lastCreatedTransmittalNumber = null;

    public ?string $lastCreatedTransmittalTo = null;

    // Movement Log filter state
    public string $logSearch = '';

    public string $logActionFilter = 'all';

    // New Mixed-Document Custom Transmittal Modal state
    public bool $showCustomTransmittalModal = false;

    public array $selectedCustomKeys = [];

    public string $customRecipientFilter = 'all';

    public string $customTypeFilter = 'all';

    public string $customSearch = '';

    public string $customRemarks = '';

    public function openCustomTransmittalModal(): void
    {
        $this->resetErrorBag();
        $this->selectedCustomKeys = [];
        $this->customRecipientFilter = 'all';
        $this->customTypeFilter = 'all';
        $this->customSearch = '';
        $this->customRemarks = '';
        $this->showCustomTransmittalModal = true;
    }

    public function closeCustomTransmittalModal(): void
    {
        $this->showCustomTransmittalModal = false;
        $this->selectedCustomKeys = [];
        $this->customRemarks = '';
        $this->resetErrorBag();
    }

    public function selectAllForCustomRecipient(TransmittalService $service): void
    {
        $items = $service->resolveCustomForwardableItemsForUser(auth()->user());
        $filtered = $this->filterCustomModalItems($items);

        if ($filtered->isEmpty()) {
            return;
        }

        $targetRecipientKey = null;
        if (!empty($this->selectedCustomKeys)) {
            $firstPicked = $items->firstWhere('key', $this->selectedCustomKeys[0]);
            $targetRecipientKey = $firstPicked['recipient_key'] ?? null;
        } elseif ($this->customRecipientFilter !== 'all') {
            $targetRecipientKey = $this->customRecipientFilter;
        } else {
            $targetRecipientKey = $filtered->first()['recipient_key'] ?? null;
        }

        if (!$targetRecipientKey) {
            return;
        }

        $matchingKeys = $filtered
            ->where('recipient_key', $targetRecipientKey)
            ->pluck('key')
            ->values()
            ->all();

        $allSelected = !empty($matchingKeys) && empty(array_diff($matchingKeys, $this->selectedCustomKeys));
        $this->selectedCustomKeys = $allSelected ? [] : $matchingKeys;
    }

    public function createCustomTransmittal(TransmittalService $service): void
    {
        $this->validate([
            'selectedCustomKeys' => 'required|array|min:1',
            'customRemarks' => 'nullable|string|max:500',
        ], [
            'selectedCustomKeys.required' => 'Please select at least one eligible document to forward.',
            'selectedCustomKeys.min' => 'Please select at least one eligible document to forward.',
        ]);

        try {
            $transmittal = $service->createCustomMixedTransmittal(
                $this->selectedCustomKeys,
                auth()->user(),
                $this->customRemarks
            );

            $count = $transmittal->items()->count();
            $this->closeCustomTransmittalModal();
            $this->lastCreatedTransmittalId = $transmittal->id;
            $this->lastCreatedTransmittalNumber = $transmittal->transmittal_number;
            $this->lastCreatedTransmittalTo = $transmittal->to_office;
            $this->activeTab = 'outgoing';

            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('toast', type: 'success', message: "Transmittal {$transmittal->transmittal_number} created for {$count} document(s). Print 2 copies for signature.");
            $this->dispatch('open-pdf', url: route('procurement.transmittal.pdf', $transmittal->id));
        } catch (\Throwable $e) {
            $this->addError('selectedCustomKeys', $e->getMessage());
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    protected function filterCustomModalItems(\Illuminate\Support\Collection $items): \Illuminate\Support\Collection
    {
        return $items
            ->when($this->customRecipientFilter !== 'all', fn ($c) => $c->where('recipient_key', $this->customRecipientFilter))
            ->when($this->customTypeFilter !== 'all', fn ($c) => $c->where('doc_type', $this->customTypeFilter))
            ->when(trim($this->customSearch) !== '', function ($c) {
                $needle = mb_strtolower(trim($this->customSearch));

                return $c->filter(fn ($i) => str_contains(mb_strtolower((string) $i['reference']), $needle)
                    || str_contains(mb_strtolower((string) $i['secondary_ref']), $needle)
                    || str_contains(mb_strtolower((string) $i['purpose']), $needle)
                    || str_contains(mb_strtolower((string) $i['office']), $needle)
                    || str_contains(mb_strtolower((string) $i['to_office']), $needle));
            })
            ->values();
    }

    public function updatedLogSearch(): void
    {
        $this->resetPage('logsPage');
    }

    public function updatedLogActionFilter(): void
    {
        $this->resetPage('logsPage');
    }

    public function dismissLastCreatedTransmittal(): void
    {
        $this->lastCreatedTransmittalId = null;
        $this->lastCreatedTransmittalNumber = null;
        $this->lastCreatedTransmittalTo = null;
    }

    public function updatedActiveTab(): void
    {
        $this->dismissLastCreatedTransmittal();
        $this->resetPage('logsPage');
    }

    public function openReceiveModal(string $transmittalId): void
    {
        $this->resetErrorBag();
        $this->receivingTransmittalId = $transmittalId;
        $this->checkedReceiveFolders = [];
        $this->receiveRemarks = '';
        $this->showReceiveModal = true;
    }

    public function closeReceiveModal(): void
    {
        $this->showReceiveModal = false;
        $this->receivingTransmittalId = null;
        $this->checkedReceiveFolders = [];
        $this->receiveRemarks = '';
    }

    public function toggleSelectAllReceiveItems(): void
    {
        if (!$this->receivingTransmittalId) {
            return;
        }

        $pendingIds = Transmittal::find($this->receivingTransmittalId)
            ?->items()
            ->whereNull('received_at')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all() ?? [];

        if (!empty($pendingIds) && count($this->checkedReceiveFolders) === count($pendingIds)) {
            $this->checkedReceiveFolders = [];
        } else {
            $this->checkedReceiveFolders = $pendingIds;
        }
    }

    public function confirmReceiveSelected(TransmittalService $service): void
    {
        $this->validate([
            'checkedReceiveFolders' => 'required|array|min:1',
            'receiveRemarks' => 'nullable|string|max:500',
        ], [
            'checkedReceiveFolders.required' => 'Please check at least one document that you physically received.',
            'checkedReceiveFolders.min' => 'Please check at least one document that you physically received.',
        ]);

        $user = auth()->user();
        $employeeId = $user->employee_id;

        if (!$employeeId) {
            $this->dispatch('toast', type: 'error', message: 'Your account must be linked to an HRIS Employee profile to receive transmittals.');

            return;
        }

        $transmittal = Transmittal::with('items.folder')->findOrFail($this->receivingTransmittalId);

        $isAllowed = ($transmittal->to_employee_id && (int) $transmittal->to_employee_id === (int) $employeeId)
            || (is_null($transmittal->to_employee_id) && $transmittal->to_role && $user->hasRole($transmittal->to_role))
            || (is_null($transmittal->to_employee_id) && is_null($transmittal->to_role) && $transmittal->to_office_id && (int) $transmittal->to_office_id === (int) $user->office_id);

        if (!$isAllowed) {
            $this->dispatch('toast', type: 'error', message: 'You are not the designated recipient of this transmittal.');

            return;
        }

        try {
            $receivedCount = count($this->checkedReceiveFolders);
            $updated = $service->receiveTransmittalItems(
                $transmittal,
                $this->checkedReceiveFolders,
                $employeeId,
                $user->id,
                $this->receiveRemarks
            );

            $remaining = $updated->items()->whereNull('received_at')->count();
            $this->closeReceiveModal();
            $this->dismissLastCreatedTransmittal();

            $msg = $remaining > 0
                ? "Received {$receivedCount} document(s) under {$updated->transmittal_number}. {$remaining} document(s) remain pending delivery."
                : "All documents under {$updated->transmittal_number} received and logged.";

            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('toast', type: 'success', message: $msg);
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function receiveTransmittal(string $transmittalId, TransmittalService $service): void
    {
        $user = auth()->user();
        $employeeId = $user->employee_id;

        if (!$employeeId) {
            $this->dispatch('toast', type: 'error', message: 'Your account must be linked to an HRIS Employee profile to receive transmittals.');

            return;
        }

        $transmittal = Transmittal::with('folders')->findOrFail($transmittalId);

        $isAllowed = ($transmittal->to_employee_id && (int) $transmittal->to_employee_id === (int) $employeeId)
            || (is_null($transmittal->to_employee_id) && $transmittal->to_role && $user->hasRole($transmittal->to_role))
            || (is_null($transmittal->to_employee_id) && is_null($transmittal->to_role) && $transmittal->to_office_id && (int) $transmittal->to_office_id === (int) $user->office_id);

        if (!$isAllowed) {
            $this->dispatch('toast', type: 'error', message: 'You are not the designated recipient of this transmittal.');

            return;
        }

        try {
            $service->receiveTransmittal($transmittal, $employeeId, $user->id);
            $this->dismissLastCreatedTransmittal();
            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('toast', type: 'success', message: "Transmittal {$transmittal->transmittal_number} received and logged. Remember to keep 1 signed copy and return 1 signed copy to the forwarding officer.");
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function toggleSelectAllWorkflow(): void
    {
        $ids = $this->workflowForwardableQuery()->pluck('id')->all();

        if (!empty($ids) && count($this->selectedWorkflowFolders) === count($ids)) {
            $this->selectedWorkflowFolders = [];
        } else {
            $this->selectedWorkflowFolders = $ids;
        }
    }

    public function forwardWorkflowSelected(TransmittalService $service): void
    {
        $this->validate([
            'selectedWorkflowFolders' => 'required|array|min:1',
            'forwardRemarks' => 'nullable|string|max:500',
        ], [
            'selectedWorkflowFolders.required' => 'Please select at least one signed Purchase Request to forward.',
            'selectedWorkflowFolders.min' => 'Please select at least one signed Purchase Request to forward.',
        ]);

        $actor = auth()->user()->employee;
        if (!$actor) {
            $this->dispatch('toast', type: 'error', message: 'Your account must be linked to an HRIS Employee profile to create a transmittal.');

            return;
        }

        $folders = ProcurementFolder::with(['recommendedBy', 'approvedBy'])
            ->whereIn('id', $this->selectedWorkflowFolders)
            ->get();

        $metas = $folders->map(fn ($f) => $service->resolveWorkflowForwardMeta($f))->filter();
        if ($metas->count() !== $folders->count()) {
            $this->dispatch('toast', type: 'error', message: 'One or more selected documents are no longer ready for forwarding.');

            return;
        }

        $distinctGroups = $metas->pluck('group_key')->unique();
        if ($distinctGroups->count() > 1) {
            $this->addError('selectedWorkflowFolders', 'Selected documents have different next recipients. Please group and forward documents going to the same officer or office together.');

            return;
        }

        $stage = $metas->first()['stage'];

        try {
            $transmittal = $service->createBulkTransmittal(
                $this->selectedWorkflowFolders,
                $stage,
                $actor->id,
                $this->forwardRemarks
            );

            $count = $transmittal->folders->count();
            $this->selectedWorkflowFolders = [];
            $this->forwardRemarks = '';
            $this->lastCreatedTransmittalId = $transmittal->id;
            $this->lastCreatedTransmittalNumber = $transmittal->transmittal_number;
            $this->lastCreatedTransmittalTo = $transmittal->to_office;
            $this->activeTab = 'outgoing';

            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('toast', type: 'success', message: "Transmittal {$transmittal->transmittal_number} created for {$count} document(s). Print 2 copies for signature (1 for receiving officer, 1 for forwarding officer).");
            $this->dispatch('open-pdf', url: route('procurement.transmittal.pdf', $transmittal->id));
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function toggleSelectAllDocuments(): void
    {
        $ids = $this->eligibleDocumentsQuery()->pluck('id')->all();

        if (!empty($ids) && count($this->selectedDocuments) === count($ids)) {
            $this->selectedDocuments = [];
        } else {
            $this->selectedDocuments = $ids;
        }
    }

    public function forwardSelected(TransmittalService $service): void
    {
        $this->validate([
            'selectedDocuments' => 'required|array|min:1',
            'recipientMode' => 'required|in:employee,office',
            'toEmployeeId' => 'required_if:recipientMode,employee|nullable|exists:employees,id',
            'toOfficeId' => 'required_if:recipientMode,office|nullable|exists:offices,id',
            'forwardRemarks' => 'nullable|string|max:500',
        ], [
            'selectedDocuments.required' => 'Select at least one document to include in the transmittal.',
            'selectedDocuments.min' => 'Select at least one document to include in the transmittal.',
            'toEmployeeId.required_if' => 'Please select the receiving officer or employee.',
            'toOfficeId.required_if' => 'Please select the receiving office or unit.',
        ]);

        try {
            $recipient = $this->recipientMode === 'employee'
                ? ['to_employee_id' => (int) $this->toEmployeeId]
                : ['to_office_id' => (int) $this->toOfficeId];

            $transmittal = $service->createGeneralTransmittal(
                $this->selectedDocuments,
                auth()->user(),
                $recipient,
                $this->forwardRemarks
            );

            $count = $transmittal->folders->count();
            $this->selectedDocuments = [];
            $this->toEmployeeId = '';
            $this->toOfficeId = '';
            $this->forwardRemarks = '';
            $this->lastCreatedTransmittalId = $transmittal->id;
            $this->lastCreatedTransmittalNumber = $transmittal->transmittal_number;
            $this->lastCreatedTransmittalTo = $transmittal->to_office;
            $this->activeTab = 'outgoing';

            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('toast', type: 'success', message: "Transmittal {$transmittal->transmittal_number} created for {$count} document(s). Print 2 copies for signature (1 for receiving officer, 1 for forwarding officer).");
            $this->dispatch('open-pdf', url: route('procurement.transmittal.pdf', $transmittal->id));
        } catch (\Exception $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    protected function workflowForwardableQuery()
    {
        $user = auth()->user();
        $empId = $user->employee_id;

        $query = ProcurementFolder::with(['office', 'prItems', 'requestedBy', 'creator.employee', 'recommendedBy', 'approvedBy', 'transmittals'])
            ->where(function ($root): void {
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
                // Creator-signed PRs owned/created/requested by this user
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
                    // Recommending Officer who personally signed
                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'RECOMMENDED_SIGNED')
                            ->where('recommended_by_id', $empId);
                    });

                    // GSU Officer who personally verified/received (no Admin/role bypass)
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

                    // CU Admin Officer who personally stamped
                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'CU_STAMPED')
                            ->where('cu_stamped_by_id', $empId);
                    });

                    // Budget Officer who personally signed
                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'BUDGET_SIGNED')
                            ->where('budget_signed_by_id', $empId);
                    });

                    // Approving Officer who personally gave final approval (before return to GSU or Creator)
                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'APPROVED')
                            ->whereNull('returned_to_procurement_at')
                            ->where('approved_by_id', $empId)
                            ->whereDoesntHave('transmittals', function ($t) {
                                $t->whereIn('stage', ['APPROVING_TO_GSU', 'APPROVING_TO_CREATOR']);
                            });
                    });

                    // Regional Canvasser who signed the AOC (forward to GSU Head)
                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'AOC_FOR_GSU_TRANSMITTAL')
                            ->where('aoc_signed_by_id', $empId);
                    });

                    // GSU Head who signed/recommended the AOC (forward to ASS Head)
                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'AOC_GSU_SIGNED')
                            ->where('aoc_gsu_signed_by_id', $empId);
                    });

                    // ASS Head who approved the AOC (return to Procurement Officer)
                    $q->orWhere(function ($sub) use ($empId) {
                        $sub->where('status', 'AOC_APPROVED')
                            ->where('aoc_ass_signed_by_id', $empId);
                    });

                    // Procurement Officer who generated the PO/JO (wait for RVP return before post-approval serving)
                    // Note: PO_CREATED / PO_CU_STAMPED / PO_BUDGET_SIGNED / PO_MSD_SIGNED / PO_APPROVED / PO_RETURNED_TO_PROCUREMENT are listed in workflowForwardablePos()
                }
            });

        if ($user->canViewAllOfficesInPrTracker() && $this->officeFilter !== 'all' && $this->officeFilter !== '') {
            $query->where('office_id', (int) $this->officeFilter);
        }

        if (trim($this->docSearch) !== '') {
            $term = '%' . strtolower(trim($this->docSearch)) . '%';
            $query->where(function ($q) use ($term) {
                $q->where(DB::raw('LOWER(COALESCE(pr_number, \'\'))'), 'like', $term)
                    ->orWhere(DB::raw('LOWER(COALESCE(tracking_number, \'\'))'), 'like', $term)
                    ->orWhere(DB::raw('LOWER(COALESCE(overall_purpose, \'\'))'), 'like', $term);
            });
        }

        return $query->orderByLatestPrNumber();
    }

    protected function workflowForwardablePosQuery()
    {
        $user = auth()->user();
        $empId = $user->employee_id;
        if (!$empId) {
            return \App\Models\PurchaseOrder::whereRaw('1 = 0');
        }

        $query = \App\Models\PurchaseOrder::with(['folder.office', 'folder.requestedBy', 'folder.creator.employee', 'supplier'])
            ->where('status', 'ISSUED')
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
            });

        if (trim($this->docSearch) !== '') {
            $term = '%' . strtolower(trim($this->docSearch)) . '%';
            $query->where(function ($q) use ($term) {
                $q->where(DB::raw('LOWER(po_number)'), 'like', $term)
                    ->orWhere(DB::raw('LOWER(COALESCE(obligation_number, \'\'))'), 'like', $term)
                    ->orWhereHas('supplier', fn ($sq) => $sq->where(DB::raw('LOWER(name)'), 'like', $term))
                    ->orWhereHas('folder', fn ($fq) => $fq->where(DB::raw('LOWER(COALESCE(pr_number, \'\'))'), 'like', $term));
            });
        }

        return $query->orderByLatestOrderNumber();
    }

    public function toggleSelectAllWorkflowPos(): void
    {
        $ids = $this->workflowForwardablePosQuery()->pluck('id')->all();

        if (!empty($ids) && count($this->selectedWorkflowPos) === count($ids)) {
            $this->selectedWorkflowPos = [];
        } else {
            $this->selectedWorkflowPos = $ids;
        }
    }

    public function forwardWorkflowPosSelected(TransmittalService $service): void
    {
        $this->validate([
            'selectedWorkflowPos' => 'required|array|min:1',
            'forwardRemarks' => 'nullable|string|max:500',
        ], [
            'selectedWorkflowPos.required' => 'Please select at least one PO / JO to forward.',
            'selectedWorkflowPos.min' => 'Please select at least one PO / JO to forward.',
        ]);

        $actor = auth()->user()->employee;
        if (!$actor) {
            $this->dispatch('toast', type: 'error', message: 'Your account must be linked to an HRIS Employee profile to create a transmittal.');
            return;
        }

        $orders = \App\Models\PurchaseOrder::with(['folder.office', 'folder.creator.employee', 'folder.requestedBy'])
            ->whereIn('id', $this->selectedWorkflowPos)
            ->get();

        $metas = $orders->map(fn ($po) => $service->resolvePoForwardMeta($po))->filter();
        if ($metas->count() !== $orders->count()) {
            $this->dispatch('toast', type: 'error', message: 'One or more selected POs/JOs are no longer ready for forwarding.');
            return;
        }

        if ($metas->pluck('group_key')->unique()->count() > 1) {
            $this->addError('selectedWorkflowPos', 'Selected POs/JOs have different next recipients. Group items going to the same officer/office together.');
            return;
        }

        try {
            $transmittal = $service->createBulkPoTransmittal(
                $this->selectedWorkflowPos,
                $metas->first()['stage'],
                $actor->id,
                $this->forwardRemarks
            );

            $count = count($this->selectedWorkflowPos);
            $this->selectedWorkflowPos = [];
            $this->forwardRemarks = '';
            $this->lastCreatedTransmittalId = $transmittal->id;
            $this->lastCreatedTransmittalNumber = $transmittal->transmittal_number;
            $this->lastCreatedTransmittalTo = $transmittal->to_office;
            $this->activeTab = 'outgoing';

            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('toast', type: 'success', message: "Transmittal {$transmittal->transmittal_number} created for {$count} PO/JO(s). Print 2 copies for signature.");
            $this->dispatch('open-pdf', url: route('procurement.transmittal.pdf', $transmittal->id));
        } catch (\Throwable $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    protected function eligibleDocumentsQuery()
    {
        $user = auth()->user();
        $empId = $user->employee_id;

        $query = ProcurementFolder::with(['office', 'prItems', 'requestedBy', 'creator.employee'])
            ->whereNotIn('status', ['CANCELLED', 'CANCELLED_BY_USER'])
            ->where(function ($q) use ($user, $empId) {
                $q->where('created_by_id', $user->id);
                if ($user->office_id) {
                    $q->orWhere('office_id', $user->office_id);
                }
                if ($empId) {
                    $q->orWhere('requested_by_id', $empId)
                        ->orWhere('recommended_by_id', $empId)
                        ->orWhere('approved_by_id', $empId)
                        ->orWhere('current_signatory_id', $empId)
                        ->orWhere('gsu_received_by_id', $empId)
                        ->orWhere('gsu_accepted_by_id', $empId)
                        ->orWhere('cu_received_by_id', $empId)
                        ->orWhere('cu_stamped_by_id', $empId)
                        ->orWhere('budget_signed_by_id', $empId);
                }
            });

        if ($this->officeFilter !== 'all' && $this->officeFilter !== '') {
            $query->where('office_id', (int) $this->officeFilter);
        }

        if (trim($this->docSearch) !== '') {
            $term = '%' . strtolower(trim($this->docSearch)) . '%';
            $query->where(function ($q) use ($term) {
                $q->where(DB::raw('LOWER(COALESCE(pr_number, \'\'))'), 'like', $term)
                    ->orWhere(DB::raw('LOWER(COALESCE(tracking_number, \'\'))'), 'like', $term)
                    ->orWhere(DB::raw('LOWER(COALESCE(overall_purpose, \'\'))'), 'like', $term)
                    ->orWhere(DB::raw('LOWER(COALESCE(requesting_unit, \'\'))'), 'like', $term);
            });
        }

        return $query->orderByLatestPrNumber()->limit(50);
    }

    public function render(TransmittalService $service)
    {
        $user = auth()->user();
        $isAdmin = $user->hasRole('System Admin');

        $incomingTransmittals = Transmittal::with([
            'forwardedBy',
            'receivedBy',
            'toEmployee',
            'items.folder.office',
            'items.folder.prItems',
            'items.purchaseOrder.supplier',
            'folders.office',
            'folders.prItems',
        ])
            ->incomingForUser($user)
            ->orderByRaw('CASE WHEN received_at IS NULL THEN 0 ELSE 1 END')
            ->latest('forwarded_at')
            ->get();

        $pendingIncomingCount = $incomingTransmittals->whereNull('received_at')->count();

        $workflowForwardable = $this->workflowForwardableQuery()->get();
        $workflowMetaMap = $workflowForwardable->mapWithKeys(
            fn ($f) => [$f->id => $service->resolveWorkflowForwardMeta($f)]
        );

        $workflowForwardablePos = $this->workflowForwardablePosQuery()->get();
        $workflowPoMetaMap = $workflowForwardablePos->mapWithKeys(
            fn ($po) => [$po->id => $service->resolvePoForwardMeta($po)]
        );

        $customForwardableItems = $service->resolveCustomForwardableItemsForUser($user);
        $filteredCustomItems = $this->showCustomTransmittalModal
            ? $this->filterCustomModalItems($customForwardableItems)
            : collect();
        $customRecipientOptions = ['all' => 'All Next Recipients'] + $customForwardableItems
            ->groupBy('recipient_key')
            ->map(fn ($group) => ($group->first()['to_office'] ?? 'Recipient') . ' (' . $group->count() . ')')
            ->all();

        $outgoingQuery = Transmittal::with([
            'forwardedBy',
            'receivedBy',
            'toEmployee',
            'items.folder.office',
            'items.folder.prItems',
            'items.purchaseOrder.supplier',
            'folders.office',
            'folders.prItems',
        ])
            ->latest('forwarded_at');

        if ($user->employee_id) {
            $outgoingQuery->where('forwarded_by_id', $user->employee_id);
        } else {
            $outgoingQuery->whereRaw('1 = 0');
        }
        $outgoingTransmittals = $outgoingQuery->limit(50)->get();

        $logsQuery = TransmittalLog::with(['transmittal', 'folder', 'actorEmployee', 'toEmployee'])
            ->latest('logged_at');

        if (!$isAdmin) {
            $logsQuery->where(function ($q) use ($user) {
                if ($user->employee_id) {
                    $q->where('actor_employee_id', $user->employee_id)
                        ->orWhere('to_employee_id', $user->employee_id);
                }
                $q->orWhereHas('transmittal', fn ($tq) => $tq->incomingForUser($user));
            });
        }

        if (in_array($this->logActionFilter, ['FORWARDED', 'RECEIVED'], true)) {
            $logsQuery->where('action', $this->logActionFilter);
        }

        if (trim($this->logSearch) !== '') {
            $term = '%' . strtolower(trim($this->logSearch)) . '%';
            $logsQuery->where(function ($q) use ($term) {
                $q->where(DB::raw('LOWER(COALESCE(from_office, \'\'))'), 'like', $term)
                    ->orWhere(DB::raw('LOWER(COALESCE(to_office, \'\'))'), 'like', $term)
                    ->orWhere(DB::raw('LOWER(COALESCE(remarks, \'\'))'), 'like', $term)
                    ->orWhereHas('transmittal', fn ($tq) => $tq->where(DB::raw('LOWER(transmittal_number)'), 'like', $term))
                    ->orWhereHas('folder', fn ($fq) => $fq->where(DB::raw('LOWER(COALESCE(pr_number, \'\'))'), 'like', $term)
                        ->orWhere(DB::raw('LOWER(COALESCE(tracking_number, \'\'))'), 'like', $term))
                    ->orWhereHas('actorEmployee', fn ($eq) => $eq->where(DB::raw('LOWER(fullname)'), 'like', $term));
            });
        }

        $movementLogs = $logsQuery->paginate(15, ['*'], 'logsPage');

        $receivingTransmittal = $this->receivingTransmittalId
            ? Transmittal::with(['forwardedBy', 'items.folder.office', 'items.folder.prItems', 'items.purchaseOrder.supplier', 'items.receivedBy'])->find($this->receivingTransmittalId)
            : null;

        return view('livewire.procurement.transmittals-portal', [
            'incomingTransmittals' => $incomingTransmittals,
            'pendingIncomingCount' => $pendingIncomingCount,
            'receivingTransmittal' => $receivingTransmittal,
            'workflowForwardable' => $workflowForwardable,
            'workflowMetaMap' => $workflowMetaMap,
            'workflowForwardablePos' => $workflowForwardablePos,
            'workflowPoMetaMap' => $workflowPoMetaMap,
            'customForwardableCount' => $customForwardableItems->count(),
            'customForwardableItems' => $customForwardableItems,
            'filteredCustomItems' => $filteredCustomItems,
            'customRecipientOptions' => $customRecipientOptions,
            'outgoingTransmittals' => $outgoingTransmittals,
            'eligibleDocuments' => ($this->activeTab === 'forward' && $this->forwardMode === 'general') ? $this->eligibleDocumentsQuery()->get() : collect(),
            'employees' => ($this->activeTab === 'forward' && $this->forwardMode === 'general') ? Employee::orderBy('fullname')->get(['id', 'fullname', 'designation', 'office_division']) : collect(),
            'offices' => ($this->activeTab === 'forward' && $this->forwardMode === 'general') ? Office::orderBy('name')->get(['id', 'name', 'acronym']) : collect(),
            'movementLogs' => $movementLogs,
            'totalLogsCount' => TransmittalLog::count(),
            'canFilterOffices' => $user->canFilterByAllOffices(),
            'showEndUserColumn' => $user->isOfficerViewer(),
            'filterOffices' => $user->canFilterByAllOffices() ? Office::orderBy('name')->get(['id', 'name', 'acronym']) : collect(),
        ]);
    }
}
