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
        if (!auth()->user()->hasAnyRole(['System Admin', 'Procurement Officer'])) {
            abort(403, 'Unauthorized access.');
        }

        if (!in_array($this->activeTab, ['registry', 'triage', 'canvassing'], true)) {
            $this->activeTab = 'registry';
        }
    }

    #[Url]
    public $search = '';
    public string $officeFilter = 'all';
    public string $requestTypeFilter = 'all';
    public string $originGroupFilter = 'all';
    public bool $imminentOnly = false;
    public bool $isCreatingPr = false;
    public ?string $successMessage = null;
    public ?string $errorMessage = null;

    // Lifecycle Notice Modals (Postponement, Stage-Gated Cancellation, Supplier PO Refusal & PO/JO Reservation)
    public bool $showPostponeModal = false;
    public bool $showCancelLifecycleModal = false;
    public bool $showSupplierRefusalModal = false;
    public bool $showReturnRevisionModal = false;
    public bool $showReserveOrderModal = false;
    public string $reservePreviewNumber = '';
    public string $reserveOrderType = 'PO';
    public string $reservePoDate = '';
    public ?string $reserveEventDateHint = null;
    public ?string $lifecycleFolderId = null;
    public array $postponeEventDates = [];
    public string $lifecycleReason = '';
    public $lifecycleFile = null;
    public string $refusalPoId = '';
    public string $refusalNextAction = 'AWARD_SECOND_LOWEST';
    public array $refusalPoOptions = [];

    // Action and dialog state
    public ?string $editingFolderId = null;
    public ?string $confirmingDeleteId = null;
    public ?string $viewingHistoryFolderId = null;
    public ?string $viewingFolderId = null;

    // Approver/Recommender: inline revision overlay inside the drawer
    public ?string $inlineRevisionFolderId = null;
    public string $inlineRevisionRemarks = '';

    // PO / JO Creation Wizard State
    public bool $isCreatingPoJo = false;
    public ?string $poJoFolderId = null;
    public ?string $poJoInitialSupplierId = null;

    // Approved PRs & Canvassing bulk forwarding selection
    public array $selectedCanvassFolders = [];

    // Approver/Recommender: which drawer row is expanded
    public ?string $expandedDrawerId = null;

    // GSU Desk Active Tab
    #[Url(as: 'tab')]
    public string $activeTab = 'registry';

    #[On('po-created')]
    public function onPoCreated(?string $message = null, ?string $url = null): void
    {
        $this->isCreatingPoJo = false;
        $this->poJoFolderId = null;
        $this->poJoInitialSupplierId = null;
        $this->successMessage = $message ?: 'Purchase / Job Order generated successfully.';
        $this->errorMessage = null;
        $this->resetPage();
        if ($url) {
            $this->dispatch('open-pdf', url: $url);
        }
    }

    #[On('po-cancelled')]
    public function onPoCancelled(): void
    {
        $this->isCreatingPoJo = false;
        $this->poJoFolderId = null;
        $this->poJoInitialSupplierId = null;
    }

    #[On('pr-created')]
    public function onPrCreated()
    {
        $this->isCreatingPr = false;
        $this->editingFolderId = null;
        $this->successMessage = "Purchase Request saved successfully.";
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

    public function updatedImminentOnly(): void
    {
        $this->resetPage();
    }

    public function updatedOfficeFilter(): void
    {
        $this->resetPage();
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

    public function generateAndViewPdf($folderId)
    {
        $this->errorMessage = null;
        $folder = ProcurementFolder::findOrFail($folderId);
        
        if (in_array($folder->status, ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'])) {
            $this->errorMessage = 'Generating or viewing PDFs for Draft or Cancelled Purchase Requests is not allowed.';
            return;
        }
        
        // Dispatch browser event to open new tab directly
        $this->dispatch('open-pdf', url: route('procurement.pr.pdf', $folder->id));
    }

    #[On('open-new-pr')]
    public function openNewPr()
    {
        if (!auth()->user()->hasAnyRole(['System Admin', 'Procurement Officer', 'Admin Designate', 'Office Head'])) {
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
        // Note: no dispatch('open-pr-creation') — the :key prop on the sub-component
        // forces a fresh mount automatically when isCreatingPr flips to true.
    }

    public function editPr($id)
    {
        if (!auth()->user()->hasAnyRole(['System Admin', 'Procurement Officer', 'Admin Designate', 'Office Head'])) {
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
        // Note: no dispatch needed — the :key prop on the sub-component handles re-mount.
    }

    public function submitForApproval($id)
    {
        if (auth()->user()->hasAnyRole(['MSD Head', 'Admin Head'])) {
            abort(403, 'Unauthorized action.');
        }
        $folder = ProcurementFolder::findOrFail($id);

        $actor = auth()->user()->employee;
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
                'remarks' => 'Purchase Request signed by PR Creator. Ready to forward to Recommending Officer via Transmittal.',
            ]);
        });

        $this->successMessage = 'Purchase Request signed! Go to Transmittals → Forward Documents to create a Transmittal Slip (print 2 copies) and forward it.';
    }


    public function confirmDelete($id)
    {
        $this->confirmingDeleteId = $id;
    }

    public function deletePr(?string $id = null)
    {
        $targetId = $id ?? $this->confirmingDeleteId;
        if (!$targetId) {
            return;
        }

        $folder = ProcurementFolder::findOrFail($targetId);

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

    public function checkIsPossibleDuplicate($folder)
    {
        foreach ($folder->prItems as $item) {
            $duplicateExists = DB::table('procurement_folders')
                ->join('pr_items', 'procurement_folders.id', '=', 'pr_items.folder_id')
                ->where('procurement_folders.id', '!=', $folder->id)
                ->where('procurement_folders.office_id', $folder->office_id)
                ->where('pr_items.app_line_item_id', $item->app_line_item_id)
                ->where('pr_items.total_qty', $item->total_qty)
                ->whereIn('procurement_folders.status', ['SUBMITTED_TO_GSU', 'ROUTING', 'APPROVED'])
                ->where('procurement_folders.created_at', '>=', now()->subDays(30))
                ->exists();

            if ($duplicateExists) return true;
        }
        return false;
    }

    public function toggleDrawer($id)
    {
        $this->expandedDrawerId = ($this->expandedDrawerId === $id) ? null : $id;
        $this->inlineRevisionFolderId = null;
        $this->inlineRevisionRemarks = '';
    }

    public function startInlineRevision($folderId)
    {
        $this->inlineRevisionFolderId = $folderId;
        $this->inlineRevisionRemarks = '';
    }

    public function cancelInlineRevision()
    {
        $this->inlineRevisionFolderId = null;
        $this->inlineRevisionRemarks = '';
    }

    public function submitInlineRevision()
    {
        $this->validate([
            'inlineRevisionRemarks' => 'required|string|max:1000',
        ], [], ['inlineRevisionRemarks' => 'Revision Remarks']);

        $folder = ProcurementFolder::findOrFail($this->inlineRevisionFolderId);

        $actor = auth()->user()->employee;
        if (!$actor) {
            $this->errorMessage = "System error: Your account is not linked to an Employee record. Please contact the administrator.";
            return;
        }

        DB::transaction(function () use ($folder, $actor) {
            $folder->update([
                'status' => 'DRAFT',
                'recommended_signed_at' => null,
                'approved_signed_at' => null,
            ]);

            if ($folder->pr_number) {
                \Illuminate\Support\Facades\Storage::disk('public')->delete("pr/{$folder->pr_number}.pdf");
            }

            \App\Models\ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'REJECTED',
                'actor_id' => $actor->id,
                'remarks' => $this->inlineRevisionRemarks,
            ]);
        });

        $this->successMessage = "PR has been returned to DRAFT with your revision remarks.";
        $this->inlineRevisionFolderId = null;
        $this->inlineRevisionRemarks = '';
        $this->expandedDrawerId = null;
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

    public function markAwaitingRfqs(string $folderId): void
    {
        $this->errorMessage = null;
        $folder = ProcurementFolder::with(['office.parent', 'quotations'])->findOrFail($folderId);

        if (!$folder->isFromLhio()) {
            $this->errorMessage = 'Only LHIO Purchase Requests can be set to Awaiting RFQs. Regional Office PRs should be forwarded directly to the Regional Canvasser.';
            return;
        }

        if ($folder->quotations->count() >= 3) {
            $this->errorMessage = 'This LHIO PR already has at least 3 RFQs recorded and can be forwarded to the Regional Canvasser for AOC creation.';
            return;
        }

        $actor = auth()->user()->employee;
        DB::transaction(function () use ($folder, $actor): void {
            $folder->update([
                'status' => 'AWAITING_RFQS',
                'rfq_status' => 'AWAITING_RFQS',
            ]);

            \App\Models\ProcurementLog::create([
                'procurement_folder_id' => $folder->id,
                'action' => 'AWAITING_RFQS',
                'actor_id' => $actor?->id,
                'remarks' => 'Procurement Officer checked approved LHIO PR: awaiting physical supplier-signed RFQs (at least 3 quotes required).',
            ]);
        });

        $this->successMessage = "PR " . ($folder->pr_number ?: $folder->tracking_number) . " set to Awaiting RFQs.";
        $this->dispatch('sidebar-badges-updated');
    }

    public function openPoJoModal(string $folderId, ?string $supplierId = null): void
    {
        $this->errorMessage = null;
        if (!auth()->user()->hasRole('Procurement Officer')) {
            abort(403, 'Only the Procurement Officer can create or edit a Purchase Order or Job Order.');
        }

        $folder = ProcurementFolder::with(['purchaseOrders', 'quotations.items', 'quotations.supplier', 'prItems'])->findOrFail($folderId);

        if (!$folder->requiresPoJo()) {
            $this->errorMessage = 'This request type does not require a Purchase Order or Job Order.';
            return;
        }

        if (!in_array($folder->status, ['AWARDED', 'PO_RELEASED'], true)) {
            $this->errorMessage = 'PO/JO can only be generated after the Abstract of Canvass is approved and returned to Procurement.';
            return;
        }

        if (!$folder->isPhilgepsAwardReadyForOrder()) {
            $this->errorMessage = 'MPhilGEPS Award Notice Required: This PR is ₱50,000.00 or above. Please record the MPhilGEPS Award Reference Number on the MPhilGEPS Monitor page before creating a PO or JO.';
            return;
        }

        $this->poJoFolderId = $folder->id;
        $this->poJoInitialSupplierId = $supplierId;
        $this->isCreatingPr = false;
        $this->isCreatingPoJo = true;
    }

    public function toggleSelectCanvassGroup(array $folderIds): void
    {
        $folderIds = array_values(array_unique(array_filter($folderIds)));
        if (empty($folderIds)) {
            return;
        }

        $allSelected = empty(array_diff($folderIds, $this->selectedCanvassFolders));
        if ($allSelected) {
            $this->selectedCanvassFolders = array_values(array_diff($this->selectedCanvassFolders, $folderIds));
        } else {
            $this->selectedCanvassFolders = array_values(array_unique(array_merge($this->selectedCanvassFolders, $folderIds)));
        }
    }

    public function bulkForwardToRegionalCanvasser(\App\Services\TransmittalService $service): void
    {
        $this->errorMessage = null;
        $actor = auth()->user()->employee;
        if (!$actor) {
            $this->errorMessage = 'Your account must be linked to an HRIS Employee record to forward PRs.';
            return;
        }

        $ids = array_values(array_unique(array_filter($this->selectedCanvassFolders)));
        if (empty($ids)) {
            $this->errorMessage = 'Select at least one Approved PR to forward to the Regional Canvasser.';
            return;
        }

        try {
            $transmittal = $service->createBulkTransmittal(
                $ids,
                'GSU_TO_REGIONAL_CANVASSER',
                $actor->id,
                'Bulk forwarded ' . count($ids) . ' Purchase Request(s) from GSU Procurement Desk to Regional Office Canvasser.'
            );

            $this->selectedCanvassFolders = [];
            $this->successMessage = "Transmittal {$transmittal->transmittal_number} created — " . count($ids) . ' PR(s) forwarded to Regional Office Canvasser.';
            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('open-pdf', url: route('procurement.transmittal.pdf', $transmittal->id));
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function forwardToRegionalCanvasser(string $folderId, \App\Services\TransmittalService $service): void
    {
        $this->errorMessage = null;
        $actor = auth()->user()->employee;
        if (!$actor) {
            $this->errorMessage = 'Your account must be linked to an HRIS Employee record to forward PRs.';
            return;
        }

        try {
            $transmittal = $service->createBulkTransmittal(
                [$folderId],
                'GSU_TO_REGIONAL_CANVASSER',
                $actor->id,
                'Forwarded approved Purchase Request from GSU Procurement Desk to Regional Office Canvasser.'
            );

            $this->successMessage = "Transmittal {$transmittal->transmittal_number} created and forwarded to Regional Office Canvasser.";
            $this->dispatch('sidebar-badges-updated');
            $this->dispatch('open-pdf', url: route('procurement.transmittal.pdf', $transmittal->id));
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    #[\Livewire\Attributes\Computed]
    public function viewingFolder()
    {
        return $this->viewingFolderId ? \App\Models\ProcurementFolder::with(['prItems.appLineItem', 'attachments', 'revisions.actor', 'revisions.noticeAttachment'])->find($this->viewingFolderId) : null;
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
        $this->showSupplierRefusalModal = false;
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
        $this->showSupplierRefusalModal = false;
        $this->showCancelLifecycleModal = true;
    }

    public function openSupplierRefusalModal(string $folderId): void
    {
        $folder = ProcurementFolder::with('purchaseOrders.supplier')->findOrFail($folderId);
        $activeOrders = $folder->purchaseOrders->filter(fn ($po) => $po->isIssued());
        if ($activeOrders->isEmpty()) {
            $this->errorMessage = 'No active PO or JO found on this PR to record a supplier refusal.';
            return;
        }

        $this->resetValidation();
        $this->lifecycleFolderId = $folder->id;
        $this->refusalPoOptions = $activeOrders->mapWithKeys(fn ($po) => [
            (string) $po->id => "{$po->po_number} — " . ($po->supplier?->name ?? 'Supplier') . ' (₱' . number_format((float) $po->total_amount, 2) . ')',
        ])->all();
        $this->refusalPoId = (string) $activeOrders->first()->id;
        $this->refusalNextAction = 'AWARD_SECOND_LOWEST';
        $this->lifecycleReason = '';
        $this->lifecycleFile = null;
        $this->showPostponeModal = false;
        $this->showCancelLifecycleModal = false;
        $this->showSupplierRefusalModal = true;
    }

    public function closeLifecycleModals(): void
    {
        $this->showPostponeModal = false;
        $this->showCancelLifecycleModal = false;
        $this->showSupplierRefusalModal = false;
        $this->showReturnRevisionModal = false;
        $this->showReserveOrderModal = false;
        $this->reservePreviewNumber = '';
        $this->reservePoDate = '';
        $this->reserveEventDateHint = null;
        $this->lifecycleFolderId = null;
        $this->postponeEventDates = [];
        $this->lifecycleReason = '';
        $this->lifecycleFile = null;
        $this->refusalPoId = '';
        $this->refusalPoOptions = [];
        $this->resetValidation();
    }

    public function updatedReservePoDate(string $value): void
    {
        if ($value !== '') {
            $this->reservePreviewNumber = \App\Models\PurchaseOrder::generateNextOrderNumber($this->reserveOrderType, $value);
        }
    }

    public function openReserveOrderModal(string $folderId): void
    {
        $folder = ProcurementFolder::with('purchaseOrders')->findOrFail($folderId);
        $this->resetValidation();
        $this->lifecycleFolderId = $folder->id;
        $this->reserveOrderType = $folder->order_document_type;
        $this->reservePoDate = now('Asia/Manila')->toDateString();
        $this->reserveEventDateHint = $folder->event_start_date
            ? $folder->event_start_date->format('M d, Y')
            : null;
        $this->reservePreviewNumber = \App\Models\PurchaseOrder::generateNextOrderNumber($this->reserveOrderType, $this->reservePoDate);
        $this->lifecycleReason = $folder->event_start_date
            ? 'Imminent event on ' . $folder->event_start_date->format('M d, Y') . ' — reserving ' . $this->reserveOrderType . ' number ahead of formal approval/issuance.'
            : '';
        $this->showPostponeModal = false;
        $this->showCancelLifecycleModal = false;
        $this->showSupplierRefusalModal = false;
        $this->showReturnRevisionModal = false;
        $this->showReserveOrderModal = true;
    }

    public function submitReserveOrder(\App\Services\DocumentLifecycleService $service): void
    {
        $this->validate([
            'reservePoDate' => 'required|date',
            'lifecycleReason' => 'required|string|max:1000',
        ], [
            'reservePoDate.required' => 'Please specify the PO/JO Date.',
            'lifecycleReason.required' => 'Please enter a brief justification for reserving this PO/JO number.',
        ]);

        try {
            $folder = ProcurementFolder::findOrFail($this->lifecycleFolderId);
            $po = $service->reserveOrderNumber($folder, auth()->user(), $this->lifecycleReason, $this->reserveOrderType, $this->reservePoDate);
            $this->closeLifecycleModals();
            $this->successMessage = "{$po->order_type} Number {$po->po_number} reserved and locked for this PR. Subsequent PO/JO generations will skip this number until formal issuance.";
        } catch (\Throwable $e) {
            $this->addError('lifecycleReason', $e->getMessage());
        }
    }

    public function openReturnForRevisionModal(string $folderId): void
    {
        $folder = ProcurementFolder::findOrFail($folderId);
        $this->resetValidation();
        $this->lifecycleFolderId = $folder->id;
        $this->lifecycleReason = '';
        $this->showPostponeModal = false;
        $this->showCancelLifecycleModal = false;
        $this->showSupplierRefusalModal = false;
        $this->showReturnRevisionModal = true;
    }

    public function submitReturnForRevision(\App\Services\DocumentLifecycleService $service): void
    {
        $this->validate([
            'lifecycleReason' => 'required|string|max:1000',
        ], [
            'lifecycleReason.required' => 'Please enter the reason for returning this PR for revision.',
        ]);

        try {
            $folder = ProcurementFolder::findOrFail($this->lifecycleFolderId);
            $service->returnForRevision($folder, auth()->user(), $this->lifecycleReason);
            $this->closeLifecycleModals();
            $this->successMessage = 'Previous PR PDF archived and PR returned to creator for revision and re-routing.';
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
            $this->successMessage = 'Cancellation requested (Pending Confirmation). Official Request for Cancellation generated for signatures.';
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
            $this->successMessage = "Cancellation request withdrawn. Restored to {$restored->status_label}.";
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function confirmFinalCancellation(string $folderId, \App\Services\DocumentLifecycleService $service): void
    {
        try {
            $folder = ProcurementFolder::findOrFail($folderId);
            $service->confirmCancellation($folder, auth()->user());
            $this->successMessage = 'Final cancellation confirmed. COB/APP budget has been released and records archived for COA audit.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function cloneCancelledPr(string $folderId, \App\Services\DocumentLifecycleService $service): void
    {
        try {
            $folder = ProcurementFolder::findOrFail($folderId);
            $cloned = $service->cloneAsNewPr($folder, auth()->user());
            $this->successMessage = "Cloned as new Draft PR ({$cloned->tracking_number}).";
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function submitSupplierRefusal(\App\Services\DocumentLifecycleService $service): void
    {
        $this->validate([
            'refusalPoId' => 'required|exists:purchase_orders,id',
            'refusalNextAction' => 'required|in:AWARD_SECOND_LOWEST,RECANVASS',
            'lifecycleReason' => 'required|string|max:1000',
            'lifecycleFile' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'refusalPoId.required' => 'Please select the unacknowledged PO/JO.',
            'lifecycleReason.required' => 'Please describe the supplier refusal reason.',
        ]);

        try {
            $folder = ProcurementFolder::findOrFail($this->lifecycleFolderId);
            $po = \App\Models\PurchaseOrder::findOrFail($this->refusalPoId);
            $result = $service->recordSupplierRefusal($folder, $po, auth()->user(), $this->lifecycleReason, $this->refusalNextAction, $this->lifecycleFile);
            $this->closeLifecycleModals();
            $this->successMessage = $result['new_status'] === 'FOR_AOC'
                ? 'PO cancelled, supplier incident logged, and 2nd lowest bidder (' . implode(', ', $result['promoted_suppliers']) . ') promoted for Amended AOC.'
                : 'PO cancelled, supplier incident logged, and PR returned to Canvassing for new RFQs.';
            $this->dispatch('open-pdf', url: route('admin.file-stream', $result['notice_attachment']->id));
        } catch (\Throwable $e) {
            $this->addError('lifecycleReason', $e->getMessage());
        }
    }

    #[On('app-status-updated')]
    public function onAppStatusUpdated()
    {
        // Force refresh state on APP updates
    }



    public function receiveInGsu(string $folderId, \App\Services\TransmittalService $transmittalService): void
    {
        $actor = auth()->user()->employee;
        if (!$actor) {
            $this->errorMessage = 'System error: Your account is not linked to an Employee record.';
            return;
        }

        $folder = ProcurementFolder::findOrFail($folderId);
        $transmittalService->receiveFolderInGsu($folder, $actor->id, auth()->id());

        $this->errorMessage = null;
        $this->successMessage = "PR {$folder->tracking_number} received in GSU and logged. You may now open and verify its attachments.";
    }

    public function with(): array
    {
        $user = auth()->user();
        $employee = $user->employee;
        $employeeId = $employee?->id;

        $isAdmin = $user->hasRole('System Admin');
        $isProcurementOfficer = $user->hasRole('Procurement Officer');

        $query = ProcurementFolder::with(['purchaseOrder', 'purchaseOrders', 'prItems', 'currentSignatory', 'requestedBy', 'creator.employee', 'office', 'transmittals'])
            ->withCount('quotations')
            ->where(function ($q) {
                $q->where(function ($numbered) {
                    $numbered->whereNotNull('pr_number')
                        ->where('pr_number', '<>', '');
                })->orWhereIn('status', ['DRAFT', 'CREATOR_SIGNED', 'RECOMMENDED_SIGNED', 'BUDGET_SIGNED', 'RETURNED_FOR_EDIT', 'RETURNED_FOR_COMPLIANCE']);
            });

        if ($this->officeFilter !== 'all' && $this->officeFilter !== '') {
            $query->where('office_id', (int) $this->officeFilter);
        }

        if ($this->imminentOnly) {
            $horizon = now('Asia/Manila')->addDays(5)->endOfDay()->toDateString();
            $query->whereNotNull('event_start_date')
                ->whereDate('event_start_date', '<=', $horizon)
                ->whereNotIn('status', ['DRAFT', 'PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED', 'CANCELLATION_PENDING', 'FOR_PAYMENT_PROCESSING'])
                ->where(function ($q) {
                    $q->whereNull('request_type')
                        ->orWhereNotIn('request_type', ['REIMBURSEMENT_PETTY_CASH', 'CASH_ADVANCE']);
                })
                ->whereDoesntHave('purchaseOrders', function ($po) {
                    $po->whereIn('status', ['RESERVED', 'ISSUED'])
                        ->whereNull('cancelled_at');
                });
        }

        // Scoping for Procurement Officers (who are not Admins)
        if (!$isAdmin && $isProcurementOfficer) {
            $query->where(function($q) use ($employeeId) {
                // 1. Can see non-draft, non-cancelled folders
                $q->whereNotIn('status', ['DRAFT', 'CANCELLED', 'CANCELLED_BY_USER'])
                  // 2. Or they can see drafts they personally created/requested
                  ->orWhere(function($sub) use ($employeeId) {
                      $sub->where('status', 'DRAFT')
                          ->where(function($orSub) use ($employeeId) {
                              $orSub->where('requested_by_id', $employeeId)
                                    ->orWhere('created_by_id', auth()->id());
                          });
                  })
                  // 3. Or they can see cancelled folders ONLY if they were once submitted to GSU
                  ->orWhere(function($sub) {
                      $sub->whereIn('status', ['CANCELLED', 'CANCELLED_BY_USER'])
                          ->whereHas('logs', function($l) {
                              $l->where('action', 'SUBMITTED');
                          });
                  });
            });
        }

        // Apply Search Filter
        if ($this->search) {
            $query->where(function($q) {
                $q->where(DB::raw('LOWER(pr_number)'), 'like', '%' . strtolower($this->search) . '%')
                  ->orWhere(DB::raw('LOWER(tracking_number)'), 'like', '%' . strtolower($this->search) . '%')
                  ->orWhere(DB::raw('LOWER(overall_purpose)'), 'like', '%' . strtolower($this->search) . '%')
                  ->orWhere(DB::raw('LOWER(requesting_unit)'), 'like', '%' . strtolower($this->search) . '%')
                  ->orWhereHas('purchaseOrder', function($sq) {
                      $sq->whereHas('supplier', function($ssq) {
                          $ssq->where(DB::raw('LOWER(name)'), 'like', '%' . strtolower($this->search) . '%');
                      });
                  });

                // Match System Security Code (TRK-...) for Paper-to-Digital validation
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

        // KPIs
        $totalActive = ProcurementFolder::whereNotIn('status', ['PO_RELEASED'])->count();
        $totalPending = ProcurementFolder::where('status', 'DRAFT')->count();

        // GSU Inbox data
        $triageQuery = ProcurementFolder::where('status', 'SUBMITTED_TO_GSU')
            ->with(['prItems.appLineItem', 'recommendedBy', 'requestedBy', 'creator.employee', 'office', 'transmittals', 'gsuReceivedBy']);
        if ($this->officeFilter !== 'all' && $this->officeFilter !== '') {
            $triageQuery->where('office_id', (int) $this->officeFilter);
        }
        $triageCount = $triageQuery->count();
        $triageFolders = $triageQuery->orderBy('created_at', 'desc')->get();

        // Post-Approval PRs grouped by Request Type & Origin (LHIO vs Regional Office)
        // Exclude Reimbursement / Petty Cash and Cash Advance (they skip RFQ/AOC and return to Creator)
        $approvedAll = ProcurementFolder::with(['office.parent', 'prItems', 'requestedBy', 'creator.employee', 'quotations.supplier', 'aocSignedBy', 'purchaseOrders', 'transmittals'])
            ->whereIn('status', ['APPROVED', 'AWAITING_RFQS', 'FOR_CANVASSING', 'FOR_AOC', 'AWARDED'])
            ->where(function ($q) {
                $q->whereNull('request_type')
                    ->orWhereNotIn('request_type', ['REIMBURSEMENT_PETTY_CASH', 'CASH_ADVANCE']);
            })
            ->orderByDesc('updated_at')
            ->get();

        $originGroupOptions = ['all' => 'All Origins'] + $approvedAll
            ->pluck('origin_group_label')
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $label) => [$label => $label])
            ->all();

        $approvedFiltered = $approvedAll->filter(function (ProcurementFolder $folder): bool {
            if ($this->requestTypeFilter !== 'all' && $this->requestTypeFilter !== '' && ($folder->request_type ?: 'STANDARD_PROCUREMENT') !== $this->requestTypeFilter) {
                return false;
            }
            if ($this->originGroupFilter !== 'all' && $this->originGroupFilter !== '' && $folder->origin_group_label !== $this->originGroupFilter) {
                return false;
            }
            if (trim((string) $this->search) !== '') {
                $term = mb_strtolower(trim((string) $this->search));
                $haystack = mb_strtolower(($folder->pr_number ?? '') . ' ' . ($folder->tracking_number ?? '') . ' ' . ($folder->overall_purpose ?? '') . ' ' . $folder->origin_group_label);
                if (!str_contains($haystack, $term)) {
                    return false;
                }
            }

            return true;
        })->values();

        $groupedApprovedFolders = $approvedFiltered
            ->groupBy(fn (ProcurementFolder $f) => $f->request_type_label)
            ->map(fn ($group) => $group->groupBy(fn (ProcurementFolder $f) => $f->origin_group_label));

        $approvedCanvassCount = $approvedAll->whereIn('status', ['APPROVED', 'AWAITING_RFQS'])->count();

        // Check if APP gate is cleared for the current year
        $currentYear = \App\Models\BudgetYear::where('status', 'OPEN')->value('fiscal_year') ?? now()->year;
        $appGateCleared = AppHeader::where('fiscal_year', $currentYear)
            ->where('is_approved', true)
            ->exists();

        $unreservedUrgentPrs = app(\App\Services\DocumentLifecycleService::class)->findUnreservedImminentEventPrs();

        return [
            'folders'                 => $folders,
            'unreservedUrgentPrs'     => $unreservedUrgentPrs,
            'totalActive'             => $totalActive,
            'totalPending'            => $totalPending,
            'totalValue'              => \App\Models\PurchaseOrder::sum('total_amount') ?? 0,
            'avgTurnaround'           => 0,
            'isApprover'              => false,
            'isAdmin'                 => $isAdmin,
            'isProcurementOfficer'    => $isProcurementOfficer,
            'isDocumentCustodian'     => false,
            'isOfficeHead'            => false,
            'approverPendingValue'    => 0,
            'triageFolders'           => $triageFolders,
            'triageCount'             => $triageCount,
            'approvedCanvassCount'    => $approvedCanvassCount,
            'groupedApprovedFolders'  => $groupedApprovedFolders,
            'originGroupOptions'      => $originGroupOptions,
            'appGateCleared'          => $appGateCleared,
            'currentYear'             => $currentYear,
            'offices'                 => \App\Models\Office::orderBy('name')->get(['id', 'name', 'acronym']),
        ];
    }
}; ?>

<div x-data="{ isCreatingPr: $wire.entangle('isCreatingPr'), isCreatingPoJo: $wire.entangle('isCreatingPoJo') }">
    @section('header_title', $isCreatingPr ? 'Create Purchase Request' : ($isCreatingPoJo ? 'Create PO / JO' : 'GSU Procurement Desk'))

    @push('header_actions')
        @if($isCreatingPr)
            <x-primary-button variant="secondary" icon="arrow_back" x-on:click="$dispatch('close-pr-creation')">Back to Registry</x-primary-button>
        @elseif($isCreatingPoJo)
            <x-primary-button variant="secondary" icon="arrow_back" wire:click="onPoCancelled">Back to Registry</x-primary-button>
        @endif
    @endpush

        <div class="p-container-padding bg-background flex flex-col gap-6" 
             x-on:open-pdf.window="window.open($event.detail.url, '_blank')"
             x-on:open-new-pr.window="$wire.openNewPr()">

            @if($isCreatingPoJo && $poJoFolderId)
                @livewire('procurement.po-jo-creation-wizard', [
                    'folderId' => $poJoFolderId,
                    'supplierId' => $poJoInitialSupplierId,
                ], key('pojo-wizard-' . $poJoFolderId . '-' . ($poJoInitialSupplierId ?? 'default')))
            @endif

            {{-- PR Registry Workspace --}}
            <div x-show="!isCreatingPr && !isCreatingPoJo"
                 x-transition:enter="transition ease-out duration-300"
                 x-transition:enter-start="opacity-0 translate-y-4"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 x-transition:leave="transition ease-in duration-200"
                 x-transition:leave-start="opacity-100 translate-y-0"
                 x-transition:leave-end="opacity-0 -translate-y-4"
                 class="flex flex-col gap-6">

            {{-- APP Warning Banner --}}
            @if(!$appGateCleared)
                <div class="flex items-start gap-4 bg-amber-50 border border-amber-200 text-amber-900 px-6 py-4 rounded-xl shadow-sm">
                    <x-icon name="warning" class="text-amber-600 text-[28px] mt-0.5" />
                    <div class="flex-1">
                        <h4 class="text-sm font-bold text-amber-950">Procurement Pipeline Suspended</h4>
                        <p class="text-xs text-amber-800 mt-1 leading-relaxed">
                            No active Annual Procurement Plan (APP) has been approved for the current fiscal year ({{ $currentYear }}). 
                            Purchase Request compilation is locked until the APP is uploaded and activated by the Admin Head.
                        </p>
                    </div>
                </div>
            @endif

            {{-- Success Banner --}}
            @if($successMessage)
                <div class="flex items-center gap-3 bg-green-50 border border-green-200 text-green-800 px-5 py-3 rounded-xl shadow-sm" x-data="{ show: true }" x-show="show">
                    <x-icon name="check_circle" class="text-green-600" />
                    <p class="text-sm font-bold flex-1">{{ $successMessage }}</p>
                    <button @click="show = false" wire:click="$set('successMessage', null)" class="p-1 hover:bg-green-100 rounded-lg">
                        <x-icon name="close" class="text-[18px]" />
                    </button>
                </div>
            @endif

            {{-- Error Banner --}}
            @if(session('error') || $errorMessage)
                <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-6 py-4 rounded-xl shadow-sm" x-data="{ show: true }" x-show="show">
                    <x-icon name="error" class="text-red-600" />
                    <p class="text-sm font-bold flex-1">{{ session('error') ?? $errorMessage }}</p>
                    <button @click="show = false" @if($errorMessage) wire:click="$set('errorMessage', null)" @endif class="p-1 hover:bg-red-100 rounded-lg">
                        <x-icon name="close" class="text-[18px]" />
                    </button>
                </div>
            @endif

            @if(isset($unreservedUrgentPrs) && $unreservedUrgentPrs->isNotEmpty())
                <div class="bg-red-50 border border-red-300 border-l-4 border-l-[#ba1a1a] rounded-xl px-5 py-3.5 shadow-sm flex flex-col gap-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2.5 text-[#ba1a1a]">
                            <x-icon name="warning" class="text-[20px] shrink-0" />
                            <div>
                                <p class="text-xs font-bold uppercase tracking-wider">
                                    {{ $unreservedUrgentPrs->count() }} PR(s) Need PO/JO Reservation (Event Past or Tomorrow)
                                </p>
                                <p class="text-[11px] text-red-900">
                                    Highlighted for urgent action — other PO/JO assignments remain unblocked so work can proceed freely.
                                </p>
                            </div>
                        </div>
                        <button type="button"
                                wire:click="$toggle('imminentOnly')"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-[11px] font-bold transition-all {{ $imminentOnly ? 'bg-[#ba1a1a] text-white border-[#ba1a1a]' : 'bg-white text-[#ba1a1a] border-red-300 hover:bg-red-100' }}">
                            <x-icon name="event" class="text-[14px]" />
                            <span>{{ $imminentOnly ? 'Showing Urgent PRs' : 'Filter Urgent PRs' }}</span>
                        </button>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @foreach($unreservedUrgentPrs->take(6) as $urgentPr)
                            <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-lg bg-white border border-red-300 text-[11px]">
                                <span class="font-mono font-bold text-[#001e40]">{{ $urgentPr->pr_number ?: $urgentPr->tracking_number }}</span>
                                <span class="font-semibold text-[#ba1a1a]">{{ $urgentPr->event_start_date?->format('M d, Y') }}</span>
                                <button type="button"
                                        wire:click="openReserveOrderModal('{{ $urgentPr->id }}')"
                                        class="px-2 py-0.5 rounded bg-[#ba1a1a] text-white hover:bg-red-800 font-bold text-[10px] transition-colors">
                                    Reserve {{ $urgentPr->order_document_type }}
                                </button>
                            </div>
                        @endforeach
                        @if($unreservedUrgentPrs->count() > 6)
                            <span class="text-[11px] font-bold text-[#ba1a1a]">+{{ $unreservedUrgentPrs->count() - 6 }} more</span>
                        @endif
                    </div>
                </div>
            @endif

            @include('livewire.procurement.partials.gsu-kpi-header')

            @include('livewire.procurement.partials.gsu-pr-table')

        </div> {{-- Close x-show="!isCreatingPr" --}}
    </div> {{-- Close p-container-padding --}}

        @include('livewire.procurement.partials.pr-compiler-modal')
        @include('livewire.procurement.partials.audit-trail-modal')
        @include('livewire.procurement.partials.lifecycle-action-modals')
        @include('livewire.procurement.partials.folder-details-modal')

</div>
