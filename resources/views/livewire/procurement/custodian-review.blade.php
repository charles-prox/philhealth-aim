<?php

use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use App\Models\PurchaseOrder;
use App\Models\SignatoryRegistry;
use App\Services\DocumentLifecycleService;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;

    public ProcurementFolder $folder;
    public int $activeTab = 0;
    public array $creatorCheckedItems = [];
    public array $svpChecklist = [];
    public string $svpCode = '';
    public string $svpCategoryName = '';
    public ?string $successMessage = null;
    public ?string $errorMessage = null;

    // Lifecycle & Revision Modals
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

    public function mount(string $folderId): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(403);
        }

        $this->reloadFolder($folderId);

        $empId = $user->employee_id;
        $isOfficer = $user->hasAnyRole([
            'System Admin',
            'Procurement Officer',
            'Regional Canvasser',
            'Canvasser',
            'CU Admin Officer',
            'Budget Officer',
            'MSD Head',
            'Regional Vice President',
            'Admin Head',
            'Auditor',
        ]) || $user->canFilterByAllOffices();

        $isOwnerOrOffice = (int) $this->folder->created_by_id === (int) $user->id
            || ($user->office_id && (int) $this->folder->office_id === (int) $user->office_id)
            || ($empId && in_array((int) $empId, array_filter([
                (int) $this->folder->requested_by_id,
                (int) $this->folder->recommended_by_id,
                (int) $this->folder->approved_by_id,
            ]), true));

        if (!$isOfficer && !$isOwnerOrOffice) {
            abort(403, 'Unauthorized access to this Purchase Request view.');
        }

        // Heal missing system compliance PDFs if items exist
        if ($this->folder->prItems->isNotEmpty() && !$this->folder->attachments->contains('attachment_type', 'SYSTEM_PR')) {
            \App\Jobs\GenerateProcurementDocumentsJob::dispatchSync($this->folder);
            $this->reloadFolder($folderId);
        }

        $sortedAttachments = $this->sortedAttachments();
        foreach ($sortedAttachments as $index => $attach) {
            if ($attach->attachment_type === 'SYSTEM_PR') {
                $this->activeTab = $index;
                break;
            }
        }

        $this->svpChecklist = $this->folder->svp_checklist;
        $this->svpCode = $this->folder->svp_code ?? 'SVP';
        $this->svpCategoryName = $this->folder->procurement_category ?: 'Small Value Procurement';
        $this->creatorCheckedItems = is_array($this->folder->creator_checklist) ? $this->folder->creator_checklist : [];
    }

    protected function reloadFolder(?string $folderId = null): void
    {
        $id = $folderId ?: $this->folder->id;
        $this->folder = ProcurementFolder::with([
            'attachments',
            'prItems.appLineItem',
            'logs.actor',
            'revisions.actor',
            'revisions.noticeAttachment',
            'requestedBy',
            'recommendedBy',
            'approvedBy',
            'office.parent',
            'creator.employee',
            'purchaseOrders.supplier',
            'quotations',
            'transmittals',
        ])->withCount('quotations')->findOrFail($id);
    }

    public function sortedAttachments()
    {
        $hideSystemRfq = !in_array($this->folder->status, ['DRAFT', 'RETURNED_FOR_EDIT', 'RETURNED_FOR_COMPLIANCE'], true);

        return $this->folder->attachments
            ->reject(fn ($a) => $hideSystemRfq && $a->attachment_type === 'SYSTEM_RFQ')
            ->sortBy(function ($attach) {
                return match ($attach->attachment_type) {
                    'SYSTEM_PR' => 1,
                    'SYSTEM_COVER_LETTER' => 2,
                    'SYSTEM_ABC' => 3,
                    'SYSTEM_AOC' => 4,
                    'SYSTEM_PO', 'SYSTEM_JO' => 5,
                    'SYSTEM_APR' => 6,
                    'SYSTEM_RFQ' => 7,
                    'RFQ_SCAN' => 8,
                    default => 9,
                };
            })
            ->values();
    }

    public function updatedCreatorCheckedItems(): void
    {
        $validKeys = collect($this->svpChecklist)->pluck('key')->all();
        $clean = array_values(array_intersect($this->creatorCheckedItems, $validKeys));
        $this->creatorCheckedItems = $clean;
        $this->folder->update(['creator_checklist' => $clean]);
    }

    public function getRequiredChecklistCountProperty(): int
    {
        return collect($this->svpChecklist)->where('required', true)->count();
    }

    public function getCheckedRequiredCountProperty(): int
    {
        return collect($this->svpChecklist)
            ->filter(fn ($item) => !empty($item['required']) && in_array($item['key'], $this->creatorCheckedItems, true))
            ->count();
    }

    public function submitToGsu()
    {
        $actor = auth()->user()->employee;
        if (!$actor) {
            session()->flash('error', 'System error: Your account is not linked to an Employee record.');
            return;
        }

        if (!$this->folder->recommended_by_id) {
            session()->flash('error', 'Cannot submit: No Recommending Officer is assigned to this Purchase Request.');
            return;
        }

        DB::transaction(function () use ($actor) {
            $hasRejection = $this->folder->logs()->where('action', 'REJECTED')->exists();
            $recommenderName = $this->folder->recommendedBy?->fullname ?? 'Recommending Officer';

            $this->folder->update([
                'status' => 'CREATOR_SIGNED',
                'requested_signed_at' => now(),
                'recommended_signed_at' => null,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $this->folder->id,
                'action' => $hasRejection ? 'RESUBMITTED' : 'SIGNED_BY_CREATOR',
                'actor_id' => $actor->id,
                'remarks' => ($hasRejection ? 'PR re-signed' : 'PR signed')
                    . " by PR Creator. Ready to forward to Recommending Officer ({$recommenderName}) via Transmittal.",
            ]);
        });

        $freshFolder = $this->folder->fresh();
        \App\Jobs\GenerateProcurementDocumentsJob::dispatchSync($freshFolder);
        app(\App\Services\TransmittalService::class)->notifyReadyToForward($freshFolder);
        $this->dispatch('sidebar-badges-updated');

        session()->flash('status', 'Purchase Request signed! Select it below to create a Transmittal Slip (print 2 copies) and forward it to the Recommending Officer.');

        return $this->redirectRoute('transmittals.index', ['tab' => 'forward'], navigate: true);
    }

    public function updatedReservePoDate(string $value): void
    {
        if ($value !== '') {
            $this->reservePreviewNumber = PurchaseOrder::generateNextOrderNumber($this->reserveOrderType, $value);
        }
    }

    public function openReserveOrderModal(string $folderId): void
    {
        if (!auth()->user()->hasAnyRole(['System Admin', 'Procurement Officer'])) {
            abort(403, 'Only the Procurement Officer or System Admin can reserve PO/JO numbers.');
        }

        $this->reloadFolder($folderId);
        $this->resetValidation();
        $this->lifecycleFolderId = $this->folder->id;
        $this->reserveOrderType = $this->folder->order_document_type;
        $this->reservePoDate = now('Asia/Manila')->toDateString();
        $this->reserveEventDateHint = $this->folder->event_start_date?->format('M d, Y');
        $this->reservePreviewNumber = PurchaseOrder::generateNextOrderNumber($this->reserveOrderType, $this->reservePoDate);
        $this->lifecycleReason = $this->folder->event_start_date
            ? 'Imminent event on ' . $this->folder->event_start_date->format('M d, Y') . ' — reserving ' . $this->reserveOrderType . ' number ahead of formal approval/issuance.'
            : '';
        $this->showPostponeModal = false;
        $this->showCancelLifecycleModal = false;
        $this->showSupplierRefusalModal = false;
        $this->showReturnRevisionModal = false;
        $this->showReserveOrderModal = true;
    }

    public function submitReserveOrder(DocumentLifecycleService $service): void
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
            $this->reloadFolder($folder->id);
            $this->successMessage = "{$po->order_type} Number {$po->po_number} reserved and locked for this PR.";
        } catch (\Throwable $e) {
            $this->addError('lifecycleReason', $e->getMessage());
        }
    }

    public function openPostponeModal(string $folderId): void
    {
        $this->reloadFolder($folderId);
        $this->resetValidation();
        $this->lifecycleFolderId = $this->folder->id;
        $this->postponeEventDates = $this->folder->resolved_event_dates;
        $this->lifecycleReason = '';
        $this->lifecycleFile = null;
        $this->showCancelLifecycleModal = false;
        $this->showSupplierRefusalModal = false;
        $this->showReturnRevisionModal = false;
        $this->showReserveOrderModal = false;
        $this->showPostponeModal = true;
    }

    public function submitPostponement(DocumentLifecycleService $service): void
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
            $this->reloadFolder($folder->id);
            $this->successMessage = 'Event rescheduled and official Notice of Postponement generated.';
            $this->dispatch('open-pdf', url: route('admin.file-stream', $result['notice_attachment']->id));
        } catch (\Throwable $e) {
            $this->addError('lifecycleReason', $e->getMessage());
        }
    }

    public function openCancelLifecycleModal(string $folderId): void
    {
        $this->reloadFolder($folderId);
        $this->resetValidation();
        $this->lifecycleFolderId = $this->folder->id;
        $this->lifecycleReason = '';
        $this->lifecycleFile = null;
        $this->showPostponeModal = false;
        $this->showSupplierRefusalModal = false;
        $this->showReturnRevisionModal = false;
        $this->showReserveOrderModal = false;
        $this->showCancelLifecycleModal = true;
    }

    public function submitCancellation(DocumentLifecycleService $service): void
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
            $this->reloadFolder($folder->id);
            $this->successMessage = 'Cancellation requested (Pending Confirmation). Official Request for Cancellation generated.';
            $this->dispatch('open-pdf', url: route('admin.file-stream', $result['notice_attachment']->id));
        } catch (\Throwable $e) {
            $this->addError('lifecycleReason', $e->getMessage());
        }
    }

    public function withdrawCancellation(DocumentLifecycleService $service): void
    {
        try {
            $restored = $service->withdrawCancellationRequest($this->folder, auth()->user());
            $this->reloadFolder($this->folder->id);
            $this->successMessage = "Cancellation request withdrawn. Restored to {$restored->status_label}.";
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function confirmFinalCancellation(DocumentLifecycleService $service): void
    {
        try {
            $service->confirmCancellation($this->folder, auth()->user());
            $this->reloadFolder($this->folder->id);
            $this->successMessage = 'Final cancellation confirmed. COB/APP budget released and records archived for COA audit.';
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function cloneCancelledPr(DocumentLifecycleService $service): void
    {
        try {
            $cloned = $service->cloneAsNewPr($this->folder, auth()->user());
            $this->successMessage = "Cloned as new Draft PR ({$cloned->tracking_number}).";
        } catch (\Throwable $e) {
            $this->errorMessage = $e->getMessage();
        }
    }

    public function openReturnForRevisionModal(string $folderId): void
    {
        $this->reloadFolder($folderId);
        $this->resetValidation();
        $this->lifecycleFolderId = $this->folder->id;
        $this->lifecycleReason = '';
        $this->showPostponeModal = false;
        $this->showCancelLifecycleModal = false;
        $this->showSupplierRefusalModal = false;
        $this->showReserveOrderModal = false;
        $this->showReturnRevisionModal = true;
    }

    public function submitReturnForRevision(DocumentLifecycleService $service): void
    {
        $this->validate([
            'lifecycleReason' => 'required|string|max:1000',
        ], [
            'lifecycleReason.required' => 'Please enter the reason for returning this PR for Major Revision.',
        ]);

        try {
            $folder = ProcurementFolder::findOrFail($this->lifecycleFolderId);
            $service->returnForRevision($folder, auth()->user(), $this->lifecycleReason);
            $this->closeLifecycleModals();
            $this->reloadFolder($folder->id);
            $this->successMessage = 'Previous PR PDF archived and PR returned to creator for Major Revision and re-routing.';
        } catch (\Throwable $e) {
            $this->addError('lifecycleReason', $e->getMessage());
        }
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
}; ?>

<div class="p-container-padding bg-background flex flex-col gap-6"
     x-on:open-pdf.window="window.open($event.detail.url, '_blank')">
    @php
        $user = auth()->user();
        $isDraftOrReturned = in_array($folder->status, ['DRAFT', 'RETURNED_FOR_EDIT', 'RETURNED_FOR_COMPLIANCE'], true);
        $isCancelledState = in_array($folder->status, ['CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED'], true);
        $isAdminOrProc = $user->hasAnyRole(['System Admin', 'Procurement Officer']);
        $isOwnerOrSameOffice = (int) $folder->created_by_id === (int) $user->id
            || ($user->office_id && (int) $folder->office_id === (int) $user->office_id);
        $hasRvpApprovedPo = $folder->purchaseOrders->contains(fn ($po) => $po->isPoApprovedForDelivery());
        $canClericalEdit = $folder->aoc_signed_at && !$hasRvpApprovedPo && (
            $user->hasAnyRole(['System Admin', 'Procurement Officer', 'Regional Canvasser', 'Canvasser'])
            || (int) $folder->created_by_id === (int) $user->id
        );
        $canMajorReviseAoc = $folder->aoc_signed_at && !$hasRvpApprovedPo
            && $user->hasAnyRole(['System Admin', 'Procurement Officer', 'Regional Canvasser']);
        $canMajorReturnPr = $isAdminOrProc && !$isDraftOrReturned && !$isCancelledState
            && $folder->status !== 'PENDING_CANCELLATION'
            && !$folder->purchaseOrders->contains(fn ($po) => $po->isIssued());
        $allAttachments = $this->sortedAttachments();
    @endphp

    @section('header_title', ($isDraftOrReturned ? 'Review & Sign Purchase Request' : 'Purchase Request View') . ($folder->pr_number ? ' · ' . $folder->pr_number : ''))

    {{-- Flash Messages --}}
    @if($successMessage || session('success'))
        <div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-800 text-xs font-bold flex items-center justify-between gap-2">
            <span>{{ $successMessage ?? session('success') }}</span>
            @if($successMessage)
                <button type="button" wire:click="$set('successMessage', null)"><x-icon name="close" class="text-[16px]" /></button>
            @endif
        </div>
    @endif
    @if($errorMessage || session('error'))
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-xs font-bold flex items-center justify-between gap-2">
            <span>{{ $errorMessage ?? session('error') }}</span>
            @if($errorMessage)
                <button type="button" wire:click="$set('errorMessage', null)"><x-icon name="close" class="text-[16px]" /></button>
            @endif
        </div>
    @endif

    {{-- Breadcrumb / Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ $isAdminOrProc ? route('procurement.admin') : route('procurement.portal') }}" wire:navigate class="inline-flex items-center gap-1.5 text-xs text-[#001e40] font-bold hover:underline">
            <x-icon name="arrow_back" class="text-sm" />
            Back to Registry
        </a>
        <div class="flex items-center gap-2.5 flex-wrap">
            @if($folder->pr_number)
                <span class="text-xs font-mono font-bold text-[#001e40] bg-white px-3 py-1 rounded-lg border border-[#c3c6d1]">{{ $folder->pr_number }}</span>
            @endif
            <x-status-badges :folder="$folder" />
        </div>
    </div>

    {{-- Split-Screen Workspace Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter items-start">

        {{-- LEFT PANEL: Document Review Viewport (col-span-2) --}}
        <div class="lg:col-span-2 sticky top-[20px] h-[calc(100vh-100px)] flex flex-col">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden flex flex-col flex-1 mb-6">
                <div class="flex border-b border-[#eeedf2] bg-[#f9f9fe] p-2 gap-2 overflow-x-auto custom-scrollbar">
                    @forelse($allAttachments as $index => $attach)
                        @php
                            $displayName = match($attach->attachment_type) {
                                'SYSTEM_PR' => 'Purchase Request',
                                'SYSTEM_COVER_LETTER' => 'Cover Letter',
                                'SYSTEM_ABC' => 'ABC',
                                'SYSTEM_AOC' => 'Abstract of Canvass',
                                'SYSTEM_PO', 'SYSTEM_JO' => pathinfo($attach->original_name, PATHINFO_FILENAME),
                                'SYSTEM_APR' => 'APR',
                                'SYSTEM_RFQ' => 'RFQ',
                                'RFQ_SCAN' => 'Scanned RFQ: ' . pathinfo($attach->original_name, PATHINFO_FILENAME),
                                default => pathinfo($attach->original_name, PATHINFO_FILENAME),
                            };
                        @endphp
                        <button type="button"
                                wire:click="$set('activeTab', {{ $index }})"
                                class="px-3.5 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-1.5 shrink-0 {{ $activeTab == $index ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                            <x-icon :name="str_starts_with($attach->attachment_type, 'SYSTEM_') ? 'auto_stories' : 'description'" class="text-[16px]" />
                            <span>{{ $displayName }}</span>
                        </button>
                    @empty
                        <span class="px-4 py-2 text-xs text-[#43474f]/50 italic">No documents compiled yet.</span>
                    @endforelse
                </div>

                {{-- Live Document Viewer --}}
                <div class="flex-1 w-full bg-white relative">
                    @if(isset($allAttachments[$activeTab]))
                        @php
                            $activeAttach = $allAttachments[$activeTab];
                            $isImage = str_starts_with((string) $activeAttach->mime_type, 'image/');
                        @endphp
                        @if($isImage)
                            <div class="w-full h-full flex items-center justify-center p-4 bg-[#f4f3f8] overflow-auto absolute inset-0">
                                <img src="{{ route('admin.file-stream', $activeAttach->id) }}"
                                     class="max-w-full max-h-full object-contain shadow-md rounded-xl border border-[#c3c6d1]"
                                     alt="{{ $activeAttach->original_name }}"/>
                            </div>
                        @else
                            <iframe src="{{ route('admin.file-stream', $activeAttach->id) }}"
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

        {{-- RIGHT PANEL: Details, Actions & Audit Log (col-span-1) --}}
        <div class="lg:col-span-1 flex flex-col gap-5">

            {{-- PR Summary Card --}}
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
                <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-2">
                    <h3 class="font-bold text-sm text-[#001e40]">Request Summary</h3>
                    <span class="font-mono text-xs font-extrabold text-[#001e40]">₱{{ number_format($folder->prItems->sum('estimated_total_cost'), 2) }}</span>
                </div>
                <div class="p-5 space-y-2.5 text-xs">
                    <div class="flex justify-between items-center gap-2">
                        <span class="text-[#43474f] font-semibold">Type of Request</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $folder->request_type_badge_class }}">{{ $folder->request_type_label }}</span>
                    </div>
                    @if($folder->procurement_category)
                        <div class="pt-1 border-t border-[#eeedf2] space-y-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[#43474f] font-semibold">SVP Category</span>
                                <span class="px-2 py-0.5 rounded bg-[#001e40] text-white font-mono text-[10px] font-bold">{{ $svpCode }}</span>
                            </div>
                            <p class="text-[11px] font-bold text-[#001e40] leading-snug">{{ $svpCategoryName }}</p>
                        </div>
                    @endif
                    @if(!empty($folder->resolved_event_dates))
                        <div class="flex justify-between items-start gap-2 {{ $folder->needs_po_reservation ? 'p-2 rounded-lg bg-red-50 border border-red-200 text-[#ba1a1a]' : '' }}">
                            <span class="{{ $folder->needs_po_reservation ? 'text-[#ba1a1a]' : 'text-[#43474f]' }} font-semibold shrink-0 flex items-center gap-1">
                                <x-icon name="event" class="text-[14px]" />
                                Event Date
                            </span>
                            <span class="font-bold {{ $folder->needs_po_reservation ? 'text-[#ba1a1a]' : 'text-[#001e40]' }} text-right">{{ $folder->formatted_event_dates }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between gap-2">
                        <span class="text-[#43474f] font-semibold">Requesting Unit</span>
                        <span class="font-bold text-[#001e40] text-right">{{ $folder->office_display_label }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-[#43474f] font-semibold">Requested By</span>
                        <span class="font-bold text-[#001e40] text-right">{{ $folder->requestedBy?->fullname ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-[#43474f] font-semibold">Recommended / Approved</span>
                        <span class="font-bold text-[#001e40] text-right">
                            {{ $folder->recommendedBy?->fullname ?? '—' }} / {{ $folder->approvedBy?->fullname ?? '—' }}
                        </span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-[#43474f] font-semibold">Date Compiled</span>
                        <span class="font-bold text-[#001e40]">{{ $folder->created_at->format('M d, Y') }}</span>
                    </div>
                    <div class="pt-1 border-t border-[#eeedf2]">
                        <span class="text-[#43474f] font-semibold block mb-1">Purpose / Description</span>
                        <p class="italic text-[#001e40] leading-relaxed whitespace-pre-line">{{ $folder->overall_purpose ?: 'No purpose specified.' }}</p>
                    </div>

                    @if($folder->prItems->isNotEmpty())
                        <div class="pt-2 border-t border-[#eeedf2]">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1.5">
                                PR Line Items ({{ $folder->prItems->count() }})
                            </p>
                            <div class="border border-[#c3c6d1] rounded-xl overflow-hidden max-h-44 overflow-y-auto custom-scrollbar">
                                <table class="w-full text-left border-collapse text-[11px]">
                                    <thead class="bg-[#eeedf2] text-[#001e40] font-bold uppercase text-[9px]">
                                        <tr>
                                            <th class="px-2.5 py-1.5">Item</th>
                                            <th class="px-2 py-1.5 text-center">Qty</th>
                                            <th class="px-2.5 py-1.5 text-right">ABC</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#eeedf2]">
                                        @foreach($folder->prItems as $prItem)
                                            <tr>
                                                <td class="px-2.5 py-1.5 font-medium text-[#1a1c1f]">{{ $prItem->item_desc }}</td>
                                                <td class="px-2 py-1.5 text-center text-[#43474f] whitespace-nowrap">{{ number_format((float) $prItem->total_qty) }} {{ $prItem->unit }}</td>
                                                <td class="px-2.5 py-1.5 text-right font-mono font-bold text-[#001e40] whitespace-nowrap">₱{{ number_format((float) $prItem->estimated_total_cost, 2) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    @if($folder->purchaseOrders->isNotEmpty())
                        <div class="pt-2 border-t border-[#eeedf2] space-y-1.5">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[#43474f]">Linked PO / JO Orders</p>
                            @foreach($folder->purchaseOrders as $linkedPo)
                                <div class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-[#f9f9fe] border border-[#eeedf2]">
                                    <div class="min-w-0">
                                        <span class="font-mono font-bold text-[#001e40]">{{ $linkedPo->po_number }}</span>
                                        <span class="text-[10px] text-[#43474f] ml-1 truncate">{{ $linkedPo->supplier?->name ?? ($linkedPo->isReserved() ? 'Reserved' : '') }}</span>
                                    </div>
                                    @if($linkedPo->isIssued())
                                        <a href="{{ route('procurement.po.review', $linkedPo->id) }}" wire:navigate class="text-[10px] font-bold text-[#001e40] hover:underline shrink-0">
                                            Review {{ $linkedPo->order_type }}
                                        </a>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-800 text-[9px] font-bold uppercase">{{ $linkedPo->status }}</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            @if($isDraftOrReturned)
                {{-- SVP Attachment Checklist Reference Card --}}
                @if(!empty($svpChecklist))
                    <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
                        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5 min-w-0">
                                <x-icon name="checklist" class="text-[18px] text-[#001e40] shrink-0" />
                                <h3 class="font-bold text-sm text-[#001e40] truncate">{{ $svpCode }} Attachment Checklist</h3>
                            </div>
                            <span class="shrink-0 text-[10px] font-bold px-2 py-0.5 rounded-full {{ $this->requiredChecklistCount > 0 && $this->checkedRequiredCount >= $this->requiredChecklistCount ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                {{ $this->checkedRequiredCount }} / {{ $this->requiredChecklistCount }} Required
                            </span>
                        </div>
                        <div class="p-4 space-y-2 max-h-[340px] overflow-y-auto custom-scrollbar">
                            @foreach($svpChecklist as $item)
                                @php
                                    $isChecked = in_array($item['key'], $creatorCheckedItems, true);
                                    $isRequired = (bool) ($item['required'] ?? true);
                                @endphp
                                <label class="flex items-start gap-2.5 p-2.5 rounded-xl border transition-all cursor-pointer {{ $isChecked ? 'bg-emerald-50/60 border-emerald-300' : 'bg-[#f9f9fe] border-[#c3c6d1] hover:border-[#001e40]' }}">
                                    <input
                                        type="checkbox"
                                        wire:model.live="creatorCheckedItems"
                                        value="{{ $item['key'] }}"
                                        class="mt-0.5 rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[11px] font-bold leading-snug {{ $isChecked ? 'text-emerald-900' : 'text-[#001e40]' }}">
                                            <span class="font-mono mr-1">{{ $item['number'] }}.</span>{{ $item['label'] }}
                                        </p>
                                        <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                            <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ $isRequired ? 'bg-[#d5e3ff] text-[#001b3c]' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                                {{ $item['presentation'] ?? 'original' }}
                                            </span>
                                            <span class="text-[9px] font-semibold {{ $isRequired ? 'text-[#43474f]' : 'text-amber-700' }}">
                                                {{ $isRequired ? 'Required' : 'If Applicable' }}
                                            </span>
                                        </div>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Review & Sign Action Card --}}
                <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
                    <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe]">
                        <h3 class="font-bold text-sm text-[#001e40]">Document Signing</h3>
                    </div>
                    <div class="p-6 flex flex-col gap-6">
                        <div class="space-y-4">
                            <div class="p-4 bg-blue-50 text-[#001b3c] rounded-xl border border-blue-100 text-xs space-y-2">
                                <span class="font-bold flex items-center gap-1.5">
                                    <x-icon name="print" class="text-[18px]" />
                                    1. Review and Print
                                </span>
                                <p>Review and print the Purchase Request, Cover Letter, and Approved Budget for the Contract (ABC) shown on the left.</p>
                            </div>

                            <div class="p-4 bg-blue-50 text-[#001b3c] rounded-xl border border-blue-100 text-xs space-y-2">
                                <span class="font-bold flex items-center gap-1.5">
                                    <x-icon name="draw" class="text-[18px]" />
                                    2. Sign Physically and Digitally
                                </span>
                                <p>Sign the printed copy and click <strong>Sign Purchase Request</strong> below to apply your signature in the system.</p>
                            </div>

                            <div class="p-4 bg-emerald-50 text-emerald-800 rounded-xl border border-emerald-100 text-xs space-y-2">
                                <span class="font-bold flex items-center gap-1.5">
                                    <x-icon name="send" class="text-[18px]" />
                                    3. Next Step: Forward via Transmittal
                                </span>
                                <p>After signing, go to <strong>Transmittals → Forward Documents</strong> to select your signed PR(s), generate a Transmittal Slip for <strong>{{ $folder->recommendedBy?->fullname ?? 'the Recommending Officer' }}</strong>, and print <strong>2 copies</strong> for signature upon delivery.</p>
                            </div>

                            <button type="button"
                                    wire:click="submitToGsu"
                                    wire:loading.attr="disabled"
                                    class="w-full flex items-center justify-center gap-2 bg-[#001e40] hover:bg-[#003272] text-white font-bold py-3 px-4 rounded-xl shadow-md transition-all active:scale-95 text-sm disabled:opacity-60">
                                <x-icon name="draw" wire:loading.remove wire:target="submitToGsu" />
                                <x-icon name="progress_activity" class="animate-spin" wire:loading wire:target="submitToGsu" style="display:none" />
                                Sign Purchase Request
                            </button>
                        </div>
                    </div>
                </div>
            @else
                {{-- Document Operations & Lifecycle Actions Card --}}
                <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-[#c3c6d1] bg-[#f9f9fe]">
                        <h3 class="font-bold text-sm text-[#001e40]">Document Actions</h3>
                    </div>
                    <div class="p-4 flex flex-col gap-2 text-xs">
                        @if($folder->canUserPrintRfq($user))
                            <a href="{{ route('procurement.rfq.pdf', $folder->id) }}"
                               target="_blank"
                               class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-[#f9f9fe] border border-[#c3c6d1] hover:border-[#001e40] font-bold text-[#001e40] transition-colors">
                                <span class="flex items-center gap-2">
                                    <x-icon name="print" class="text-[18px]" />
                                    <span>Print RFQ</span>
                                </span>
                                <x-icon name="open_in_new" class="text-[15px]" />
                            </a>
                        @endif

                        @if($folder->canUserManageCanvass($user))
                            <a href="{{ route('procurement.canvass', $folder->id) }}"
                               wire:navigate
                               class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-blue-50/70 border border-blue-200 hover:bg-blue-100/70 font-bold text-[#001e40] transition-colors">
                                <span class="flex items-center gap-2">
                                    <x-icon name="gavel" class="text-[18px]" />
                                    <span>Record Canvass / RFQs</span>
                                </span>
                                <x-icon name="chevron_right" class="text-[16px]" />
                            </a>
                        @endif

                        @if($isAdminOrProc && $folder->requiresPoJo() && !in_array($folder->status, ['PO_RELEASED', 'CANCELLED', 'CANCELLED_BY_USER', 'PO_CANCELLED', 'FOR_PAYMENT_PROCESSING'], true))
                            <button type="button"
                                    wire:click="openReserveOrderModal('{{ $folder->id }}')"
                                    class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-indigo-50/80 border border-indigo-200 hover:bg-indigo-100/70 font-bold text-indigo-900 transition-colors text-left">
                                <span class="flex items-center gap-2">
                                    <x-icon name="lock_clock" class="text-[18px]" />
                                    <span>Reserve {{ $folder->order_document_type }} Number</span>
                                </span>
                                <x-icon name="chevron_right" class="text-[16px]" />
                            </button>
                        @endif

                        @if($canClericalEdit)
                            <a href="{{ route('procurement.canvass', ['folderId' => $folder->id, 'clerical_edit' => 1]) }}"
                               wire:navigate
                               class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-amber-50/80 border border-amber-200 hover:bg-amber-100/70 font-bold text-amber-900 transition-colors">
                                <span class="flex items-center gap-2">
                                    <x-icon name="edit_note" class="text-[18px]" />
                                    <span>Clerical Edit (Sync RFQ &rarr; AOC &rarr; PO)</span>
                                </span>
                                <x-icon name="chevron_right" class="text-[16px]" />
                            </a>
                        @endif

                        @if($canMajorReviseAoc)
                            <a href="{{ route('procurement.canvass', ['folderId' => $folder->id, 'tab' => 'aoc']) }}"
                               wire:navigate
                               class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-blue-50/60 border border-blue-200 hover:bg-blue-100/60 font-bold text-[#001e40] transition-colors">
                                <span class="flex items-center gap-2">
                                    <x-icon name="edit" class="text-[18px]" />
                                    <span>Major Revision (Amend AOC)</span>
                                </span>
                                <x-icon name="chevron_right" class="text-[16px]" />
                            </a>
                        @elseif($canMajorReturnPr)
                            <button type="button"
                                    wire:click="openReturnForRevisionModal('{{ $folder->id }}')"
                                    class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-amber-50/60 border border-amber-200 hover:bg-amber-100/60 font-bold text-amber-900 transition-colors text-left">
                                <span class="flex items-center gap-2">
                                    <x-icon name="edit" class="text-[18px]" />
                                    <span>Major Revision (Return PR for Edit)</span>
                                </span>
                                <x-icon name="chevron_right" class="text-[16px]" />
                            </button>
                        @endif

                        @if(($isAdminOrProc || $isOwnerOrSameOffice) && !$isCancelledState)
                            @if($folder->status === 'PENDING_CANCELLATION')
                                @if($isAdminOrProc)
                                    <button type="button"
                                            @click="window.aimConfirm({
                                                title: 'Confirm Final Cancellation?',
                                                message: 'Confirming will formally cancel this PR/PO, release reserved COB/APP budget, and permanently archive the record.',
                                                type: 'danger',
                                                icon: 'cancel',
                                                confirmLabel: 'Confirm Final Cancellation',
                                                onConfirm: () => $wire.confirmFinalCancellation()
                                            })"
                                            class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-red-50 border border-red-300 hover:bg-red-100 font-bold text-[#ba1a1a] transition-colors text-left">
                                        <span class="flex items-center gap-2">
                                            <x-icon name="verified" class="text-[18px]" />
                                            <span>Confirm Final Cancellation</span>
                                        </span>
                                        <x-icon name="chevron_right" class="text-[16px]" />
                                    </button>
                                @endif
                                <button type="button"
                                        @click="window.aimConfirm({
                                            title: 'Withdraw Cancellation Request?',
                                            message: 'Restores the document back to its previous active status.',
                                            type: 'info',
                                            icon: 'restore_from_trash',
                                            confirmLabel: 'Withdraw Request',
                                            onConfirm: () => $wire.withdrawCancellation()
                                        })"
                                        class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-[#f9f9fe] border border-[#c3c6d1] hover:border-[#001e40] font-bold text-[#001e40] transition-colors text-left">
                                    <span class="flex items-center gap-2">
                                        <x-icon name="restore_from_trash" class="text-[18px]" />
                                        <span>Withdraw Cancellation Request</span>
                                    </span>
                                    <x-icon name="chevron_right" class="text-[16px]" />
                                </button>
                            @else
                                @if(!empty($folder->resolved_event_dates))
                                    <button type="button"
                                            wire:click="openPostponeModal('{{ $folder->id }}')"
                                            class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-[#f9f9fe] border border-[#c3c6d1] hover:border-[#001e40] font-bold text-[#001e40] transition-colors text-left">
                                        <span class="flex items-center gap-2">
                                            <x-icon name="event_repeat" class="text-[18px]" />
                                            <span>Postpone / Reschedule Event</span>
                                        </span>
                                        <x-icon name="chevron_right" class="text-[16px]" />
                                    </button>
                                @endif

                                <button type="button"
                                        wire:click="openCancelLifecycleModal('{{ $folder->id }}')"
                                        class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-red-50/70 border border-red-200 hover:bg-red-100/70 font-bold text-[#ba1a1a] transition-colors text-left">
                                    <span class="flex items-center gap-2">
                                        <x-icon name="cancel" class="text-[18px]" />
                                        <span>Request Cancellation</span>
                                    </span>
                                    <x-icon name="chevron_right" class="text-[16px]" />
                                </button>
                            @endif
                        @elseif($isCancelledState && ($isAdminOrProc || $isOwnerOrSameOffice))
                            <button type="button"
                                    @click="window.aimConfirm({
                                        title: 'Clone as New Draft PR?',
                                        message: 'Creates a brand-new Draft PR with the same items and purpose while keeping this cancelled PR archived.',
                                        type: 'info',
                                        icon: 'content_copy',
                                        confirmLabel: 'Clone as New PR',
                                        onConfirm: () => $wire.cloneCancelledPr()
                                    })"
                                    class="flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-blue-50 border border-blue-200 hover:bg-blue-100 font-bold text-[#001e40] transition-colors text-left">
                                <span class="flex items-center gap-2">
                                    <x-icon name="content_copy" class="text-[18px]" />
                                    <span>Clone as New PR</span>
                                </span>
                                <x-icon name="chevron_right" class="text-[16px]" />
                            </button>
                        @endif
                    </div>
                </div>
            @endif

            {{-- Revision History --}}
            @if($folder->revisions->isNotEmpty())
                <div class="bg-white p-5 border border-[#c3c6d1] rounded-2xl shadow-sm space-y-3">
                    <h3 class="font-bold text-sm text-[#001e40] border-b border-[#eeedf2] pb-2">Revision History ({{ $folder->revisions->count() }})</h3>
                    <div class="space-y-2.5 text-xs">
                        @foreach($folder->revisions->sortByDesc('revision_no') as $rev)
                            <div class="p-2.5 rounded-xl bg-[#f9f9fe] border border-[#eeedf2]">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-[#001e40]">Rev #{{ $rev->revision_no }} · {{ str_replace('_', ' ', $rev->revision_type) }}</span>
                                    <span class="text-[10px] text-[#43474f]">{{ $rev->created_at?->format('M d, Y') }}</span>
                                </div>
                                <p class="text-[11px] text-[#43474f] mt-1">{{ $rev->reason }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Audit Timeline Card --}}
            <div class="bg-white p-5 border border-[#c3c6d1] rounded-2xl shadow-sm space-y-4">
                <h3 class="font-bold text-sm text-[#001e40] border-b border-[#eeedf2] pb-2">Document Log</h3>
                <div class="space-y-3 max-h-80 overflow-y-auto custom-scrollbar pr-1">
                    @forelse($folder->logs->sortByDesc('created_at') as $log)
                        <div class="flex items-start gap-2.5 text-xs">
                            <div class="mt-0.5 shrink-0">
                                <x-icon name="history" class="text-[16px] text-[#43474f]" />
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="font-bold text-[#1a1c1f]">
                                    {{ str_replace('_', ' ', $log->action) }}
                                    <span class="font-medium text-[#43474f]">by {{ $log->actor?->fullname ?? 'System' }}</span>
                                </p>
                                @if($log->remarks)
                                    <p class="text-[#43474f] italic mt-0.5">"{{ $log->remarks }}"</p>
                                @endif
                                <span class="text-[9px] text-[#43474f]/60">{{ $log->created_at?->format('M d, Y h:i A') }}</span>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-[#43474f]/60 italic">No historical timeline records found.</p>
                    @endforelse
                </div>
            </div>

        </div>
    </div>

    @include('livewire.procurement.partials.lifecycle-action-modals')
</div>
