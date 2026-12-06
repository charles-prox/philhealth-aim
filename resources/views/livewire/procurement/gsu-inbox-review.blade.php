<?php

use Livewire\Volt\Component;
use App\Models\ProcurementFolder;
use App\Models\ProcurementLog;
use Livewire\Attributes\Layout;
use Illuminate\Support\Facades\DB;

new #[Layout('layouts.app')] class extends Component
{
    public ProcurementFolder $folder;
    public int $activeTab = 0;

    // Accept flow
    public string $prNumber = '';
    public string $svpCode = '';
    public string $svpCategoryName = '';
    public bool $requiresPhilgepsPosting = false;
    public string $philgepsReferenceNumber = '';
    public array $checklist = [];
    public array $checkedItems = [];

    // Return flow
    public string $returnRemarks = '';
    public string $returnMode = ''; // 'ACCEPT' or 'RETURN'

    public function mount(string $folderId, \App\Services\TransmittalService $transmittalService)
    {
        $user = auth()->user();

        // Only Procurement Officers and Admins can access this workspace
        $isGsu = $user->hasAnyRole(['Admin', 'Procurement Officer']);

        if (!$isGsu) {
            abort(403, 'Access Denied: Only GSU Procurement Officers may access this workspace.');
        }

        $this->folder = ProcurementFolder::with(['attachments', 'prItems.appLineItem', 'logs', 'requestedBy', 'recommendedBy', 'office'])
            ->findOrFail($folderId);

        if ($this->folder->status !== 'SUBMITTED_TO_GSU') {
            abort(403, 'This request is no longer pending GSU review.');
        }

        $svp = $transmittalService->resolveSvpCategory($this->folder);
        $this->svpCode = $svp['svp_code'];
        $this->svpCategoryName = $svp['name'];
        $this->requiresPhilgepsPosting = $this->folder->requiresPhilgepsPosting();
        $this->philgepsReferenceNumber = (string) ($this->folder->philgeps_reference_number ?? '');
        $this->checklist = $transmittalService->buildAttachmentChecklist($this->folder);
        $this->checkedItems = [];

        // Sort attachments: SYSTEM_PR, SYSTEM_COVER_LETTER, SYSTEM_ABC, then others
        $sortedAttachments = $this->folder->attachments->sortBy(function($attach) {
            return match($attach->attachment_type) {
                'SYSTEM_PR' => 1,
                'SYSTEM_COVER_LETTER' => 2,
                'SYSTEM_ABC' => 3,
                default => 4
            };
        })->values();

        // Auto-select the SYSTEM_PR tab if it exists
        foreach ($sortedAttachments as $index => $attach) {
            if ($attach->attachment_type === 'SYSTEM_PR') {
                $this->activeTab = $index;
                break;
            }
        }

        // Pre-fill PR number suggestion
        $this->prNumber = ProcurementFolder::generateNextPrNumber();
    }

    public function getRequiredChecklistCountProperty(): int
    {
        return collect($this->checklist)->where('required', true)->count();
    }

    public function getCheckedRequiredCountProperty(): int
    {
        return collect($this->checklist)
            ->filter(fn ($item) => !empty($item['required']) && in_array($item['key'], $this->checkedItems, true))
            ->count();
    }

    public function getAllChecklistCheckedProperty(): bool
    {
        if (empty($this->checklist)) {
            return true;
        }

        foreach ($this->checklist as $item) {
            if ($item['required'] && !in_array($item['key'], $this->checkedItems, true)) {
                return false;
            }
        }

        return true;
    }

    public function getCanAssignPrNumberProperty(): bool
    {
        if (!$this->allChecklistChecked) {
            return false;
        }

        if ($this->requiresPhilgepsPosting && trim($this->philgepsReferenceNumber) === '') {
            return false;
        }

        return true;
    }

    public function confirmGsuReceive(\App\Services\TransmittalService $transmittalService): void
    {
        $actor = auth()->user()->employee;
        if (!$actor) {
            session()->flash('error', 'System error: Your account is not linked to an Employee record.');
            return;
        }

        $this->folder = $transmittalService->receiveFolderInGsu($this->folder, $actor->id, auth()->id());
        $this->folder->load(['attachments', 'prItems.appLineItem', 'logs', 'requestedBy', 'office', 'gsuReceivedBy']);
        $this->dispatch('toast', type: 'success', message: "PR {$this->folder->tracking_number} received in GSU and logged. Attachment checklist unlocked.");
    }

    public function acceptAndRoute(\App\Services\TransmittalService $transmittalService)
    {
        if (is_null($this->folder->gsu_received_at)) {
            $this->addError('checkedItems', 'Receive-First Policy: You must receive this Purchase Request in GSU before verifying attachments or assigning an official PR Number.');
            return;
        }

        if (!$this->allChecklistChecked) {
            $this->addError('checkedItems', "Please check all required {$this->svpCode} document checklist items before assigning an official PR Number.");
            return;
        }

        $rules = [
            'prNumber' => 'required|string|max:50|unique:procurement_folders,pr_number',
        ];
        $messages = [
            'prNumber.required' => 'An official PR Number is required to verify this request.',
            'prNumber.unique'   => 'This PR Number is already assigned. Please use the next sequential number.',
        ];

        if ($this->requiresPhilgepsPosting) {
            $rules['philgepsReferenceNumber'] = 'required|string|max:100';
            $messages['philgepsReferenceNumber.required'] = 'Please enter the PhilGEPS Reference Number from MPhilGEPS as proof of posting (required for PRs over ₱50,000.00).';
        }

        $this->validate($rules, $messages);

        $actor = auth()->user()->employee;
        if (!$actor) {
            session()->flash('error', 'System error: Your account is not linked to an Employee record.');
            return;
        }

        try {
            $transmittalService->verifyAndAssignPrNumber(
                $this->folder,
                $this->prNumber,
                $this->checkedItems,
                $actor->id,
                $this->requiresPhilgepsPosting ? $this->philgepsReferenceNumber : null
            );
        } catch (\Exception $e) {
            $this->addError('checkedItems', $e->getMessage());
            return;
        }

        session()->flash('success', "Checklist verified & official PR Number {$this->prNumber} assigned! You can now forward it to the CU Processor via Transmittal.");
        return $this->redirectRoute('procurement.admin', ['tab' => 'transmittals']);
    }

    public function returnToSender()
    {
        if (is_null($this->folder->gsu_received_at)) {
            session()->flash('error', 'Receive-First Policy: You must receive this Purchase Request first before returning it.');
            return;
        }

        $this->validate([
            'returnRemarks' => 'required|string|min:10|max:1000',
        ], [
            'returnRemarks.required' => 'You must provide clear remarks explaining what needs to be corrected.',
            'returnRemarks.min'      => 'Please provide comprehensive notes (min 10 characters) so the requestor knows what to correct.',
        ]);

        $actor = auth()->user()->employee;
        if (!$actor) {
            session()->flash('error', 'System error: Your account is not linked to an Employee record.');
            return;
        }

        DB::transaction(function () use ($actor) {
            $this->folder->update([
                'status' => 'RETURNED_FOR_COMPLIANCE',
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $this->folder->id,
                'action'                => 'RETURNED',
                'actor_id'              => $actor->id,
                'remarks'               => $this->returnRemarks,
            ]);
        });

        session()->flash('success', 'Purchase Request returned to the requesting office for compliance.');
        return $this->redirectRoute('procurement.admin');
    }
}; ?>

