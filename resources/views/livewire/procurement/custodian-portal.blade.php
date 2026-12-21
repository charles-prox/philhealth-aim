<?php

use App\Models\ProcurementFolder;
use App\Models\AppHeader;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

use Livewire\Attributes\Url;

new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;
    use WithPagination;

    public function mount(): void
    {
        $user = auth()->user();
        // Office Heads: read-only view to track their office's requests
        // Admin Designates, Canvassers, Regional Canvasser, Admin & Procurement Officer: portal access
        if (!$user || !$user->hasAnyRole(['Admin Designate', 'Office Head', 'System Admin', 'Procurement Officer', 'Canvasser', 'Regional Canvasser'])) {
            abort(403, 'Unauthorized access.');
        }

        if (request()->boolean('create') && !$this->isReadOnly()) {
            $this->openNewPr();
        }
    }

    #[Url]
    public $search = '';
    public string $officeFilter = 'all';
    public bool $isCreatingPr = false;
    public ?string $successMessage = null;

    // Lifecycle Notice Modals (Postponement, Stage-Gated Cancellation & PO/JO Reservation)
    public bool $showPostponeModal = false;
    public bool $showCancelLifecycleModal = false;
    public bool $showReserveOrderModal = false;
    public string $reservePreviewNumber = '';
    public string $reserveOrderType = 'PO';
    public ?string $lifecycleFolderId = null;
    public array $postponeEventDates = [];
    public string $lifecycleReason = '';
    public $lifecycleFile = null;
    public ?string $errorMessage = null;

    // Action and dialog state
    public ?string $editingFolderId = null;
    public ?string $confirmingDeleteId = null;
    public ?string $viewingHistoryFolderId = null;
    public ?string $viewingFolderId = null;

    /** Office Heads are read-only: they can view PRs but not create/edit/submit/delete. */
    public function isReadOnly(): bool
    {
        // Only Office Head (without Admin / creator roles) is read-only
        return auth()->user()->hasRole('Office Head')
            && !auth()->user()->hasAnyRole(['System Admin', 'Procurement Officer', 'Admin Designate', 'Canvasser', 'Regional Canvasser']);
    }

    #[On('pr-created')]
    public function onPrCreated()
    {
        $this->isCreatingPr = false;
        $this->editingFolderId = null;
        $this->successMessage = "PR compiled successfully! Folder has been created/updated in the Procurement Tracker.";
        $this->errorMessage = null;
        $this->resetPage();
    }

    #[On('pr-cancelled')]
    public function onPrCancelled()
    {
        $this->isCreatingPr = false;
        $this->editingFolderId = null;
        $this->successMessage = null;
        $this->errorMessage = null;
    }

    #[On('close-pr-creation')]
    public function onClosePrCreation()
    {
        $this->isCreatingPr = false;
        $this->editingFolderId = null;
    }

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatedOfficeFilter(): void
    {
        $this->resetPage();
    }

    public function generateAndViewPdf($folderId)
    {
        $this->errorMessage = null;
        $folder = ProcurementFolder::findOrFail($folderId);
        
        if (in_array($folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'])) {
            $this->errorMessage = 'Generating or viewing PDFs for Draft or Cancelled Purchase Requests is not allowed.';
            return;
        }
        
        $this->dispatch('open-pdf', url: route('procurement.pr.pdf', $folder->id));
    }

    #[On('open-new-pr')]
    public function openNewPr()
    {
        if ($this->isReadOnly()) {
            $this->errorMessage = 'You have read-only access. Contact the Admin Designate to create a PR.';
            return;
        }

        if (!auth()->user()->hasAnyRole(['System Admin', 'Admin Designate', 'Procurement Officer', 'Canvasser', 'Regional Canvasser'])) {
            abort(403, 'Unauthorized action.');
        }

        $currentYear = \App\Models\BudgetYear::where('status', 'OPEN')->value('fiscal_year') ?? now()->year;
        $appGateCleared = AppHeader::where('fiscal_year', $currentYear)
            ->where('is_approved', true)
            ->exists();
        if (!$appGateCleared) {
            $this->errorMessage = "PR Creation Suspended: The Annual Procurement Plan (APP) for fiscal year {$currentYear} has not been uploaded or approved by the Admin Head.";
            return;
        }

        $this->editingFolderId = null;
        $this->isCreatingPr = true;
        $this->dispatch('open-pr-creation');
    }

    public function editPr($id)
    {
        if ($this->isReadOnly()) {
            $this->errorMessage = 'You have read-only access and cannot edit PRs.';
            return;
        }

        if (!auth()->user()->hasAnyRole(['System Admin', 'Admin Designate', 'Procurement Officer', 'Canvasser', 'Regional Canvasser'])) {
            abort(403, 'Unauthorized action.');
        }

        $folder = ProcurementFolder::findOrFail($id);
        if ($folder->status === 'CANCELLED' || $folder->status === 'CANCELLED_BY_USER') {
            abort(403, 'Access Denied: This Purchase Request has been permanently archived and cannot be modified.');
        }

        $currentYear = \App\Models\BudgetYear::where('status', 'OPEN')->value('fiscal_year') ?? now()->year;
        $appGateCleared = AppHeader::where('fiscal_year', $currentYear)
            ->where('is_approved', true)
            ->exists();
        if (!$appGateCleared) {
            $this->errorMessage = "PR Editing Suspended: The Annual Procurement Plan (APP) for fiscal year {$currentYear} has not been approved.";
            return;
        }

        $this->errorMessage = null;
        $this->successMessage = null;
        $this->editingFolderId = $id;
        $this->isCreatingPr = true;
        
        $this->dispatch('open-pr-creation', folderId: $id);
    }

    public function submitForApproval($id)
    {
        if ($this->isReadOnly()) {
            abort(403, 'Unauthorized action.');
        }

        $folder = ProcurementFolder::findOrFail($id);
        $user = auth()->user();
        if (!$user->hasRole('System Admin') && $folder->requested_by_id !== $user->employee_id) {
            abort(403, 'Unauthorized action.');
        }

        $actor = $user->employee;
        if (!$actor) {
            $this->errorMessage = "System error: Your account is not linked to an Employee record. Please contact the administrator.";
            return;
        }

        if (!$folder->recommended_by_id) {
            $this->errorMessage = 'Cannot submit: No Recommending Officer is assigned to this Purchase Request.';
            return;
        }

        DB::transaction(function () use ($folder, $actor) {
            $hasRejection = $folder->logs()->where('action', 'REJECTED')->exists();
            $recommenderName = $folder->recommendedBy?->fullname ?? 'Recommending Officer';

            $folder->update([
                'status' => 'CREATOR_SIGNED',
                'requested_signed_at' => now(),
                'recommended_signed_at' => null,
            ]);

            if ($folder->pr_number) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete("pr/{$folder->pr_number}.pdf");
            }

            \App\Models\ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => $hasRejection ? 'RESUBMITTED' : 'SIGNED_BY_CREATOR',
                'actor_id' => $actor->id,
                'remarks' => ($hasRejection ? 'PR re-signed' : 'PR signed')
                    . " by PR Creator. Ready to forward to Recommending Officer ({$recommenderName}) via Transmittal.",
            ]);
        });

        // Regenerate PDFs with end-user signature stamp
        \App\Jobs\GenerateProcurementDocumentsJob::dispatchSync($folder->fresh());

        $this->successMessage = 'Purchase Request signed! Go to Transmittals → Forward Documents to create a Transmittal Slip (print 2 copies) and forward it.';
    }

    public function cancelSubmission($id)
    {
        if ($this->isReadOnly()) {
            abort(403, 'Unauthorized action.');
        }

        $folder = ProcurementFolder::findOrFail($id);
        $user = auth()->user();
        if (!$user->hasRole('System Admin') && $folder->requested_by_id !== $user->employee_id) {
            abort(403, 'Unauthorized action.');
        }

        if (!($folder->status === 'ROUTING' && is_null($folder->recommended_signed_at)) && $folder->status !== 'SUBMITTED_TO_GSU') {
            $this->errorMessage = "Only submitted PRs that have not been signed or verified yet can be cancelled.";
            return;
        }

        $folder->cancelAndPurge('CANCELLED_BY_USER');

        \App\Models\ProcurementLog::create([
            'procurement_folder_id' => $folder->id,
            'action' => 'REJECTED',
            'actor_id' => auth()->user()->employee_id,
            'remarks' => 'Submission cancelled by requester.',
        ]);

        $this->successMessage = "Submission cancelled. PR cancelled and deleted from disk.";
    }

    public function confirmDelete($id)
    {
        if ($this->isReadOnly()) {
            abort(403, 'Unauthorized action.');
        }

        $folder = ProcurementFolder::findOrFail($id);
        $user = auth()->user();
        if (!$user->hasRole('System Admin') && $folder->requested_by_id !== $user->employee_id) {
            abort(403, 'Unauthorized action.');
        }
        $this->confirmingDeleteId = $id;
    }

    public function deletePr(?string $id = null)
    {
        if ($this->isReadOnly()) {
            abort(403, 'Unauthorized action.');
        }

        $targetId = $id ?? $this->confirmingDeleteId;
        if (!$targetId) {
            return;
        }

        $folder = ProcurementFolder::findOrFail($targetId);
        $user = auth()->user();
        if (!$user->hasRole('System Admin') && $folder->requested_by_id !== $user->employee_id) {
            abort(403, 'Unauthorized action.');
        }

        DB::transaction(function () use ($folder, $targetId) {
            \App\Models\CobItemDistribution::whereHas('prItem', function($q) use ($targetId) {
                $q->where('pr_items.folder_id', $targetId);
            })->update([
                'pr_item_id' => null,
                'procured_quantity' => 0,
            ]);

            $folder->cancelAndPurge('CANCELLED_BY_USER');
        });

        $this->successMessage = "PR has been cancelled and distributions released.";
        $this->confirmingDeleteId = null;
    }

    public function viewHistory($id)
    {
        $this->viewingHistoryFolderId = $id;
    }

    public function closeHistory()
    {
        $this->viewingHistoryFolderId = null;
    }

    public function viewDetails($id)
    {
        $this->viewingFolderId = $id;
    }

    public function closeDetails()
    {
        $this->viewingFolderId = null;
    }

    public function openPostponeModal(string $folderId): void
    {
        $folder = ProcurementFolder::findOrFail($folderId);
        $this->resetValidation();
        $this->lifecycleFolderId = $folder->id;
        $this->postponeEventDates = $folder->resolved_event_dates;
        $this->lifecycleReason = '';
        $this->lifecycleFile = null;
        $this->showCancelLifecycleModal = false;
        $this->showPostponeModal = true;
    }

    public function openCancelLifecycleModal(string $folderId): void
    {
        $folder = ProcurementFolder::findOrFail($folderId);
        $this->resetValidation();
        $this->lifecycleFolderId = $folder->id;
        $this->lifecycleReason = '';
        $this->lifecycleFile = null;
        $this->showPostponeModal = false;
        $this->showCancelLifecycleModal = true;
    }

    public function closeLifecycleModals(): void
    {
        $this->showPostponeModal = false;
        $this->showCancelLifecycleModal = false;
        $this->showReserveOrderModal = false;
        $this->reservePreviewNumber = '';
        $this->lifecycleFolderId = null;
        $this->postponeEventDates = [];
        $this->lifecycleReason = '';
        $this->lifecycleFile = null;
        $this->resetValidation();
    }

    public function openReserveOrderModal(string $folderId): void
    {
        if (!auth()->user()->hasAnyRole(['System Admin', 'Procurement Officer'])) {
            abort(403, 'Only the Procurement Officer or System Admin can reserve PO/JO numbers.');
        }

        $folder = ProcurementFolder::with('purchaseOrders')->findOrFail($folderId);
        $this->resetValidation();
        $this->lifecycleFolderId = $folder->id;
        $this->reserveOrderType = $folder->order_document_type;
        $this->reservePreviewNumber = \App\Models\PurchaseOrder::generateNextOrderNumber($this->reserveOrderType);
        $this->lifecycleReason = $folder->is_event && $folder->event_start_date
            ? 'Imminent event on ' . $folder->event_start_date->format('M d, Y') . ' — reserving ' . $this->reserveOrderType . ' number ahead of formal approval/issuance.'
            : '';
        $this->showPostponeModal = false;
        $this->showCancelLifecycleModal = false;
        $this->showReserveOrderModal = true;
    }

    public function submitReserveOrder(\App\Services\DocumentLifecycleService $service): void
    {
        $this->validate([
            'lifecycleReason' => 'required|string|max:1000',
        ], [
            'lifecycleReason.required' => 'Please enter a brief justification for reserving this PO/JO number.',
        ]);

        try {
            $folder = ProcurementFolder::findOrFail($this->lifecycleFolderId);
            $po = $service->reserveOrderNumber($folder, auth()->user(), $this->lifecycleReason, $this->reserveOrderType);
            $this->closeLifecycleModals();
            $this->successMessage = "{$po->order_type} Number {$po->po_number} reserved and locked for this PR. Subsequent PO/JO generations will skip this number until formal issuance.";
        } catch (\Throwable $e) {
            $this->addError('lifecycleReason', $e->getMessage());
        }
    }

    public function submitPostponement(\App\Services\DocumentLifecycleService $service): void
    {
        $this->validate([
            'postponeEventDates' => 'required|array|min:1',
            'postponeEventDates.*' => 'required|date',
            'lifecycleReason' => 'required|string|max:1000',
            'lifecycleFile' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'postponeEventDates.required' => 'Please select at least one new event date.',
            'lifecycleReason.required' => 'Please enter the reason for postponing the event.',
        ]);

        try {
            $folder = ProcurementFolder::findOrFail($this->lifecycleFolderId);
            $result = $service->postponeEvent($folder, auth()->user(), $this->postponeEventDates, $this->lifecycleReason, $this->lifecycleFile);
            $this->closeLifecycleModals();
            $this->successMessage = 'Event rescheduled and official Notice of Postponement generated (for End-User & Head of Office signatures).';
            $this->dispatch('open-pdf', url: route('admin.file-stream', $result['notice_attachment']->id));
        } catch (\Throwable $e) {
            $this->addError('lifecycleReason', $e->getMessage());
        }
    }

    public function submitCancellation(\App\Services\DocumentLifecycleService $service): void
    {
        $this->validate([
            'lifecycleReason' => 'required|string|max:1000',
            'lifecycleFile' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'lifecycleReason.required' => 'Please enter the reason for cancellation.',
        ]);

        try {
            $folder = ProcurementFolder::findOrFail($this->lifecycleFolderId);
            $result = $service->requestCancellation($folder, auth()->user(), $this->lifecycleReason, $this->lifecycleFile);
            $this->closeLifecycleModals();
            $this->successMessage = 'Cancellation requested (Pending Confirmation). Print the generated Request for Cancellation for signatures; budget stays reserved until GSU confirms.';
            $this->dispatch('open-pdf', url: route('admin.file-stream', $result['notice_attachment']->id));
        } catch (\Throwable $e) {
            $this->addError('lifecycleReason', $e->getMessage());
        }
    }

    public function withdrawCancellation(string $folderId, \App\Services\DocumentLifecycleService $service): void
    {
        try {
            $folder = ProcurementFolder::findOrFail($folderId);
            $restored = $service->withdrawCancellationRequest($folder, auth()->user());
            $this->successMessage = "Cancellation request withdrawn. PR restored to {$restored->status_label}.";
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function cloneCancelledPr(string $folderId, \App\Services\DocumentLifecycleService $service): void
    {
        try {
            $folder = ProcurementFolder::findOrFail($folderId);
            $cloned = $service->cloneAsNewPr($folder, auth()->user());
            $this->successMessage = "Cloned as new Draft PR ({$cloned->tracking_number}). You can now review, edit, and submit it.";
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function recallForEdit(string $folderId, \App\Services\DocumentLifecycleService $service): void
    {
        try {
            $folder = ProcurementFolder::findOrFail($folderId);
            $service->recallForEdit($folder, auth()->user());
            $this->editPr($folder->id);
            $this->successMessage = 'PR recalled to Draft. You may now edit and re-sign it.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    #[\Livewire\Attributes\Computed]
    public function viewingFolder()
    {
        return $this->viewingFolderId ? \App\Models\ProcurementFolder::with(['prItems.appLineItem', 'attachments', 'revisions.actor', 'revisions.noticeAttachment'])->find($this->viewingFolderId) : null;
    }

    #[On('app-status-updated')]
    public function onAppStatusUpdated()
    {
        // Force refresh state on APP updates
    }

    public function with(): array
    {
        $user = auth()->user();
        $employee = $user->employee;
        $employeeId = $employee?->id;
        $isAdmin = $user->hasRole('System Admin');
        $isOfficeHead = $user->hasRole('Office Head') && !$isAdmin;

        $isProcurementOfficer = $user->hasRole('Procurement Officer');
        $canFilterOffices = $user->canViewAllOfficesInPrTracker();
        $showEndUserColumn = $user->isOfficerViewer();

        $query = ProcurementFolder::with(['purchaseOrder', 'purchaseOrders', 'prItems', 'currentSignatory', 'requestedBy', 'creator.employee', 'office', 'transmittals'])
            ->withCount('quotations');

        // Enforce strict PR Tracker Scoping: ONLY Admin and Regional Canvasser can view all offices
        if ($canFilterOffices) {
            if ($this->officeFilter !== 'all' && $this->officeFilter !== '') {
                $query->where('office_id', (int) $this->officeFilter);
            }
        } else {
            // Non-admin / non-Regional-Canvasser users see strictly PRs from their same office (or created/requested by them if no office_id)
            $query->where(function ($q) use ($user, $employeeId, $employee) {
                if ($user->office_id) {
                    $q->where('office_id', $user->office_id);
                } else {
                    $q->where('created_by_id', $user->id);
                    if ($employeeId) {
                        $q->orWhere('requested_by_id', $employeeId);
                    }
                }
                if ($employee?->office_division && !$user->office_id) {
                    $q->orWhere('requesting_unit', $employee->office_division);
                }
            });
        }

        // Apply Search Filter
        if ($this->search) {
            $query->where(function($q) {
                $q->where(DB::raw('LOWER(pr_number)'), 'like', '%' . strtolower($this->search) . '%')
                  ->orWhere(DB::raw('LOWER(overall_purpose)'), 'like', '%' . strtolower($this->search) . '%')
                  ->orWhere(DB::raw('LOWER(project_title)'), 'like', '%' . strtolower($this->search) . '%')
                  ->orWhere(DB::raw('LOWER(requesting_unit)'), 'like', '%' . strtolower($this->search) . '%');

                // System Security Code lookup
                $cleanSearch = strtoupper(str_replace('TRK-', '', trim($this->search)));
                if (ctype_xdigit($cleanSearch) && strlen($cleanSearch) === 12) {
                    $matchingId = \App\Models\ProcurementFolder::select('id')
                        ->get()
                        ->first(fn($f) => strtoupper(substr(md5($f->id), 0, 12)) === $cleanSearch)
                        ?->id;
                    if ($matchingId) {
                        $q->orWhere('id', $matchingId);
                    }
                }
            });
        }

        $folders = $query->orderBy('created_at', 'desc')->paginate(10);

        // KPI counts matching the exact PR tracker office scope
        if ($canFilterOffices) {
            $baseScope = ProcurementFolder::query();
            if ($this->officeFilter !== 'all' && $this->officeFilter !== '') {
                $baseScope->where('office_id', (int) $this->officeFilter);
            }
        } else {
            $baseScope = ProcurementFolder::where(function ($q) use ($user, $employeeId, $employee) {
                if ($user->office_id) {
                    $q->where('office_id', $user->office_id);
                } else {
                    $q->where('created_by_id', $user->id);
                    if ($employeeId) {
                        $q->orWhere('requested_by_id', $employeeId);
                    }
                    if ($employee?->office_division) {
                        $q->orWhere('requesting_unit', $employee->office_division);
                    }
                }
            });
        }
        $totalActive = (clone $baseScope)->whereNotIn('status', ['PO_RELEASED'])->count();
        $totalPending = (clone $baseScope)->where('status', 'DRAFT')->count();

        // APP gate check
        $currentYear = \App\Models\BudgetYear::where('status', 'OPEN')->value('fiscal_year') ?? now()->year;
        $appGateCleared = AppHeader::where('fiscal_year', $currentYear)
            ->where('is_approved', true)
            ->exists();

        return [
            'folders'           => $folders,
            'totalActive'       => $totalActive,
            'totalPending'      => $totalPending,
            'appGateCleared'    => $appGateCleared,
            'currentYear'       => $currentYear,
            'isReadOnly'        => $this->isReadOnly(),
            'canFilterOffices'  => $canFilterOffices,
            'showEndUserColumn' => $showEndUserColumn,
            'offices'           => $canFilterOffices ? \App\Models\Office::orderBy('name')->get(['id', 'name', 'acronym']) : collect(),
        ];
    }
}; ?>

<div>
    @section('header_title', $isCreatingPr ? 'Create Purchase Request' : 'Procurement Portal')

    @push('header_actions')
        @if($isCreatingPr)
            <x-primary-button variant="secondary" icon="arrow_back" wire:click="$set('isCreatingPr', false)">Back to Registry</x-primary-button>
        @elseif($isReadOnly)
            <span class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-[#fff9c4]/80 border border-[#fbc02d]/30 text-[#f57f17] rounded-xl text-xs font-bold uppercase tracking-wider shadow-sm">
                <x-icon name="visibility" class="text-[14px]" />
                Read-Only View
            </span>
        @endif
    @endpush

    <div class="p-container-padding bg-background flex flex-col gap-6"
         x-on:open-pdf.window="window.open($event.detail.url, '_blank')">

        {{-- PR Registry Workspace --}}
        <div class="flex flex-col gap-6">

            @include('livewire.procurement.partials.pr-portal-header')

            @include('livewire.procurement.partials.pr-registry-table')

        </div>
    </div>

        @include('livewire.procurement.partials.pr-compiler-modal')
        @include('livewire.procurement.partials.audit-trail-modal')
        @include('livewire.procurement.partials.lifecycle-action-modals')
        @include('livewire.procurement.partials.folder-details-modal')

</div>
