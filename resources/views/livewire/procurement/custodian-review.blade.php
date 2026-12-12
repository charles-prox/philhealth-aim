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
    public array $creatorCheckedItems = [];
    public array $svpChecklist = [];
    public string $svpCode = '';
    public string $svpCategoryName = '';

    public function mount(string $folderId)
    {
        $user = auth()->user();

        $this->folder = ProcurementFolder::with(['attachments', 'prItems.appLineItem', 'logs', 'requestedBy', 'office'])
            ->findOrFail($folderId);

        // Security check: must be owner/same office or admin
        $isAuthorized = $user->hasRole('System Admin') 
            || $this->folder->created_by_id === $user->id 
            || $this->folder->office_id === $user->office_id;

        if (!$isAuthorized) {
            abort(403, 'Unauthorized access to this Purchase Request review workspace.');
        }

        if (!in_array($this->folder->status, ['DRAFT', 'RETURNED_FOR_EDIT', 'RETURNED_FOR_COMPLIANCE'])) {
            abort(403, 'This request has already been submitted or processed.');
        }

        // Heal missing system compliance PDFs if a draft was saved before PDFs finished compiling
        if ($this->folder->prItems->isNotEmpty() && !$this->folder->attachments->contains('attachment_type', 'SYSTEM_PR')) {
            \App\Jobs\GenerateProcurementDocumentsJob::dispatchSync($this->folder);
            $this->folder->load('attachments');
        }

        // Sort attachments: SYSTEM_PR, SYSTEM_COVER_LETTER, SYSTEM_ABC, SYSTEM_RFQ, then others
        $sortedAttachments = $this->folder->attachments->sortBy(function($attach) {
            return match($attach->attachment_type) {
                'SYSTEM_PR' => 1,
                'SYSTEM_COVER_LETTER' => 2,
                'SYSTEM_ABC' => 3,
                'SYSTEM_RFQ' => 4,
                default => 5
            };
        })->values();

        // Auto-select the SYSTEM_PR tab if it exists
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

            // Step 1 (Signing Only): Mark as Creator Signed; user will forward via Transmittals page
            $this->folder->update([
                'status'                => 'CREATOR_SIGNED',
                'requested_signed_at'   => now(),
                'recommended_signed_at' => null,
            ]);

            ProcurementLog::create([
                'procurement_folder_id' => $this->folder->id,
                'action'                => $hasRejection ? 'RESUBMITTED' : 'SIGNED_BY_CREATOR',
                'actor_id'              => $actor->id,
                'remarks'               => ($hasRejection ? 'PR re-signed' : 'PR signed')
                    . " by PR Creator. Ready to forward to Recommending Officer ({$recommenderName}) via Transmittal.",
            ]);
        });

        // Regenerate PDFs with end-user signature stamp
        $freshFolder = $this->folder->fresh();
        \App\Jobs\GenerateProcurementDocumentsJob::dispatchSync($freshFolder);
        app(\App\Services\TransmittalService::class)->notifyReadyToForward($freshFolder);
        $this->dispatch('sidebar-badges-updated');

        session()->flash('status', 'Purchase Request signed! Select it below to create a Transmittal Slip (print 2 copies) and forward it to the Recommending Officer.');

        return $this->redirectRoute('transmittals.index', ['tab' => 'forward'], navigate: true);
    }
}; ?>

<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Review & Sign Purchase Request')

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
        <a href="{{ auth()->user()->hasAnyRole(['System Admin', 'Procurement Officer']) ? route('procurement.admin') : route('procurement.portal') }}" class="inline-flex items-center gap-1.5 text-xs text-[#001e40] font-bold hover:underline">
            <x-icon name="arrow_back" class="text-sm" />
            Back to Registry
        </a>
        <div class="flex items-center gap-3">
            <span class="text-xs text-[#43474f] font-mono bg-[#eeedf2] px-2.5 py-1 rounded-lg border border-[#c3c6d1]">{{ $folder->tracking_number }}</span>
            <span class="px-2.5 py-1 rounded text-[10px] font-bold uppercase tracking-wider bg-amber-50 text-amber-700 border border-amber-200">
                Draft Request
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
                            'SYSTEM_RFQ' => 4,
                            default => 5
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
                                'SYSTEM_RFQ' => 'RFQ',
                                default => pathinfo($attach->original_name, PATHINFO_FILENAME)
                            };
                        @endphp
                        <button wire:click="$set('activeTab', {{ $index }})"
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
                            <x-icon name="find_in_page" class="text-[36px] text-[#c3c6d1]" />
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
                        <div class="flex justify-between items-start gap-2">
                            <span class="text-[#43474f] font-semibold shrink-0">Event Schedule</span>
                            <span class="font-bold text-[#001e40] text-right">{{ $folder->formatted_event_dates }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between">
                        <span class="text-[#43474f] font-semibold">Requesting Unit</span>
                        <span class="font-bold text-[#001e40] text-right">{{ $folder->requesting_unit ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#43474f] font-semibold">Requested By</span>
                        <span class="font-bold text-[#001e40] text-right">{{ $folder->requestedBy?->fullname ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#43474f] font-semibold">Date Compiled</span>
                        <span class="font-bold text-[#001e40]">{{ $folder->created_at->format('M d, Y') }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-[#43474f] font-semibold">Total Value</span>
                        <span class="font-bold text-[#001e40]">₱{{ number_format($folder->prItems->sum('estimated_total_cost'), 2) }}</span>
                    </div>
                    <div class="pt-1 border-t border-[#eeedf2]">
                        <span class="text-[#43474f] font-semibold block mb-1">Purpose / Description</span>
                        <p class="italic text-[#001e40] leading-relaxed">{{ $folder->overall_purpose ?: 'No purpose specified.' }}</p>
                    </div>
                </div>
            </div>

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

                        <button wire:click="submitToGsu"
                                wire:loading.attr="disabled"
                                class="w-full flex items-center justify-center gap-2 bg-[#001e40] hover:bg-[#003272] text-white font-bold py-3 px-4 rounded-xl shadow-md transition-all active:scale-95 text-sm disabled:opacity-60">
                            <x-icon name="draw" wire:loading.remove wire:target="submitToGsu" />
                            <x-icon name="progress_activity" class="animate-spin" wire:loading wire:target="submitToGsu" style="display:none" />
                            Sign Purchase Request
                        </button>
                    </div>

                </div>
            </div>

            {{-- Audit Timeline Card --}}
            <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm space-y-4">
                <h3 class="font-bold text-sm text-[#001e40] border-b border-[#eeedf2] pb-2">Document Log</h3>
                <div class="space-y-4">
                    @forelse($folder->logs as $log)
                        <div class="flex items-start gap-3 text-xs">
                            <div class="mt-0.5">
                                <x-icon name="history" class="text-[16px] text-[#43474f]" />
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

        </div>
    </div>
</div>