<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'GSU Inbox — Document Review')

    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-800 text-xs font-bold">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-800 text-xs font-bold">
            {{ session('error') }}
        </div>
    @endif

    {{-- Breadcrumb / Header --}}
    <div class="flex items-center justify-between">
        <a href="{{ route('procurement.admin') }}" class="inline-flex items-center gap-1.5 text-xs text-[#001e40] font-bold hover:underline">
            <span class="material-symbols-outlined text-sm">arrow_back</span>
            Back to GSU Desk
        </a>
        <div class="flex items-center gap-3">
            <span class="text-xs text-[#43474f] font-mono bg-[#eeedf2] px-2.5 py-1 rounded-lg border border-[#c3c6d1]">{{ $folder->tracking_number }}</span>
            <span class="px-2.5 py-1 rounded text-[10px] font-bold uppercase tracking-wider bg-blue-50 text-blue-700 border border-blue-200">
                Pending GSU Review
            </span>
        </div>
    </div>

    {{-- Split-Screen Workspace Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter items-start">

        {{-- LEFT PANEL: Document Review Viewport (col-span-2) --}}
        <div class="lg:col-span-2 sticky top-[20px] h-[calc(100vh-100px)] flex flex-col">

            {{-- Dynamic Tabbed Viewport Box --}}
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden flex flex-col flex-1 mb-6">

                @php
                    $allAttachments = $folder->attachments->sortBy(function($attach) {
                        return match($attach->attachment_type) {
                            'SYSTEM_PR' => 1,
                            'SYSTEM_COVER_LETTER' => 2,
                            'SYSTEM_ABC' => 3,
                            default => 4
                        };
                    })->values();
                @endphp
                <div class="flex border-b border-[#eeedf2] bg-[#f9f9fe] p-2 gap-2 overflow-x-auto custom-scrollbar">
                    @forelse($allAttachments as $index => $attach)
                        @php
                            $displayName = match($attach->attachment_type) {
                                'SYSTEM_PR' => 'Purchase Request',
                                'SYSTEM_COVER_LETTER' => 'Cover Letter',
                                'SYSTEM_ABC' => 'ABC',
                                default => pathinfo($attach->original_name, PATHINFO_FILENAME)
                            };
                        @endphp
                        <button wire:click="$set('activeTab', {{ $index }})"
                                class="px-3.5 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-1.5 shrink-0 {{ $activeTab == $index ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                            <span class="material-symbols-outlined text-[16px]">
                                {{ str_starts_with($attach->attachment_type, 'SYSTEM_') ? 'auto_stories' : 'description' }}
                            </span>
                            <span>{{ $displayName }}</span>
                        </button>
                    @empty
                        <span class="px-4 py-2 text-xs text-[#43474f]/50 italic">No documents compiled yet.</span>
                    @endforelse
                </div>

                {{-- Live Document Viewer --}}
                <div class="flex-1 w-full bg-white relative">
                    @if(is_null($folder->gsu_received_at))
                        <div class="flex flex-col items-center justify-center h-full p-8 text-center bg-[#f9f9fe]">
                            <div class="w-16 h-16 rounded-2xl bg-amber-50 border border-amber-200 flex items-center justify-center text-amber-700 mb-4">
                                <span class="material-symbols-outlined text-[36px]">mark_email_unread</span>
                            </div>
                            <h4 class="text-lg font-bold text-[#001e40]">Receive Transmittal First</h4>
                            <p class="text-xs text-[#43474f] max-w-md mt-2 leading-relaxed">
                                Please go to the <strong>Transmittals</strong> page to check off and receive this Purchase Request before verifying its attachments or assigning an official PR Number.
                            </p>
                            <a href="{{ route('transmittals.index', ['tab' => 'incoming']) }}"
                               wire:navigate
                               class="mt-5 inline-flex items-center gap-2 bg-[#001e40] hover:bg-[#003272] text-white font-bold px-5 py-3 rounded-xl text-xs shadow-sm transition-all">
                                <span class="material-symbols-outlined text-[18px]">move_to_inbox</span>
                                <span>Go to Transmittals Page to Receive</span>
                            </a>
                        </div>
                    @elseif(isset($allAttachments[$activeTab]))
                        @php
                            $activeAttach = $allAttachments[$activeTab];
                            $isImage = str_starts_with($activeAttach->mime_type, 'image/');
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
                            <span class="material-symbols-outlined text-[36px] text-[#c3c6d1]">find_in_page</span>
                            <span>No compliance documents compiled yet for this request.</span>
                        </div>
                    @endif
                </div>
            </div>

        </div>

        {{-- RIGHT PANEL: Action Execution Sidebar (col-span-1) --}}
        <div class="lg:col-span-1 flex flex-col gap-6">

            {{-- PR Summary Card --}}
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
                <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe]">
                    <h3 class="font-bold text-sm text-[#001e40]">Request Summary</h3>
                </div>
                <div class="p-5 space-y-3 text-xs">
                    <div class="flex justify-between items-center gap-2">
                        <span class="text-[#43474f] font-semibold">Type of Request</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $folder->request_type_badge_class }}">{{ $folder->request_type_label }}</span>
                    </div>
                    <div class="pt-1 border-t border-[#eeedf2] space-y-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[#43474f] font-semibold">SVP Category</span>
                            <span class="px-2 py-0.5 rounded bg-[#001e40] text-white font-mono text-[10px] font-bold">{{ $svpCode }}</span>
                        </div>
                        <p class="text-[11px] font-bold text-[#001e40] leading-snug">{{ $svpCategoryName }}</p>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#43474f] font-semibold">Requesting Unit</span>
                        <span class="font-bold text-[#001e40] text-right">{{ $folder->requesting_unit ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#43474f] font-semibold">Requested By</span>
                        <span class="font-bold text-[#001e40] text-right">{{ $folder->requestedBy?->fullname ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#43474f] font-semibold">Date Submitted</span>
                        <span class="font-bold text-[#001e40]">{{ $folder->created_at->format('M d, Y') }}</span>
                    </div>
                    <div class="flex justify-between items-center gap-2">
                        <span class="text-[#43474f] font-semibold">Total Value</span>
                        <div class="text-right">
                            <span class="font-bold text-[#001e40]">₱{{ number_format($folder->total_amount, 2) }}</span>
                            @if($requiresPhilgepsPosting)
                                <span class="block text-[9px] font-bold uppercase tracking-wider text-indigo-700 mt-0.5">
                                    MPhilGEPS Posting Required (&gt; ₱50,000)
                                </span>
                            @endif
                        </div>
                    </div>
                    <div class="pt-1 border-t border-[#eeedf2]">
                        <span class="text-[#43474f] font-semibold block mb-1">Purpose / Description</span>
                        <p class="italic text-[#001e40] leading-relaxed">{{ $folder->overall_purpose ?: 'No purpose specified.' }}</p>
                    </div>
                </div>
            </div>

            {{-- Accept & Route Action Card --}}
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
                <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe]">
                    <h3 class="font-bold text-sm text-[#001e40]">GSU Review & Action</h3>
                </div>
                <div class="p-6 flex flex-col gap-6">
                    @if(is_null($folder->gsu_received_at))
                        <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl space-y-3 text-xs leading-relaxed text-amber-900">
                            <div class="font-bold flex items-center gap-1.5">
                                <span class="material-symbols-outlined text-[18px]">move_to_inbox</span>
                                Receive on Transmittals First
                            </div>
                            <p><strong>{{ $folder->tracking_number }}</strong> must be received through the checklist on the <strong>Transmittals</strong> page before the attachment checklist and PR numbering are unlocked.</p>
                            <a href="{{ route('transmittals.index', ['tab' => 'incoming']) }}"
                               wire:navigate
                               class="w-full inline-flex items-center justify-center gap-2 bg-[#001e40] hover:bg-[#003272] text-white font-bold py-2.5 px-4 rounded-xl shadow-sm transition-all text-xs">
                                <span class="material-symbols-outlined text-[16px]">move_to_inbox</span>
                                <span>Open Transmittals</span>
                            </a>
                        </div>
                    @else
                    {{-- Step 1: Small Value Procurement (CM 2026-0001) Verification Checklist --}}
                    <div class="space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <h4 class="text-xs font-bold uppercase tracking-wider text-[#001e40] flex items-center gap-1.5">
                                    <span class="material-symbols-outlined text-[18px]">checklist</span>
                                    {{ $svpCode }} Document Checklist
                                </h4>
                                <p class="text-[10px] text-[#43474f] mt-0.5 leading-snug">
                                    Small Value Procurement (CM 2026-0001) — {{ $svpCategoryName }}
                                </p>
                            </div>
                            <span class="shrink-0 text-[11px] font-bold px-2 py-0.5 rounded-full {{ $this->allChecklistChecked ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                {{ $this->checkedRequiredCount }} / {{ $this->requiredChecklistCount }} Required
                            </span>
                        </div>

                        <div class="space-y-2 max-h-[460px] overflow-y-auto pr-1 custom-scrollbar">
                            @foreach($checklist as $item)
                                @php
                                    $isChecked = in_array($item['key'], $checkedItems, true);
                                    $isRequired = (bool) ($item['required'] ?? true);
                                    $isPhilgepsItem = !empty($item['requires_philgeps_ref']);
                                @endphp
                                <div class="rounded-xl border transition-all {{ $isPhilgepsItem ? ($isChecked ? 'bg-indigo-50/70 border-indigo-300' : 'bg-indigo-50/40 border-indigo-300') : ($isChecked ? 'bg-emerald-50/60 border-emerald-300' : 'bg-[#f9f9fe] border-[#c3c6d1] hover:border-[#001e40]') }}">
                                    <label class="flex items-start gap-2.5 p-3 cursor-pointer">
                                        <input type="checkbox"
                                               wire:model.live="checkedItems"
                                               value="{{ $item['key'] }}"
                                               class="mt-0.5 rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-[11px] font-bold leading-snug {{ $isChecked ? ($isPhilgepsItem ? 'text-indigo-950' : 'text-emerald-900') : 'text-[#001e40]' }}">
                                                <span class="font-mono mr-1">{{ $item['number'] }}.</span>{{ $item['label'] }}
                                            </p>
                                            <div class="flex flex-wrap items-center gap-1.5 mt-1.5">
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $isPhilgepsItem ? 'bg-indigo-100 text-indigo-900 border border-indigo-200' : ($isRequired ? 'bg-[#d5e3ff] text-[#001b3c]' : 'bg-amber-50 text-amber-800 border border-amber-200') }}">
                                                    {{ $item['presentation'] ?? 'original' }}
                                                </span>
                                                <span class="text-[10px] font-semibold {{ $isRequired ? 'text-[#43474f]' : 'text-amber-700' }}">
                                                    {{ $isRequired ? 'Required' : 'If Applicable' }}
                                                </span>
                                            </div>
                                        </div>
                                    </label>

                                    @if($isPhilgepsItem)
                                        <div class="px-3 pb-3 pt-1 border-t border-indigo-200/70 space-y-1.5">
                                            <label class="block text-[10px] font-bold uppercase tracking-wider text-indigo-950">
                                                PhilGEPS Reference Number (MPhilGEPS Proof of Posting) <span class="text-[#ba1a1a]">*</span>
                                            </label>
                                            <input type="text"
                                                   wire:model.live="philgepsReferenceNumber"
                                                   placeholder="Enter MPhilGEPS Reference Number..."
                                                   class="w-full px-3 py-2 bg-white border border-indigo-300 rounded-lg text-xs font-mono font-bold text-[#001e40] focus:ring-2 focus:ring-[#001e40] outline-none"/>
                                            <p class="text-[10px] text-indigo-900/80 leading-snug">
                                                Mandatory for PRs exceeding ₱50,000.00. Post this PR on MPhilGEPS and enter the reference number above as proof.
                                            </p>
                                            @error('philgepsReferenceNumber')
                                                <p class="text-[10px] font-bold text-[#ba1a1a]">{{ $message }}</p>
                                            @enderror
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                        @error('checkedItems')
                            <p class="text-[11px] font-bold text-[#ba1a1a]">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Step 2: Assign Official PR Number (Unlocked when all REQUIRED items + PhilGEPS ref when > ₱50K are completed) --}}
                    <div class="border-t border-[#eeedf2] pt-5 space-y-3">
                        <div class="space-y-1.5">
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f]">
                                Assign Official PR Number <span class="text-[#ba1a1a]">*</span>
                            </label>
                            <input type="text" wire:model="prNumber"
                                   @disabled(!$this->canAssignPrNumber)
                                   placeholder="YYMMPR-XXX"
                                   class="w-full px-4 py-2.5 bg-[#f9f9fe] border border-[#c3c6d1] rounded-xl text-sm focus:ring-2 focus:ring-[#001e40] outline-none transition-all font-mono font-bold text-[#001e40] disabled:opacity-50 disabled:cursor-not-allowed"/>
                            @if(!$this->allChecklistChecked)
                                <p class="text-[10px] text-amber-800 font-semibold">
                                    Check all {{ $this->requiredChecklistCount }} required {{ $svpCode }} items above to unlock official PR numbering.
                                </p>
                            @elseif($this->requiresPhilgepsPosting && trim($this->philgepsReferenceNumber) === '')
                                <p class="text-[10px] text-indigo-800 font-semibold">
                                    Enter the MPhilGEPS Reference Number above to unlock official PR numbering.
                                </p>
                            @endif
                            @error('prNumber') <p class="text-[10px] font-bold text-[#ba1a1a] mt-0.5">{{ $message }}</p> @enderror
                        </div>

                        <button wire:click="acceptAndRoute"
                                wire:loading.attr="disabled"
                                @disabled(!$this->canAssignPrNumber)
                                class="w-full flex items-center justify-center gap-2 bg-[#001e40] hover:bg-[#003272] text-white font-bold py-3 px-4 rounded-xl shadow-md transition-all active:scale-95 text-sm disabled:opacity-40 disabled:cursor-not-allowed">
                            <span class="material-symbols-outlined" wire:loading.remove wire:target="acceptAndRoute">done_all</span>
                            <span class="material-symbols-outlined animate-spin" wire:loading wire:target="acceptAndRoute" style="display:none">progress_activity</span>
                            Assign PR Number & Ready for Transmittal
                        </button>
                    </div>

                    {{-- Return Divider --}}
                    <div class="border-t border-[#eeedf2] pt-6 space-y-4">
                        <h4 class="font-bold text-xs text-[#ba1a1a] uppercase tracking-wider">Return to Requesting Office</h4>

                        <div class="space-y-1.5">
                            <label class="text-xs font-bold text-[#43474f]">
                                Return / Compliance Remarks <span class="text-red-600">*</span>
                            </label>
                            <textarea wire:model="returnRemarks" rows="4"
                                      class="w-full text-xs p-3 border border-[#c3c6d1] rounded-xl focus:border-[#ba1a1a] focus:ring-1 focus:ring-[#ba1a1a] outline-none placeholder-gray-400 transition-all"
                                      placeholder="Clearly state what is missing or needs to be corrected (min 10 characters)..."></textarea>
                            @error('returnRemarks') <span class="text-[10px] font-bold text-[#ba1a1a] mt-0.5 block">{{ $message }}</span> @enderror
                        </div>

                        <button wire:click="returnToSender"
                                wire:loading.attr="disabled"
                                class="w-full flex items-center justify-center gap-1.5 bg-[#ba1a1a] hover:bg-[#93000a] text-white font-bold py-2.5 px-4 rounded-xl shadow-md transition-all active:scale-95 text-xs disabled:opacity-60">
                            <span class="material-symbols-outlined text-[16px]">assignment_return</span>
                            Return to Requesting Office
                        </button>
                    </div>
                    @endif

                </div>
            </div>

            {{-- Audit Timeline Card --}}
            <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm space-y-4">
                <h3 class="font-bold text-sm text-[#001e40] border-b border-[#eeedf2] pb-2">Document Audit Timeline</h3>
                <div class="space-y-4">
                    @forelse($folder->logs as $log)
                        <div class="flex items-start gap-3 text-xs">
                            <div class="mt-0.5">
                                <span class="material-symbols-outlined text-[16px] text-[#43474f]">history</span>
                            </div>
                            <div class="flex-1">
                                <p class="font-bold text-[#1a1c1f]">
                                    {{ str_replace('_', ' ', $log->action) }}
                                    <span class="font-medium text-[#43474f]">by {{ $log->actor?->fullname ?? 'System' }}</span>
                                </p>
                                @if($log->remarks)
                                    <p class="text-[#43474f] italic mt-0.5">"{{ $log->remarks }}"</p>
                                @endif
                                <span class="text-[9px] text-[#43474f]/60">{{ $log->created_at->format('M d, Y h:i A') }}</span>
                            </div>
                        </div>
                    @empty
                        <p class="text-xs text-[#43474f]/60 italic">No historical timeline records found.</p>
                    @endforelse
                </div>
            </div>

            {{-- Compliance Reminders --}}
            <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm text-xs space-y-3">
                <h4 class="font-bold text-[#001e40] flex items-center gap-1 border-b border-[#eeedf2] pb-1.5">
                    <span class="material-symbols-outlined text-sm">gavel</span>
                    GSU Verification Reminders
                </h4>
                <div class="space-y-2 text-[#43474f] leading-relaxed">
                    <p>1. <strong>Physical vs. Digital Match:</strong> Ensure the physical documents received match the compiled system record before accepting.</p>
                    <p>2. <strong>Completeness Check:</strong> Verify all items listed in the Cover Letter's document checklist are present in the physical package.</p>
                    <p>3. <strong>Sequential PR Numbering:</strong> Assign the next official PR number in sequence to maintain audit compliance.</p>
                </div>
            </div>

        </div>
    </div>
</div>
