<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', ($po->isPendingFinalization() ? 'Review & Finalize ' : 'Review ') . $docLabel . ' · ' . $po->po_number)

    @if(session('error'))
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-[#ba1a1a] text-xs font-bold">
            {{ session('error') }}
        </div>
    @endif

    {{-- Top Navigation & Status Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <a href="{{ $backRoute }}" wire:navigate class="inline-flex items-center gap-1.5 text-xs text-[#001e40] font-bold hover:underline">
                <x-icon name="arrow_back" class="text-sm" />
                Back to {{ $orderType === 'JO' ? 'Job Orders' : 'Purchase Orders' }}
            </a>
            @if($folder)
                <span class="text-[#c3c6d1]">|</span>
                <a href="{{ route('procurement.review', $folder->id) }}" wire:navigate class="inline-flex items-center gap-1 text-xs font-bold text-[#43474f] hover:text-[#001e40] hover:underline">
                    <x-icon name="description" class="text-sm" />
                    View PR ({{ $folder->pr_number ?: $folder->tracking_number }})
                </a>
            @endif
        </div>
        <div class="flex items-center gap-2.5 flex-wrap">
            <span class="text-xs font-mono font-bold text-[#001e40] bg-white px-3 py-1 rounded-lg border border-[#c3c6d1]">
                {{ $po->po_number }}
            </span>
            <x-status-badges :badges="[$po->routing_status_badge]" />
        </div>
    </div>

    {{-- Split-Screen Workspace Grid --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-gutter items-start">

        {{-- LEFT PANEL: Tabbed Live PDF & Supporting Documents (col-span-2) --}}
        <div class="lg:col-span-2 sticky top-[20px] h-[calc(100vh-100px)] flex flex-col">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden flex flex-col flex-1">
                <div class="flex border-b border-[#eeedf2] bg-[#f9f9fe] p-2 gap-2 overflow-x-auto custom-scrollbar">
                    @forelse($this->reviewAttachments as $index => $attach)
                        @php
                            $tabTitle = match($attach->attachment_type) {
                                'SYSTEM_PO' => "Purchase Order ({$po->po_number})",
                                'SYSTEM_JO' => "Job Order ({$po->po_number})",
                                'SYSTEM_AOC' => 'Abstract of Canvass',
                                'SYSTEM_PR' => 'Purchase Request',
                                'SYSTEM_COVER_LETTER' => 'Cover Letter',
                                'SYSTEM_ABC' => 'ABC',
                                default => pathinfo($attach->original_name, PATHINFO_FILENAME),
                            };
                        @endphp
                        <button type="button"
                                wire:click="$set('activeTab', {{ $index }})"
                                class="px-3.5 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-1.5 shrink-0 {{ $activeTab == $index ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                            <x-icon :name="str_starts_with($attach->attachment_type, 'SYSTEM_') ? 'auto_stories' : 'description'" class="text-[16px]" />
                            <span>{{ $tabTitle }}</span>
                        </button>
                    @empty
                        <span class="px-4 py-2 text-xs text-[#43474f]/50 italic">No generated documents available yet.</span>
                    @endforelse
                </div>

                <div class="flex-1 w-full bg-white relative">
                    @if(isset($this->reviewAttachments[$activeTab]))
                        @php
                            $activeAttach = $this->reviewAttachments[$activeTab];
                            $isImage = str_starts_with((string) $activeAttach->mime_type, 'image/');
                            $streamUrl = route('admin.file-stream', $activeAttach->id) . '?v=' . $pdfRefreshKey;
                        @endphp
                        @if($isImage)
                            <div class="w-full h-full flex items-center justify-center p-4 bg-[#f4f3f8] overflow-auto absolute inset-0">
                                <img src="{{ $streamUrl }}"
                                     class="max-w-full max-h-full object-contain shadow-md rounded-xl border border-[#c3c6d1]"
                                     alt="{{ $activeAttach->original_name }}" />
                            </div>
                        @else
                            <iframe src="{{ $streamUrl }}"
                                    wire:key="po-pdf-frame-{{ $activeAttach->id }}-{{ $pdfRefreshKey }}"
                                    class="w-full h-full border-0 absolute inset-0"
                                    loading="lazy"></iframe>
                        @endif
                    @else
                        <div class="flex flex-col items-center justify-center h-full text-xs text-[#43474f]/50 italic gap-2">
                            <x-icon name="find_in_page" class="text-[36px] text-[#c3c6d1]" />
                            <span>Select a document tab above to preview.</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- RIGHT PANEL: Details, Checklist & Finalize, Clerical/Major Revisions, Cancel & Logs (col-span-1) --}}
        <div class="lg:col-span-1 flex flex-col gap-5">

            {{-- Order Summary Card --}}
            <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
                <div class="px-5 py-3.5 border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-2">
                    <h3 class="font-bold text-sm text-[#001e40]">{{ $docLabel }} Details</h3>
                    <span class="font-mono text-xs font-extrabold text-[#001e40]">₱{{ number_format((float) $po->total_amount, 2) }}</span>
                </div>
                <div class="p-5 space-y-2.5 text-xs">
                    <div class="flex justify-between gap-2">
                        <span class="text-[#43474f] font-semibold">Supplier Awarded</span>
                        <span class="font-bold text-[#001e40] text-right">{{ $po->supplier?->name ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-[#43474f] font-semibold">{{ $orderType }} Date</span>
                        <span class="font-bold text-[#001e40]">{{ $po->po_date?->format('M d, Y') ?? '—' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-[#43474f] font-semibold">Delivery Period</span>
                        <span class="font-bold text-[#001e40]">{{ $po->delivery_period ?: '15 days' }}</span>
                    </div>
                    <div class="flex justify-between gap-2">
                        <span class="text-[#43474f] font-semibold">Term of Payment</span>
                        <span class="font-bold text-[#001e40]">{{ $po->term_of_payment ?: '30 days' }}</span>
                    </div>
                    @if($folder)
                        <div class="flex justify-between gap-2 pt-1 border-t border-[#eeedf2]">
                            <span class="text-[#43474f] font-semibold">PR Number</span>
                            <span class="font-mono font-bold text-[#001e40]">{{ $folder->pr_number ?: '—' }}</span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-[#43474f] font-semibold">AOC Number</span>
                            <span class="font-mono font-bold text-emerald-800">{{ $folder->aoc_number ?: '—' }}</span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="text-[#43474f] font-semibold">Office</span>
                            <span class="font-bold text-[#001e40] text-right">{{ $folder->office_display_label }}</span>
                        </div>
                    @endif
                    <div class="pt-1 border-t border-[#eeedf2]">
                        <span class="text-[#43474f] font-semibold block mb-1">Purpose</span>
                        <p class="italic text-[#001e40] leading-relaxed">{{ $po->purpose ?: ($folder?->overall_purpose ?: '—') }}</p>
                    </div>

                    {{-- Supplier-Won Items Only --}}
                    @if(!empty($po->items_json))
                        <div class="pt-2 border-t border-[#eeedf2]">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1.5">
                                Items Won by Supplier ({{ count($po->items_json) }})
                            </p>
                            <div class="border border-[#c3c6d1] rounded-xl overflow-hidden max-h-48 overflow-y-auto custom-scrollbar">
                                <table class="w-full text-left border-collapse text-[11px]">
                                    <thead class="bg-[#eeedf2] text-[#001e40] font-bold uppercase text-[9px]">
                                        <tr>
                                            <th class="px-2.5 py-1.5">Item</th>
                                            <th class="px-2 py-1.5 text-center">Qty</th>
                                            <th class="px-2.5 py-1.5 text-right">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#eeedf2]">
                                        @foreach($po->items_json as $row)
                                            <tr>
                                                <td class="px-2.5 py-1.5 font-medium text-[#1a1c1f]">
                                                    {{ $row['description'] ?? 'Item' }}
                                                    <div class="text-[10px] text-[#43474f]">₱{{ number_format((float) ($row['unit_price'] ?? 0), 2) }} / {{ $row['unit'] ?? 'unit' }}</div>
                                                </td>
                                                <td class="px-2 py-1.5 text-center text-[#43474f] whitespace-nowrap">{{ $row['qty'] ?? 1 }}</td>
                                                <td class="px-2.5 py-1.5 text-right font-mono font-bold text-[#001e40] whitespace-nowrap">
                                                    ₱{{ number_format((float) ($row['total_price'] ?? 0), 2) }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Review Checklist & Finalize Card --}}
            @if($canFinalize)
                <form wire:submit="finalizeOrder" class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-[#c3c6d1] bg-amber-50/70 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <x-icon name="checklist" class="text-[18px] text-[#001e40]" />
                            <h3 class="font-bold text-sm text-[#001e40]">Pre-Finalization Checklist</h3>
                        </div>
                        <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 text-[10px] font-bold uppercase">Action Needed</span>
                    </div>

                    <div class="p-5 space-y-4 text-xs">
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                                {{ $orderType }} Date <span class="text-[#ba1a1a]">*</span>
                            </label>
                            <input type="date" wire:model.live="poDate"
                                   class="w-full px-3 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs font-semibold focus:ring-2 focus:ring-[#001e40] outline-none" />
                            @if($folder?->event_start_date)
                                <p class="text-[10px] text-[#43474f] mt-1">PR Event Date: <strong>{{ $folder->event_start_date->format('M d, Y') }}</strong> (Order Date ≤ Event Date)</p>
                            @endif
                            @error('poDate') <p class="text-[11px] font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                        </div>

                        <div class="space-y-2">
                            <label class="flex items-start gap-2.5 p-2.5 rounded-xl border transition-all cursor-pointer {{ $checkAbcApproved ? 'bg-emerald-50/60 border-emerald-300' : 'bg-[#f9f9fe] border-[#c3c6d1] hover:border-[#001e40]' }}">
                                <input type="checkbox" wire:model.live="checkAbcApproved" class="mt-0.5 rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]" />
                                <span class="font-bold text-[#001e40] leading-snug">Approved ABC (Approved Budget for the Contract)</span>
                            </label>
                            @error('checkAbcApproved') <p class="text-[11px] font-bold text-[#ba1a1a]">{{ $message }}</p> @enderror

                            <label class="flex items-start gap-2.5 p-2.5 rounded-xl border transition-all cursor-pointer {{ $checkApprovedPr ? 'bg-emerald-50/60 border-emerald-300' : 'bg-[#f9f9fe] border-[#c3c6d1] hover:border-[#001e40]' }}">
                                <input type="checkbox" wire:model.live="checkApprovedPr" class="mt-0.5 rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]" />
                                <span class="font-bold text-[#001e40] leading-snug">Approved Purchase Request (PR)</span>
                            </label>
                            @error('checkApprovedPr') <p class="text-[11px] font-bold text-[#ba1a1a]">{{ $message }}</p> @enderror

                            @if($this->requiresPhilgepsAward)
                                <div class="p-3 rounded-xl bg-amber-50/70 border border-amber-200 space-y-2.5">
                                    <div>
                                        <label class="block text-[10px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                                            MPhilGEPS Bid Award Reference No. (≥ ₱50,000) <span class="text-[#ba1a1a]">*</span>
                                        </label>
                                        <input type="text" wire:model="philgepsAwardRef" placeholder="Enter MPhilGEPS Award Notice No."
                                               class="w-full px-3 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs font-mono font-bold focus:ring-2 focus:ring-[#001e40] outline-none" />
                                        @error('philgepsAwardRef') <p class="text-[11px] font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                                    </div>
                                    <label class="flex items-start gap-2.5 cursor-pointer">
                                        <input type="checkbox" wire:model.live="checkPhilgepsAwardNotice" class="mt-0.5 rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]" />
                                        <span class="font-bold text-[#001e40] leading-snug">MPhilGEPS Bid Award Notice (Printed &amp; Attached)</span>
                                    </label>
                                    @error('checkPhilgepsAwardNotice') <p class="text-[11px] font-bold text-[#ba1a1a]">{{ $message }}</p> @enderror
                                </div>
                            @endif
                        </div>

                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-[#43474f] mb-1">Remarks (Optional)</label>
                            <textarea wire:model="remarks" rows="2" placeholder="Optional notes printed below items..."
                                      class="w-full px-3 py-1.5 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                        </div>

                        <x-primary-button type="submit" icon="draw" class="w-full justify-center" wire:loading.attr="disabled">
                            Finalize &amp; Sign {{ $orderType }}
                        </x-primary-button>
                    </div>
                </form>
            @else
                <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm p-5 space-y-3 text-xs">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-[#001e40]">Checklist &amp; Routing Status</span>
                        <x-status-badges :badges="[$po->routing_status_badge]" />
                    </div>
                    @if($po->isIssued())
                        <div class="flex flex-wrap gap-2 pt-1">
                            <x-secondary-button href="{{ route('procurement.po-jo.pdf', ['folder' => $po->folder_id, 'po' => $po->id]) }}"
                                                target="_blank"
                                                size="sm"
                                                icon="print"
                                                class="flex-1 justify-center">
                                Print {{ $orderType }} PDF
                            </x-secondary-button>
                            @if($canManage && $po->routing_status === 'PO_CREATED')
                                <x-primary-button href="{{ route('transmittals.index', ['tab' => 'forward']) }}"
                                                  wire:navigate
                                                  size="sm"
                                                  icon="send"
                                                  class="flex-1 justify-center">
                                    Forward via Transmittal
                                </x-primary-button>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            {{-- Revisions & Cancellation Actions --}}
            @if($canReviseOrCancel && $folder)
                <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
                    <div class="px-5 py-3 border-b border-[#c3c6d1] bg-[#f9f9fe]">
                        <h3 class="font-bold text-xs uppercase tracking-wider text-[#001e40]">Edits, Revisions &amp; Cancellation</h3>
                    </div>
                    <div class="p-4 flex flex-col gap-2 text-xs">
                        <a href="{{ route('procurement.canvass', ['folderId' => $folder->id, 'clerical_edit' => 1]) }}"
                           wire:navigate
                           class="inline-flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-amber-50/70 border border-amber-200 text-amber-900 font-bold hover:bg-amber-100/70 transition-colors">
                            <span class="flex items-center gap-2">
                                <x-icon name="edit_note" class="text-[18px]" />
                                <span>Clerical Edit (Sync RFQ &rarr; AOC &rarr; {{ $orderType }})</span>
                            </span>
                            <x-icon name="chevron_right" class="text-[16px]" />
                        </a>

                        <button type="button"
                                wire:click="openAmendAocModal"
                                class="inline-flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-blue-50/70 border border-blue-200 text-[#001e40] font-bold hover:bg-blue-100/70 transition-colors text-left">
                            <span class="flex items-center gap-2">
                                <x-icon name="gavel" class="text-[18px]" />
                                <span>Major Revision (Amend AOC)</span>
                            </span>
                            <x-icon name="chevron_right" class="text-[16px]" />
                        </button>

                        <button type="button"
                                wire:click="openCancelOrderModal"
                                class="inline-flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl bg-red-50/70 border border-red-200 text-[#ba1a1a] font-bold hover:bg-red-100/70 transition-colors text-left">
                            <span class="flex items-center gap-2">
                                <x-icon name="cancel" class="text-[18px]" />
                                <span>Cancel {{ $orderType }} ({{ $po->po_number }})</span>
                            </span>
                            <x-icon name="chevron_right" class="text-[16px]" />
                        </button>
                    </div>
                </div>
            @endif

            {{-- Audit Trail --}}
            @if($folder)
                <div class="bg-white p-5 border border-[#c3c6d1] rounded-2xl shadow-sm space-y-3">
                    <h3 class="font-bold text-sm text-[#001e40] border-b border-[#eeedf2] pb-2">Document Audit Log</h3>
                    <div class="space-y-3 max-h-72 overflow-y-auto custom-scrollbar pr-1">
                        @forelse($folder->logs->sortByDesc('created_at') as $log)
                            <div class="flex items-start gap-2.5 text-xs">
                                <x-icon name="history" class="text-[15px] text-[#43474f] mt-0.5 shrink-0" />
                                <div class="min-w-0 flex-1">
                                    <p class="font-bold text-[#1a1c1f]">
                                        {{ str_replace('_', ' ', $log->action) }}
                                        <span class="font-medium text-[#43474f]">by {{ $log->actor?->fullname ?? 'System' }}</span>
                                    </p>
                                    @if($log->remarks)
                                        <p class="text-[#43474f] italic mt-0.5 leading-snug">{{ $log->remarks }}</p>
                                    @endif
                                    <span class="text-[9px] text-[#43474f]/60">{{ $log->created_at?->format('M d, Y h:i A') }}</span>
                                </div>
                            </div>
                        @empty
                            <p class="text-xs text-[#43474f]/60 italic">No audit entries yet.</p>
                        @endforelse
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Modal: Major Revision (Amend AOC) --}}
    @teleport('body')
    <div>
    @if($showAmendAocModal)
        <div class="fixed inset-0 bg-[#001e40]/50 backdrop-blur-sm z-[9999] flex items-center justify-center p-4"
             wire:click.self="$set('showAmendAocModal', false)"
             @keydown.escape.window="$wire.set('showAmendAocModal', false)">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden aim-scale-in">
                <div class="px-6 py-4 bg-blue-50 border-b border-blue-200 flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[#001e40]">Major Revision — Unlock &amp; Amend AOC</h3>
                    <x-icon-button wire:click="$set('showAmendAocModal', false)" icon="close" variant="tertiary" size="sm" tooltip="Close" />
                </div>
                <form wire:submit="confirmAmendAoc" class="p-6 space-y-4 text-xs">
                    <p class="text-[#43474f] leading-relaxed">
                        Returning for Major Revision unlocks supplier RFQs and the Abstract of Canvass (AOC), voids unapproved {{ $orderType }} draft(s) generated from the old AOC, and requires full Regional Canvasser &rarr; GSU Head &rarr; ASS Head re-approval.
                    </p>
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Reason for Major Revision <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <textarea wire:model="amendReason" rows="3" placeholder="e.g., Switch awarded supplier, update supplier bid eligibility, or re-canvass items..."
                                  class="w-full px-3.5 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"></textarea>
                        @error('amendReason') <p class="text-[11px] font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                        <x-secondary-button type="button" size="sm" wire:click="$set('showAmendAocModal', false)">Cancel</x-secondary-button>
                        <x-primary-button type="submit" size="sm" icon="gavel">Unlock AOC for Major Revision</x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    @endif
    </div>
    @endteleport

    {{-- Modal: Cancel PO / JO --}}
    @teleport('body')
    <div>
    @if($showCancelOrderModal)
        <div class="fixed inset-0 bg-[#001e40]/50 backdrop-blur-sm z-[9999] flex items-center justify-center p-4"
             wire:click.self="$set('showCancelOrderModal', false)"
             @keydown.escape.window="$wire.set('showCancelOrderModal', false)">
            <div class="bg-white border border-[#c3c6d1] rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden aim-scale-in">
                <div class="px-6 py-4 bg-red-50 border-b border-red-200 flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[#ba1a1a]">Cancel {{ $docLabel }} ({{ $po->po_number }})</h3>
                    <x-icon-button wire:click="$set('showCancelOrderModal', false)" icon="close" variant="tertiary" size="sm" tooltip="Close" />
                </div>
                <form wire:submit="confirmCancelOrder" class="p-6 space-y-4 text-xs">
                    <p class="text-[#43474f] leading-relaxed">
                        Permanently cancels <strong>{{ $po->po_number }}</strong> and rejects any pending approval tasks.
                    </p>
                    <div>
                        <label class="block text-[10px] font-bold uppercase tracking-wider text-[#001e40] mb-1">
                            Cancellation Reason <span class="text-[#ba1a1a]">*</span>
                        </label>
                        <textarea wire:model="cancelReason" rows="3" placeholder="State the reason for cancelling this {{ $orderType }}..."
                                  class="w-full px-3.5 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#ba1a1a] outline-none"></textarea>
                        @error('cancelReason') <p class="text-[11px] font-bold text-[#ba1a1a] mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-[#eeedf2]">
                        <x-secondary-button type="button" size="sm" wire:click="$set('showCancelOrderModal', false)">Keep {{ $orderType }}</x-secondary-button>
                        <x-danger-button type="submit" size="sm" icon="cancel">Confirm Cancel {{ $orderType }}</x-danger-button>
                    </div>
                </form>
            </div>
        </div>
    @endif
    </div>
    @endteleport
</div>
