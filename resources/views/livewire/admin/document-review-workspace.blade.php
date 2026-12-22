<?php

use Livewire\Volt\Component;
use App\Models\ApprovalTask;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;

new #[Layout('layouts.app')] class extends Component
{
    public ApprovalTask $task;
    public $rejectionType = ''; // 'EDIT', 'COMPLIANCE', 'PERMANENT'
    public $rejectionRemarks = '';
    public int $activeTab = 0;
    
    public bool $isBudgetOfficer = false;
    public string $budgetObligationNumber = '';
    public string $budgetPpaCode = '';
    public string $budgetCode = '';
    public string $budgetCobYear = '';
    public string $budgetRemarks = '';
    public bool $budgetConfirmed = false;

    public bool $hasOlderPending = false;
    public ?ApprovalTask $oldestPendingTask = null;
    public ?string $completedActionMessage = null;
    public bool $needsTransmittalForward = false;
    public string $selectedQueueTaskId = '';
    public int $pdfRefreshKey = 0;

    public function mount($taskId)
    {
        $employeeId = auth()->user()->employee_id;
        if (!$employeeId || !\App\Models\SignatoryRegistry::isEmployeeSignatory($employeeId)) {
            abort(403, "Access Denied: You are not registered in the Signatory Matrix.");
        }

        $this->task = ApprovalTask::findOrFail($taskId);
        $this->selectedQueueTaskId = (string) $this->task->id;

        $this->oldestPendingTask = ApprovalTask::where('target_employee_id', $employeeId)
            ->where('status', 'PENDING')
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->first();

        if ($this->oldestPendingTask && $this->oldestPendingTask->id !== $this->task->id) {
            $this->hasOlderPending = true;
        }

        $this->isBudgetOfficer = ($employeeId === \App\Models\SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER'))
            && $this->task->document_label !== 'Agency Procurement Request (APR)';
        $this->budgetConfirmed = false;
        if ($this->isBudgetOfficer) {
            $docModel = $this->task->document;
            if ($docModel instanceof \App\Models\PurchaseOrder) {
                $folder = $docModel->folder;
                $this->budgetObligationNumber = (string) ($docModel->obligation_number ?? '');
                $this->budgetPpaCode = (string) ($docModel->budget_ppa_code ?: ($folder?->budget_ppa_code ?? ''));
                $this->budgetCode = (string) ($docModel->budget_code ?: ($folder?->budget_code ?? ''));
                $this->budgetCobYear = (string) ($docModel->budget_cob_year ?: ($folder?->budget_cob_year ?: (\App\Models\BudgetYear::where('status', 'OPEN')->value('fiscal_year') ?? now()->year)));
                $this->budgetRemarks = (string) ($docModel->budget_remarks ?: ($folder?->budget_remarks ?? ''));
            } else {
                $folder = $docModel;
                $this->budgetObligationNumber = '';
                $this->budgetPpaCode = (string) ($folder->budget_ppa_code ?: ($folder->prItems->first()?->cobItem?->sub_ppa_code ?? $folder->prItems->first()?->cobItem?->ppa_code ?? ''));
                $this->budgetCode = (string) ($folder->budget_code ?: ($folder->prItems->first()?->cobItem?->account ?? $folder->prItems->first()?->cobItem?->exp_desc ?? ''));
                $this->budgetCobYear = (string) ($folder->budget_cob_year ?: (\App\Models\BudgetYear::where('status', 'OPEN')->value('fiscal_year') ?? now()->year));
                $this->budgetRemarks = (string) ($folder->budget_remarks ?? '');
            }
        }

        // Security Guard: Check if the logged in user is the target signatory
        if ($this->task->target_employee_id !== $employeeId) {
            abort(403, "Unauthorized: You are not the assigned signatory for this document task.");
        }

        // Anti-Bypass Guard: Enforce time entry logging ONLY after the document has been received
        if ($this->task->isReceived() && is_null($this->task->viewed_at)) {
            $this->task->update([
                'viewed_at' => now(),
                'viewed_by_employee_id' => auth()->user()->employee_id
            ]);
        }

        // Auto-select SYSTEM_PO / SYSTEM_JO / SYSTEM_APR / SYSTEM_AOC / SYSTEM_PR tab
        $sortedAttachments = $this->reviewAttachments;
        $doc = $this->task->document;
        $preferredType = ($doc instanceof \App\Models\PurchaseOrder)
            ? ($doc->order_type === 'JO' ? 'SYSTEM_JO' : 'SYSTEM_PO')
            : ($this->task->document_label === 'Agency Procurement Request (APR)'
                ? 'SYSTEM_APR'
                : (($doc instanceof \App\Models\ProcurementFolder && in_array($doc->status, ['AOC_FOR_GSU_REVIEW', 'AOC_FOR_ASS_REVIEW'], true))
                    ? 'SYSTEM_AOC'
                    : 'SYSTEM_PR'));

        foreach ($sortedAttachments as $index => $attach) {
            if ($attach->attachment_type === $preferredType) {
                $this->activeTab = $index;
                break;
            }
        }
    }

    public function updatedSelectedQueueTaskId(string $value)
    {
        if ($value !== '' && (int) $value !== (int) $this->task->id) {
            return $this->redirectRoute('admin.document-workspace', ['taskId' => (int) $value], navigate: true);
        }
    }

    #[Computed]
    public function reviewAttachments()
    {
        $document = $this->task->document;
        if ($document instanceof \App\Models\PurchaseOrder) {
            $poTargetName = "{$document->order_type}_{$document->po_number}.pdf";

            return $document->attachments
                ->reject(function ($attach) use ($poTargetName) {
                    if ($attach->attachment_type === 'SYSTEM_RFQ') {
                        return true;
                    }
                    if (in_array($attach->attachment_type, ['SYSTEM_PO', 'SYSTEM_JO'], true) && $attach->original_name !== $poTargetName) {
                        return true;
                    }

                    return false;
                })
                ->sortBy(fn ($attach) => match ($attach->attachment_type) {
                    'SYSTEM_PO', 'SYSTEM_JO' => 0,
                    'SYSTEM_AOC' => 1,
                    'SYSTEM_PR' => 2,
                    'SYSTEM_ABC' => 3,
                    default => 5,
                })
                ->values();
        }

        $isAprReview = $this->task->document_label === 'Agency Procurement Request (APR)';
        $isAocReview = !$isAprReview && $document instanceof \App\Models\ProcurementFolder
            && in_array($document->status, ['AOC_FOR_GSU_REVIEW', 'AOC_FOR_ASS_REVIEW'], true);
        $hideCoverLetter = $document instanceof \App\Models\ProcurementFolder
            && !empty($document->gsu_accepted_at);

        return $document->attachments
            ->reject(function ($attach) use ($hideCoverLetter) {
                if ($attach->attachment_type === 'SYSTEM_RFQ') {
                    return true;
                }

                if ($hideCoverLetter && $attach->attachment_type === 'SYSTEM_COVER_LETTER') {
                    return true;
                }

                return false;
            })
            ->sortBy(function ($attach) use ($isAprReview, $isAocReview) {
                if ($isAprReview) {
                    return match ($attach->attachment_type) {
                        'SYSTEM_APR' => 0,
                        'SYSTEM_PR' => 1,
                        'SYSTEM_ABC' => 2,
                        default => 5,
                    };
                }

                if ($isAocReview) {
                    return match ($attach->attachment_type) {
                        'SYSTEM_AOC' => 0,
                        'SYSTEM_PR' => 1,
                        'RFQ_SCAN' => 2,
                        'SYSTEM_ABC' => 3,
                        default => 5,
                    };
                }

                return match ($attach->attachment_type) {
                    'SYSTEM_PR' => 1,
                    'SYSTEM_COVER_LETTER' => 2,
                    'SYSTEM_ABC' => 3,
                    default => 5,
                };
            })
            ->values();
    }

    #[Computed]
    public function pendingTasks()
    {
        $employeeId = auth()->user()->employee_id;
        if (!$employeeId) {
            return collect();
        }

        return ApprovalTask::where('target_employee_id', $employeeId)
            ->where('status', 'PENDING')
            ->with(['document'])
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get()
            ->values();
    }

    protected function findNextPendingTask(?int $excludeTaskId = null): ?ApprovalTask
    {
        $employeeId = auth()->user()->employee_id;
        if (!$employeeId) {
            return null;
        }

        return ApprovalTask::where('target_employee_id', $employeeId)
            ->where('status', 'PENDING')
            ->when($excludeTaskId, fn ($q) => $q->where('id', '!=', $excludeTaskId))
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->first();
    }

    public function confirmReceiveDocument(\App\Services\TransmittalService $transmittalService): void
    {
        $employeeId = auth()->user()->employee_id;
        if (!$employeeId || $this->task->target_employee_id !== $employeeId) {
            abort(403, 'Unauthorized.');
        }

        $this->task = $transmittalService->receiveApprovalTask($this->task, $employeeId, auth()->id());

        if (is_null($this->task->viewed_at)) {
            $this->task->update([
                'viewed_at' => now(),
                'viewed_by_employee_id' => $employeeId,
            ]);
        }

        $this->task->refresh();
        $this->task->load('document.attachments');
        $this->pdfRefreshKey++;
        unset($this->pendingTasks, $this->reviewAttachments);
        $this->dispatch('sidebar-badges-updated');
        $this->dispatch('toast', type: 'success', message: "Document {$this->task->tracking_number} received and logged. Review workspace unlocked.");
    }

    public function executeApprovalSignature()
    {
        if (!$this->task->isReceived()) {
            session()->flash('error', 'Receive-First Policy: You must receive this document first before reviewing or signing it.');
            return;
        }

        // Ultimate Safety Check: Ensure structural loading was not skipped
        if (is_null($this->task->viewed_at)) {
            throw new \Exception("Security Exception: Document validation context must be verified before sign-off.");
        }

        if ($this->hasOlderPending) {
            session()->flash('error', 'Please review and act on the oldest pending document in your queue first.');
            return;
        }

        if ($this->task->status !== 'PENDING') {
            session()->flash('error', "This task has already been processed.");
            return $this->redirectRoute('admin.unified-desk', navigate: true);
        }

        $isPoReview = $this->task->document instanceof \App\Models\PurchaseOrder;

        if ($this->isBudgetOfficer) {
            if (empty($this->task->document->cu_stamped_at)) {
                $this->addError('budgetConfirmed', ($isPoReview ? 'This PO/JO' : 'This PR') . ' must be stamped by a CU Admin Officer before the Budget Officer can confirm and sign.');
                return;
            }

            $budgetRules = [
                'budgetCobYear' => 'required|string|max:50',
                'budgetCode' => 'required|string|max:255',
                'budgetPpaCode' => 'required|string|max:100',
                'budgetRemarks' => 'nullable|string|max:1000',
                'budgetConfirmed' => 'accepted',
            ];
            if ($isPoReview) {
                $budgetRules['budgetObligationNumber'] = 'required|string|max:100|unique:purchase_orders,obligation_number,' . $this->task->document->id;
            }

            $this->validate($budgetRules, [
                'budgetObligationNumber.required' => 'Obligation Number is required.',
                'budgetObligationNumber.unique' => 'This Obligation Number is already assigned to another PO/JO.',
                'budgetCobYear.required' => 'Operational Rule: Fund C.O.R / COB Year is required.',
                'budgetCode.required' => 'Operational Rule: Account / Expense Code is required.',
                'budgetPpaCode.required' => 'Operational Rule: Charge To / PPA Code is required.',
                'budgetConfirmed.accepted' => 'Please confirm that budget availability has been verified in your budget system before signing.',
            ]);
        }

        if ($isPoReview) {
            $budgetEdits = $this->isBudgetOfficer ? [
                'obligation_number' => $this->budgetObligationNumber,
                'budget_cob_year' => $this->budgetCobYear,
                'budget_code' => $this->budgetCode,
                'budget_ppa_code' => $this->budgetPpaCode,
                'budget_remarks' => $this->budgetRemarks,
            ] : null;

            app(\App\Services\PoRoutingService::class)->applySignature(
                $this->task->document,
                auth()->user()->employee_id,
                $budgetEdits
            );
            $this->task->update(['status' => 'SIGNED']);
        } else {
            \DB::transaction(function () {
                $document = $this->task->document;

                if ($this->isBudgetOfficer) {
                    $document->update([
                        'budget_cob_year' => trim($this->budgetCobYear),
                        'budget_code' => trim($this->budgetCode),
                        'budget_ppa_code' => trim($this->budgetPpaCode),
                        'budget_remarks' => trim($this->budgetRemarks) !== '' ? trim($this->budgetRemarks) : null,
                    ]);
                    $document->refresh();
                }

                // Execute the model's signature footprint (APR review vs AOC review vs PR approval)
                if ($this->task->document_label === 'Agency Procurement Request (APR)' && $document instanceof \App\Models\ProcurementFolder) {
                    $document->applyAprSignature(auth()->user()->employee_id);
                } elseif ($document instanceof \App\Models\ProcurementFolder && in_array($document->status, ['AOC_FOR_GSU_REVIEW', 'AOC_FOR_ASS_REVIEW'], true)) {
                    $document->applyAocSignature(auth()->user()->employee_id);
                } else {
                    $document->applySignature(auth()->user()->employee_id);
                }

                $this->task->update(['status' => 'SIGNED']);
            });
        }

        $freshDoc = $this->task->document->fresh();
        $freshStatus = $freshDoc instanceof \App\Models\PurchaseOrder ? $freshDoc->routing_status : $freshDoc?->status;
        $signedRef = $this->task->tracking_number;
        $needsForward = in_array($freshStatus, [
            'RECOMMENDED_SIGNED',
            'BUDGET_SIGNED',
            'AOC_GSU_SIGNED',
            'AOC_APPROVED',
            'PO_BUDGET_SIGNED',
            'PO_MSD_SIGNED',
            'PO_APPROVED',
        ], true);
        $nextTask = $this->findNextPendingTask($this->task->id);

        $this->dispatch('sidebar-badges-updated');

        if ($nextTask) {
            $forwardHint = $needsForward ? ' Forward signed documents via Transmittals when finished.' : '';
            session()->flash('success', "Document {$signedRef} approved & signed! Moved to next pending document ({$nextTask->tracking_number}).{$forwardHint}");
            return $this->redirectRoute('admin.document-workspace', ['taskId' => $nextTask->id], navigate: true);
        }

        $this->task->refresh();
        $this->task->load('document.attachments');
        $this->pdfRefreshKey++;
        unset($this->pendingTasks, $this->reviewAttachments);
        $this->hasOlderPending = false;
        $this->oldestPendingTask = null;
        $this->needsTransmittalForward = $needsForward;
        $this->completedActionMessage = $needsForward
            ? "Document {$signedRef} approved & signed! All pending documents have been reviewed — go to Transmittals to forward your signed documents."
            : "Document {$signedRef} approved and signed successfully! All pending documents in your queue have been processed.";
        $this->dispatch('toast', type: 'success', message: "Document {$signedRef} signed. All pending documents processed!");
    }

    public function submitDocumentRejection()
    {
        if (!$this->task->isReceived()) {
            session()->flash('error', 'Receive-First Policy: You must receive this document first before returning or rejecting it.');
            return;
        }

        $this->validate([
            'rejectionType'    => 'required|in:EDIT,COMPLIANCE,PERMANENT',
            'rejectionRemarks' => 'required|string|min:10|max:1000',
        ], [
            'rejectionRemarks.required' => 'Operational Rule: You must provide clear explanatory remarks for a document return.',
            'rejectionRemarks.min' => 'Please provide comprehensive notes (min 10 characters) so the user knows how to achieve compliance.'
        ]);

        if ($this->hasOlderPending) {
            session()->flash('error', 'Please review and act on the oldest pending document in your queue first.');
            return;
        }

        if ($this->task->status !== 'PENDING') {
            session()->flash('error', "This task has already been processed.");
            return $this->redirectRoute('admin.unified-desk', navigate: true);
        }

        \DB::transaction(function () {
            $document = $this->task->document;
            $actorEmpId = auth()->user()->employee_id;
            $actorName = auth()->user()->employee?->fullname ?? auth()->user()->name;

            if ($document instanceof \App\Models\PurchaseOrder) {
                // Branch A: PO / JO Approval Major Revision / Reject
                app(\App\Services\PoRoutingService::class)->returnForMajorRevision(
                    $document,
                    $actorEmpId,
                    $this->rejectionRemarks,
                    $this->rejectionType
                );
                $this->task->update(['status' => 'REJECTED']);

                return;
            }

            if ($document instanceof \App\Models\ProcurementFolder && in_array($document->status, ['AOC_FOR_GSU_REVIEW', 'AOC_FOR_ASS_REVIEW'], true)) {
                $prevAocSignerEmpId = $document->aoc_signed_by_id;

                // Branch B: AOC Approval Return -> returns directly to RFQ & AOC Editing and resets all AOC signatures
                if ($this->rejectionType === 'PERMANENT') {
                    $document->update([
                        'status' => 'REJECTED',
                        'current_signatory_id' => null,
                    ]);
                    if (method_exists($document, 'prItems')) {
                        foreach ($document->prItems as $item) {
                            if ($item->appLineItem) {
                                $item->appLineItem->decrement('utilized_budget', ($item->quantity * $item->estimated_unit_cost));
                            }
                        }
                    }
                    $document->logs()->create([
                        'action' => 'DOCUMENT_REJECTION_PERMANENT',
                        'actor_id' => $actorEmpId,
                        'remarks' => $this->rejectionRemarks,
                        'created_at' => now(),
                    ]);
                } else {
                    $document->update([
                        'aoc_signed_at' => null,
                        'aoc_signed_by_id' => null,
                        'aoc_gsu_signed_at' => null,
                        'aoc_gsu_signed_by_id' => null,
                        'aoc_ass_signed_at' => null,
                        'aoc_ass_signed_by_id' => null,
                        'aoc_returned_to_procurement_at' => null,
                        'current_signatory_id' => null,
                        'status' => 'FOR_AOC',
                        'rfq_status' => 'RETURNED_FOR_RFQ_REVISION',
                    ]);

                    $document->logs()->create([
                        'action' => 'AOC_RETURNED_MAJOR_REVISION',
                        'actor_id' => $actorEmpId,
                        'remarks' => "Abstract of Canvass returned for Major Revision (RFQ & AOC Editing) by {$actorName} — Reason: {$this->rejectionRemarks}. All AOC signatures cleared; full GSU Head → ASS Head re-approval required.",
                        'created_at' => now(),
                    ]);
                }

                \App\Models\ApprovalTask::where('document_type', \App\Models\ProcurementFolder::class)
                    ->where('document_id', $document->id)
                    ->where('status', 'PENDING')
                    ->update(['status' => 'REJECTED']);

                $notifyTargets = collect([$document->creator])
                    ->merge($prevAocSignerEmpId ? \App\Models\User::where('employee_id', $prevAocSignerEmpId)->get() : collect())
                    ->merge(\App\Models\User::role(['Regional Canvasser', 'Procurement Officer'])->where('is_active', true)->get())
                    ->filter()
                    ->unique('id');

                foreach ($notifyTargets as $recipient) {
                    $recipient->notify(new \App\Notifications\DocumentReturnedNotification([
                        'tracking_number' => $document->aoc_number ?: ($document->pr_number ?: $document->tracking_number),
                        'type' => $this->rejectionType,
                        'remarks' => $this->rejectionRemarks,
                        'officer_name' => $actorName,
                    ]));
                }

                return;
            }

            // Branch C: PR Approval Return -> restarts full PR creation -> Recommending -> GSU -> CU -> Budget -> Approving pipeline on EDIT
            $creatorId = $document->created_by_id;

            switch ($this->rejectionType) {
                case 'EDIT':
                    if ($document instanceof \App\Models\ProcurementFolder) {
                        app(\App\Services\DocumentLifecycleService::class)->archivePrRevision(
                            folder: $document,
                            reason: "Returned for Major Revision by {$actorName}: {$this->rejectionRemarks}",
                            changes: ['returned_from_status' => $document->status],
                            actorEmployeeId: $actorEmpId,
                            // Clear signatures atomically with RETURNED_FOR_EDIT below so saved() hook doesn't re-route mid-ROUTING
                            clearDownstreamSignatures: false,
                        );

                        $document->update([
                            'status' => 'RETURNED_FOR_EDIT',
                            'requested_signed_at' => null,
                            'gsu_received_at' => null,
                            'gsu_received_by_id' => null,
                            'gsu_accepted_at' => null,
                            'gsu_accepted_by_id' => null,
                            'cu_received_at' => null,
                            'cu_received_by_id' => null,
                            'cu_stamped_at' => null,
                            'cu_stamped_by_id' => null,
                            'budget_signed_at' => null,
                            'budget_signed_by_id' => null,
                            'recommended_signed_at' => null,
                            'approved_signed_at' => null,
                            'returned_to_procurement_at' => null,
                            'current_signatory_id' => $document->requested_by_id ?? $creatorId,
                        ]);
                    }
                    break;

                case 'COMPLIANCE':
                    $document->update([
                        'status' => 'RETURNED_FOR_COMPLIANCE',
                        'current_signatory_id' => $creatorId,
                    ]);
                    break;

                case 'PERMANENT':
                    $document->update([
                        'status' => 'REJECTED',
                        'current_signatory_id' => null,
                    ]);

                    if (method_exists($document, 'prItems')) {
                        foreach ($document->prItems as $item) {
                            if ($item->appLineItem) {
                                $item->appLineItem->decrement(
                                    'utilized_budget',
                                    ($item->quantity * $item->estimated_unit_cost)
                                );
                            }
                        }
                    }
                    break;
            }

            \App\Models\ApprovalTask::where('document_type', \App\Models\ProcurementFolder::class)
                ->where('document_id', $document->id)
                ->where('status', 'PENDING')
                ->update(['status' => 'REJECTED']);

            $document->logs()->create([
                'action' => 'DOCUMENT_REJECTION_' . $this->rejectionType,
                'actor_id' => $actorEmpId,
                'remarks' => $this->rejectionType === 'EDIT'
                    ? "Returned for Major Revision by {$actorName}: {$this->rejectionRemarks} (Prior signatures cleared — full PR re-approval required)."
                    : $this->rejectionRemarks,
                'created_at' => now(),
            ]);

            if ($document->creator) {
                $document->creator->notify(new \App\Notifications\DocumentReturnedNotification([
                    'tracking_number' => $document->pr_number ?: $document->tracking_number,
                    'type' => $this->rejectionType,
                    'remarks' => $this->rejectionRemarks,
                    'officer_name' => $actorName,
                ]));
            }
        });

        $rejectedRef = $this->task->tracking_number;
        $nextTask = $this->findNextPendingTask($this->task->id);

        $this->dispatch('sidebar-badges-updated');

        if ($nextTask) {
            session()->flash('success', "Document {$rejectedRef} returned/rejected. Moved to next pending document ({$nextTask->tracking_number}).");
            return $this->redirectRoute('admin.document-workspace', ['taskId' => $nextTask->id], navigate: true);
        }

        $this->task->refresh();
        $this->task->load('document.attachments');
        $this->pdfRefreshKey++;
        unset($this->pendingTasks, $this->reviewAttachments);
        $this->hasOlderPending = false;
        $this->oldestPendingTask = null;
        $this->completedActionMessage = "Document {$rejectedRef} returned/rejected and pushed back to the originator. No more pending documents remain in your queue.";
        $this->dispatch('toast', type: 'success', message: "Document {$rejectedRef} processed.");
    }
}; ?>

<div class="p-container-padding bg-background flex flex-col gap-6" wire:key="workspace-task-{{ $task->id }}">
    @section('header_title', 'Document Review')

    {{-- Flash Messages --}}
    @if(session('success') || session('status'))
        <div class="p-4 bg-emerald-50 border border-emerald-200 rounded-xl text-emerald-800 text-xs font-bold flex items-center gap-2">
            <x-icon name="check_circle" class="text-[18px] text-emerald-600 shrink-0" />
            <span>{{ session('success') ?? session('status') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-xs font-bold flex items-center gap-2">
            <x-icon name="error" class="text-[18px] text-red-600 shrink-0" />
            <span>{{ session('error') }}</span>
        </div>
    @endif

    {{-- Breadcrumb / Header with Compact Pending Document Switcher --}}
    @php
        $pendingTasks = $this->pendingTasks;
        $pendingCount = $pendingTasks->count();
        $currentTaskIndex = $pendingTasks->search(fn ($t) => (int) $t->id === (int) $task->id);
        $prevPendingTask = ($currentTaskIndex !== false && $currentTaskIndex > 0) ? $pendingTasks->get($currentTaskIndex - 1) : null;
        $nextPendingTask = ($currentTaskIndex !== false && $currentTaskIndex < $pendingCount - 1)
            ? $pendingTasks->get($currentTaskIndex + 1)
            : (($currentTaskIndex === false && $pendingCount > 0) ? $pendingTasks->first() : null);

        $pendingTaskOptions = [];
        foreach ($pendingTasks as $qTask) {
            $qOffice = ($qTask->document instanceof \App\Models\ProcurementFolder)
                ? ($qTask->document->office?->acronym ?: \Illuminate\Support\Str::limit($qTask->document->requesting_unit ?? 'PR', 14))
                : (($qTask->document instanceof \App\Models\PurchaseOrder)
                    ? ($qTask->document->folder?->office?->acronym ?: ($qTask->document->order_type ?? 'PO'))
                    : 'DOC');
            $receiptTag = $qTask->isReceived() ? 'Received' : 'Pending Receipt';
            $pendingTaskOptions[(string) $qTask->id] = "{$qTask->tracking_number} — {$qOffice} · {$receiptTag}";
        }
        if (!isset($pendingTaskOptions[(string) $task->id])) {
            $currOffice = ($task->document instanceof \App\Models\ProcurementFolder)
                ? ($task->document->office?->acronym ?: \Illuminate\Support\Str::limit($task->document->requesting_unit ?? 'PR', 14))
                : (($task->document instanceof \App\Models\PurchaseOrder)
                    ? ($task->document->folder?->office?->acronym ?: ($task->document->order_type ?? 'PO'))
                    : 'DOC');
            $pendingTaskOptions[(string) $task->id] = "{$task->tracking_number} — {$currOffice}";
        }
    @endphp
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.unified-desk') }}" wire:navigate class="inline-flex items-center gap-1.5 text-xs text-[#001e40] font-bold hover:underline">
            <x-icon name="arrow_back" class="text-sm" />
            Back to Approval Desk
        </a>
        <div class="flex flex-wrap items-center gap-2">
            @if($task->document instanceof \App\Models\ProcurementFolder)
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $task->document->request_type_badge_class }}">
                    {{ $task->document->request_type_label }}
                </span>

                @if(!in_array($task->document->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'], true) && $task->document->canUserPrintRfq(auth()->user()))
                    <a href="{{ route('procurement.rfq.pdf', $task->document->id) }}"
                       target="_blank"
                       title="Print Request for Quotation (RFQ)"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-[#c3c6d1] bg-white hover:bg-[#eeedf2] text-[#001e40] text-xs font-bold transition-colors shadow-xs">
                        <x-icon name="print" class="text-[16px]" />
                        <span>Print RFQ</span>
                    </a>
                @endif
            @endif

            {{-- Compact Pending Document Selector with Prev / Next --}}
            <div class="flex items-center gap-1.5">
                @if($prevPendingTask)
                    <a href="{{ route('admin.document-workspace', $prevPendingTask->id) }}"
                       wire:navigate
                       title="Previous Pending Document ({{ $prevPendingTask->tracking_number }})"
                       class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-[#c3c6d1] bg-white hover:bg-[#eeedf2] text-[#001e40] transition-colors">
                        <x-icon name="chevron_left" class="text-[18px]" />
                    </a>
                @else
                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-[#eeedf2] bg-[#f9f9fe] text-[#c3c6d1] cursor-not-allowed">
                        <x-icon name="chevron_left" class="text-[18px]" />
                    </span>
                @endif

                <div class="w-60 sm:w-64" wire:key="queue-select-{{ $task->id }}">
                    <x-form-select
                        size="sm"
                        icon="pending_actions"
                        searchable
                        placeholder="Select Pending Document..."
                        wire:model.live="selectedQueueTaskId"
                        :options="$pendingTaskOptions"
                    />
                </div>

                @if($nextPendingTask)
                    <a href="{{ route('admin.document-workspace', $nextPendingTask->id) }}"
                       wire:navigate
                       title="Next Pending Document ({{ $nextPendingTask->tracking_number }})"
                       class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-[#c3c6d1] bg-white hover:bg-[#eeedf2] text-[#001e40] transition-colors">
                        <x-icon name="chevron_right" class="text-[18px]" />
                    </a>
                @else
                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-[#eeedf2] bg-[#f9f9fe] text-[#c3c6d1] cursor-not-allowed">
                        <x-icon name="chevron_right" class="text-[18px]" />
                    </span>
                @endif
            </div>

            @if($pendingCount > 0 && $currentTaskIndex !== false)
                <span class="px-2 py-1 rounded-lg bg-[#eeedf2] text-[#001e40] text-[10px] font-bold">
                    {{ $currentTaskIndex + 1 }} / {{ $pendingCount }}
                </span>
            @endif
        </div>
    </div>

    {{-- Split-Screen Workspace Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter items-start">
        
        {{-- LEFT PANEL: Document Review Viewport (col-span-2) --}}
        <div class="lg:col-span-2 sticky top-[20px] h-[calc(100vh-100px)] flex flex-col">
            
            {{-- Dynamic Tabbed Viewport Box --}}
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden flex flex-col flex-1 mb-6">
                <!-- Navigation Tabs Strip -->
                @php
                    $allAttachments = $this->reviewAttachments;
                    $resolvedTab = $allAttachments->has($activeTab) ? $activeTab : 0;
                @endphp
                <div class="flex border-b border-[#eeedf2] bg-[#f9f9fe] p-2 gap-2 overflow-x-auto custom-scrollbar">
                    @foreach($allAttachments as $index => $attach)
                        @php
                            $displayName = match($attach->attachment_type) {
                                'SYSTEM_PO' => 'Purchase Order (PO)',
                                'SYSTEM_JO' => 'Job Order (JO)',
                                'SYSTEM_AOC' => 'Abstract of Canvass',
                                'SYSTEM_PR' => 'Purchase Request',
                                'SYSTEM_COVER_LETTER' => 'Cover Letter',
                                'SYSTEM_ABC' => 'ABC',
                                default => pathinfo($attach->original_name, PATHINFO_FILENAME)
                            };
                        @endphp
                        <button wire:click="$set('activeTab', {{ $index }})" 
                                class="px-3.5 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-1.5 shrink-0 {{ $resolvedTab == $index ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                            <x-icon :name="str_starts_with($attach->attachment_type, 'SYSTEM_') ? 'auto_stories' : 'description'" class="text-[16px]" />
                            <span>{{ $displayName }}</span>
                        </button>
                    @endforeach
                </div>

                <!-- Live Document Active Viewport Panel -->
                <div class="flex-1 w-full bg-white relative">
                    @if($task->status === 'PENDING' && !$task->isReceived())
                        <div class="flex flex-col items-center justify-center h-full p-8 text-center bg-[#f9f9fe]">
                            <div class="w-16 h-16 rounded-2xl bg-amber-50 border border-amber-200 flex items-center justify-center text-amber-700 mb-4">
                                <x-icon name="mark_email_unread" class="text-[36px]" />
                            </div>
                            <h4 class="text-lg font-bold text-[#001e40]">Receive Transmittal First</h4>
                            <p class="text-xs text-[#43474f] max-w-md mt-2 leading-relaxed">
                                To verify all physically delivered documents properly, please go to the <strong>Transmittals</strong> page to check off and receive this document before reviewing or signing it.
                            </p>
                            @if($task->transmittal)
                                <div class="mt-4 px-4 py-2.5 bg-white border border-[#c3c6d1] rounded-xl text-xs text-left space-y-1">
                                    <p><span class="font-bold text-[#43474f]">Transmittal No.:</span> <span class="font-mono font-bold text-[#001e40]">{{ $task->transmittal->transmittal_number }}</span></p>
                                    <p><span class="font-bold text-[#43474f]">From:</span> {{ $task->transmittal->from_office }}</p>
                                    <p><span class="font-bold text-[#43474f]">Date Forwarded:</span> {{ $task->transmittal->forwarded_at?->format('M d, Y h:i A') }}</p>
                                </div>
                            @endif
                            <a href="{{ route('transmittals.index', ['tab' => 'incoming']) }}"
                               wire:navigate
                               class="mt-5 inline-flex items-center gap-2 bg-[#001e40] hover:bg-[#003272] text-white font-bold px-5 py-3 rounded-xl text-xs shadow-sm transition-all">
                                <x-icon name="move_to_inbox" class="text-[18px]" />
                                <span>Go to Transmittals Page to Receive</span>
                            </a>
                        </div>
                    @elseif(isset($allAttachments[$resolvedTab]))
                        @php
                            $activeAttach = $allAttachments[$resolvedTab];
                            $isImage = str_starts_with($activeAttach->mime_type, 'image/');
                            $streamUrl = route('admin.file-stream', $activeAttach->id) . '?v=' . $pdfRefreshKey . '-' . ($activeAttach->updated_at?->timestamp ?? 0);
                        @endphp
                        @if($isImage)
                            <div class="w-full h-full flex items-center justify-center p-4 bg-[#f4f3f8] overflow-auto absolute inset-0"
                                 wire:key="doc-img-{{ $task->id }}-{{ $activeAttach->id }}-{{ $pdfRefreshKey }}">
                                <img src="{{ $streamUrl }}"
                                     class="max-w-full max-h-full object-contain shadow-md rounded-xl border border-[#c3c6d1]"
                                     alt="{{ $activeAttach->original_name }}"/>
                            </div>
                        @else
                            <iframe wire:key="doc-iframe-{{ $task->id }}-{{ $activeAttach->id }}-{{ $pdfRefreshKey }}"
                                    src="{{ $streamUrl }}" 
                                    class="w-full h-full border-0 absolute inset-0" 
                                    loading="lazy"></iframe>
                        @endif
                    @else
                        <div class="flex flex-col items-center justify-center h-full text-xs text-[#43474f]/50 italic gap-2">
                            <x-icon name="find_in_page" class="text-[36px] text-[#c3c6d1]" />
                            <span>No compliance documents compiled yet for this request.</span>
                        </div>
                    @endif
                </div>
            </div>

        </div>
        
        {{-- RIGHT PANEL: Action Execution Sidebar (col-span-1) --}}
        <div class="lg:col-span-1 flex flex-col gap-6">
            
            {{-- Sign Off Action Card --}}
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
                <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe]">
                    <h3 class="font-bold text-sm text-[#001e40]">Review Actions</h3>
                </div>
                
                <div class="p-6 flex flex-col gap-6">
                    @if($task->status === 'PENDING')
                        @if(!$task->isReceived())
                            <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl space-y-3 text-xs leading-relaxed text-amber-900">
                                <div class="font-bold flex items-center gap-1.5">
                                    <x-icon name="move_to_inbox" class="text-[18px]" />
                                    Receive on Transmittals First
                                </div>
                                <p>
                                    <strong>{{ $task->tracking_number }}</strong> must be received through the checklist on the <strong>Transmittals</strong> page before signing options are unlocked.
                                </p>
                                <a href="{{ route('transmittals.index', ['tab' => 'incoming']) }}"
                                   wire:navigate
                                   class="w-full inline-flex items-center justify-center gap-2 bg-[#001e40] hover:bg-[#003272] text-white font-bold py-2.5 px-4 rounded-xl shadow-sm transition-all text-xs">
                                    <x-icon name="move_to_inbox" class="text-[16px]" />
                                    <span>Open Transmittals</span>
                                </a>
                            </div>
                        @elseif($hasOlderPending)
                            <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl space-y-3 text-xs leading-relaxed text-amber-800">
                                <div class="font-bold flex items-center gap-1.5 text-amber-900">
                                    <x-icon name="warning" class="text-[18px]" />
                                    Review Order Notice
                                </div>
                                <p>
                                    Please review and act on the oldest pending document in your queue before processing this request.
                                </p>
                                <div class="pt-2">
                                    <a href="{{ route('admin.document-workspace', $oldestPendingTask->id) }}"
                                       wire:navigate
                                       class="w-full inline-flex items-center justify-center gap-1.5 bg-amber-600 hover:bg-amber-700 text-white font-bold py-2.5 px-3 rounded-xl shadow-sm transition-all text-xs active:scale-95">
                                        <x-icon name="arrow_right_alt" class="text-[14px]" />
                                        Open Oldest Document ({{ $oldestPendingTask->tracking_number }})
                                    </a>
                                </div>
                            </div>
                        @else
                            {{-- Approve Segment --}}
                            <div class="space-y-3">
                            @if($isBudgetOfficer)
                                <div class="p-4 bg-blue-50 border border-blue-200 rounded-xl space-y-3 mb-2 text-xs">
                                    <div class="font-bold text-[#001e40] flex items-center gap-1.5">
                                        <x-icon name="account_balance_wallet" class="text-[16px]" />
                                        Budget Verification &amp; Stamp Sign-Off
                                    </div>
                                    @if($task->document->cu_stamped_at)
                                        <div class="p-2.5 bg-teal-50 border border-teal-200 rounded-lg text-[10px] text-teal-900 flex items-start gap-2">
                                            <x-icon name="approval" class="text-[15px] text-teal-700 mt-0.5 shrink-0" />
                                            <div>
                                                <p class="font-bold">Stamped by CU Admin Officer</p>
                                                <p class="text-teal-800/90">
                                                    {{ $task->document->cuStampedBy?->fullname ?? 'CU Admin Officer' }} · {{ $task->document->cu_stamped_at->format('M d, Y h:i A') }}
                                                </p>
                                            </div>
                                        </div>

                                        <div class="space-y-2">
                                            @php
                                                $budgetYearInt = is_numeric($budgetCobYear) ? (int) $budgetCobYear : null;
                                                $budgetAccountOptions = \App\Models\AccountCode::groupedOptionsForYear($budgetYearInt, $budgetCode);
                                            @endphp
                                            @if($task->document instanceof \App\Models\PurchaseOrder)
                                                <div>
                                                    <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Obligation Number (Unique per PO/JO) <span class="text-red-600">*</span></label>
                                                    <input type="text"
                                                           wire:model="budgetObligationNumber"
                                                           class="w-full text-xs px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg outline-none focus:ring-1 focus:ring-[#001e40] font-mono font-bold"
                                                           placeholder="e.g. ORS-2026-12-0045" />
                                                    @error('budgetObligationNumber') <span class="text-[10px] text-[#ba1a1a] font-bold mt-0.5 block">{{ $message }}</span> @enderror
                                                </div>
                                            @endif
                                            <div>
                                                <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Fund C.O.R (COB Year) <span class="text-red-600">*</span></label>
                                                <input type="text"
                                                       wire:model.live.debounce.300ms="budgetCobYear"
                                                       class="w-full text-xs px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg outline-none focus:ring-1 focus:ring-[#001e40] font-mono"
                                                       placeholder="e.g. 2026" />
                                                @error('budgetCobYear') <span class="text-[10px] text-[#ba1a1a] font-bold mt-0.5 block">{{ $message }}</span> @enderror
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Account / Expense Code <span class="text-red-600">*</span></label>
                                                @if(!empty($budgetAccountOptions))
                                                    <x-form-select
                                                        label=""
                                                        placeholder="Select Account Code for FY {{ $budgetCobYear ?: now()->year }}..."
                                                        icon="account_balance_wallet"
                                                        searchable
                                                        wrap
                                                        wire:model="budgetCode"
                                                        :options="$budgetAccountOptions"
                                                        :error="$errors->first('budgetCode')"
                                                    />
                                                @else
                                                    <input type="text"
                                                           wire:model="budgetCode"
                                                           class="w-full text-xs px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg outline-none focus:ring-1 focus:ring-[#001e40] font-mono"
                                                           placeholder="e.g. 5020301001 - Office Supplies Expenses" />
                                                    @error('budgetCode') <span class="text-[10px] text-[#ba1a1a] font-bold mt-0.5 block">{{ $message }}</span> @enderror
                                                @endif
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Charge To (PPA Code) <span class="text-red-600">*</span></label>
                                                <input type="text"
                                                       wire:model="budgetPpaCode"
                                                       class="w-full text-xs px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg outline-none focus:ring-1 focus:ring-[#001e40] font-mono"
                                                       placeholder="e.g. A.XII.f.X.a.01" />
                                                @error('budgetPpaCode') <span class="text-[10px] text-[#ba1a1a] font-bold mt-0.5 block">{{ $message }}</span> @enderror
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Remarks</label>
                                                <textarea wire:model="budgetRemarks"
                                                          rows="2"
                                                          class="w-full text-xs px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg outline-none focus:ring-1 focus:ring-[#001e40]"
                                                          placeholder="Optional budget/CU remarks..."></textarea>
                                                @error('budgetRemarks') <span class="text-[10px] text-[#ba1a1a] font-bold mt-0.5 block">{{ $message }}</span> @enderror
                                            </div>
                                        </div>
                                    @else
                                        <div class="p-3 bg-amber-50 border border-amber-300 rounded-lg text-[11px] text-amber-900 flex items-start gap-2">
                                            <x-icon name="warning" class="text-[16px] text-amber-700 mt-0.5 shrink-0" />
                                            <div>
                                                <p class="font-bold">CU Admin Officer Stamp Required First</p>
                                                <p class="mt-0.5">This PR has not been stamped with account codes by a CU Admin Officer yet. Return or wait for CU Admin Officer stamping before signing.</p>
                                            </div>
                                        </div>
                                    @endif

                                    <p class="text-[10px] text-[#43474f] leading-relaxed">
                                        Review and correct the CU Admin Officer's stamped account code or details above if needed, verify actual fund availability in your budget system, then confirm below to finalize and digitally sign the PR stamp and ABC.
                                    </p>

                                    <label class="flex items-start gap-2.5 p-2.5 bg-white border rounded-lg cursor-pointer {{ $errors->has('budgetConfirmed') ? 'border-[#ba1a1a]' : 'border-blue-200' }}">
                                        <input type="checkbox"
                                               wire:model.live="budgetConfirmed"
                                               class="mt-0.5 rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"
                                               @disabled(!$task->document->cu_stamped_at) />
                                        <span class="text-[11px] font-semibold text-[#001e40] leading-snug">
                                            I confirm that budget availability for this PR has been verified in our budget system, and I approve signing the Comptrollership stamp on the PR and the Approved Budget for the Contract (ABC).
                                        </span>
                                    </label>
                                    @error('budgetConfirmed') <span class="text-[10px] text-[#ba1a1a] font-bold block">{{ $message }}</span> @enderror
                                </div>
                            @endif

                            <div class="p-3 bg-emerald-50 text-emerald-800 rounded-xl border border-emerald-200 text-xs leading-relaxed">
                                <span class="font-bold flex items-center gap-1 mb-1">
                                    <x-icon name="verified" class="text-[16px]" /> Physical & Digital Verification
                                </span>
                                I hereby certify that I have received, reviewed, and signed the physical hard copy of this Purchase Request, and verified that all attached physical and digital documents are correct and consistent.
                            </div>
                            
                            <button wire:click="executeApprovalSignature" 
                                    wire:loading.attr="disabled"
                                    @disabled($isBudgetOfficer && (!$task->document->cu_stamped_at || !$budgetConfirmed))
                                    class="w-full flex items-center justify-center gap-2 bg-[#001e40] hover:bg-[#003272] disabled:bg-[#001e40]/40 disabled:cursor-not-allowed text-white font-bold py-3 px-4 rounded-xl shadow-md transition-all active:scale-95 text-sm">
                                <x-icon name="progress_activity" class="animate-spin" wire:loading wire:target="executeApprovalSignature" style="display:none" />
                                <x-icon name="draw" wire:loading.remove wire:target="executeApprovalSignature" />
                                <span>{{ $isBudgetOfficer ? 'Confirm Budget & Sign Stamp + ABC' : 'Approve & Sign Document' }}</span>
                            </button>
                        </div>

                        {{-- Rejection Segment --}}
                        @php
                            $isAocTaskDoc = $task->document instanceof \App\Models\ProcurementFolder && in_array($task->document->status, ['AOC_FOR_GSU_REVIEW', 'AOC_FOR_ASS_REVIEW'], true);
                            $isPoTaskDoc = $task->document instanceof \App\Models\PurchaseOrder;
                        @endphp
                        <div class="border-t border-[#eeedf2] pt-6 space-y-4">
                            <h4 class="font-bold text-xs text-[#ba1a1a] uppercase tracking-wider">Return or Reject Document</h4>
                            
                            <div class="space-y-3 text-xs">
                                {{-- Radio Type Option 1 --}}
                                <label class="flex items-start gap-2.5 p-2.5 rounded-lg border border-[#c3c6d1] hover:bg-[#f4f3f8] cursor-pointer transition-colors">
                                    <input type="radio" wire:model.live="rejectionType" value="EDIT" class="mt-0.5 text-[#ba1a1a] focus:ring-[#ba1a1a]">
                                    <div>
                                        @if ($isPoTaskDoc)
                                            <p class="font-bold text-[#1a1c1f]">Return for Major Revision (PO/JO Editing)</p>
                                            <p class="text-[10px] text-[#43474f] mt-0.5">Clears CU/Budget/MSD/RVP signatures and returns PO/JO to Procurement for editing (or AOC amendment) and full re-routing.</p>
                                        @elseif ($isAocTaskDoc)
                                            <p class="font-bold text-[#1a1c1f]">Return for Major Revision (RFQ &amp; AOC Editing)</p>
                                            <p class="text-[10px] text-[#43474f] mt-0.5">Clears AOC signatures, unlocks RFQs for revision, and requires full Regional Canvasser → GSU Head → ASS Head re-approval.</p>
                                        @else
                                            <p class="font-bold text-[#1a1c1f]">Return for Major Revision (PR Editing)</p>
                                            <p class="text-[10px] text-[#43474f] mt-0.5">Clears prior approval signatures and returns PR to creator for editing and full workflow re-approval.</p>
                                        @endif
                                    </div>
                                </label>

                                {{-- Radio Type Option 2 --}}
                                @if (!$isPoTaskDoc && !$isAocTaskDoc)
                                    <label class="flex items-start gap-2.5 p-2.5 rounded-lg border border-[#c3c6d1] hover:bg-[#f4f3f8] cursor-pointer transition-colors">
                                        <input type="radio" wire:model.live="rejectionType" value="COMPLIANCE" class="mt-0.5 text-[#ba1a1a] focus:ring-[#ba1a1a]">
                                        <div>
                                            <p class="font-bold text-[#1a1c1f]">Return for Missing Attachments</p>
                                            <p class="text-[10px] text-[#43474f] mt-0.5">Keeps form details locked and allows uploading corrected or missing attachments.</p>
                                        </div>
                                    </label>
                                @endif

                                {{-- Radio Type Option 3 --}}
                                <label class="flex items-start gap-2.5 p-2.5 rounded-lg border border-[#c3c6d1] hover:bg-[#f4f3f8] cursor-pointer transition-colors">
                                    <input type="radio" wire:model.live="rejectionType" value="PERMANENT" class="mt-0.5 text-[#ba1a1a] focus:ring-[#ba1a1a]">
                                    <div>
                                        <p class="font-bold text-[#ba1a1a]">Reject Permanently</p>
                                        <p class="text-[10px] text-[#43474f] mt-0.5">Cancels this request permanently and returns the reserved budget to the office allocation.</p>
                                    </div>
                                </label>
                            </div>

                            {{-- Rejection Comments --}}
                            <div class="space-y-1.5">
                                <label class="text-xs font-bold text-[#43474f]">Reason / Remarks <span class="text-red-600">*</span></label>
                                <textarea wire:model="rejectionRemarks" rows="4" 
                                          class="w-full text-xs p-3 border border-[#c3c6d1] rounded-xl focus:border-[#ba1a1a] focus:ring-[#ba1a1a] placeholder-gray-400"
                                          placeholder="State the reason for returning or rejecting this document (at least 10 characters)..."></textarea>
                                @error('rejectionRemarks') <span class="text-[10px] font-bold text-[#ba1a1a] mt-0.5 block">{{ $message }}</span> @enderror
                                @error('rejectionType') <span class="text-[10px] font-bold text-[#ba1a1a] mt-0.5 block">{{ $message }}</span> @enderror
                            </div>

                            <button wire:click="submitDocumentRejection"
                                    wire:loading.attr="disabled"
                                    class="w-full flex items-center justify-center gap-1.5 bg-[#ba1a1a] hover:bg-[#93000a] disabled:bg-[#ba1a1a]/70 text-white font-bold py-2.5 px-4 rounded-xl shadow-md transition-all active:scale-95 text-xs">
                                <x-icon name="progress_activity" class="animate-spin text-[16px]" wire:loading wire:target="submitDocumentRejection" style="display:none" />
                                <x-icon name="assignment_return" class="text-[16px]" wire:loading.remove wire:target="submitDocumentRejection" />
                                <span>Submit Rejection / Return</span>
                            </button>
                        </div>
                        @endif
                    @else
                        {{-- Task Already Processed --}}
                        <div class="text-center py-6 space-y-4">
                            @if($task->status === 'SIGNED')
                                <div class="w-16 h-16 rounded-full bg-green-50 text-green-700 flex items-center justify-center mx-auto shadow-inner">
                                    <x-icon name="verified" class="text-[36px]" />
                                </div>
                                <div>
                                    <h4 class="font-bold text-sm text-[#001e40]">Document Signed</h4>
                                    <p class="text-xs text-[#43474f] mt-1 leading-relaxed">{{ $completedActionMessage ?: 'This task was approved and signed off.' }}</p>
                                    <p class="text-[10px] font-mono text-[#43474f]/70 mt-2">Processed: {{ $task->updated_at->format('M d, Y h:i A') }}</p>
                                </div>
                            @else
                                <div class="w-16 h-16 rounded-full bg-red-50 text-red-700 flex items-center justify-center mx-auto shadow-inner">
                                    <x-icon name="assignment_return" class="text-[36px]" />
                                </div>
                                <div>
                                    <h4 class="font-bold text-sm text-[#ba1a1a]">Document Rejected</h4>
                                    <p class="text-xs text-[#43474f] mt-1 leading-relaxed">{{ $completedActionMessage ?: 'This task was rejected/returned.' }}</p>
                                    <p class="text-[10px] font-mono text-[#43474f]/70 mt-2">Processed: {{ $task->updated_at->format('M d, Y h:i A') }}</p>
                                </div>
                            @endif
                            <div class="flex flex-col gap-2 pt-1">
                                @if($needsTransmittalForward || in_array($task->document?->status, ['RECOMMENDED_SIGNED', 'BUDGET_SIGNED'], true) || ($task->document instanceof \App\Models\PurchaseOrder && in_array($task->document->routing_status, ['PO_BUDGET_SIGNED', 'PO_MSD_SIGNED', 'PO_APPROVED'], true)))
                                    <a href="{{ route('transmittals.index', ['tab' => 'forward']) }}" wire:navigate
                                       class="w-full inline-flex items-center justify-center gap-2 bg-[#001e40] hover:bg-[#003272] text-white text-xs font-bold px-4 py-2.5 rounded-xl shadow-sm transition-all">
                                        <x-icon name="send" class="text-[16px]" />
                                        <span>Go to Transmittals to Forward</span>
                                    </a>
                                @endif
                                <a href="{{ route('admin.unified-desk') }}" wire:navigate class="w-full inline-flex items-center justify-center gap-1 bg-[#eeedf2] hover:bg-[#c3c6d1] text-[#001e40] text-xs font-bold px-4 py-2 rounded-xl transition-all">
                                    Return to Approval Desk
                                </a>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            @include('livewire.admin.partials.document-audit-timeline')


            {{-- Review Guidelines --}}
            <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm text-xs space-y-3">
                <h4 class="font-bold text-[#001e40] flex items-center gap-1 border-b border-[#eeedf2] pb-1.5">
                    <x-icon name="gavel" class="text-sm" />
                    Review Guidelines
                </h4>
                <div class="space-y-2 text-[#43474f] leading-relaxed">
                    <p>1. <strong>Receive &amp; Review First:</strong> Confirm receipt of the physical copy and check all attached files before signing.</p>
                    <p>2. <strong>Budget Return on Rejection:</strong> Permanently rejecting a request automatically returns its reserved amount to the office budget.</p>
                </div>
            </div>

        </div>

    </div>
</div>

