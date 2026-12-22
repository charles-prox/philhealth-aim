<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Canvassing & Abstract of Canvass Desk')

    {{-- Compact Standard KPI Strip --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 aim-stagger">
        <x-kpi-card
            label="For Regional Canvass"
            :value="number_format($stats['for_canvassing'])"
            icon="pending_actions"
            color="amber"
        />
        <x-kpi-card
            label="For AOC Creation"
            :value="number_format($stats['for_aoc'])"
            icon="gavel"
            color="navy"
        />
        <x-kpi-card
            label="Signed AOCs"
            :value="number_format($stats['awarded'])"
            icon="verified_user"
            color="emerald"
        />
    </div>

    <div class="bg-white border border-[#c3c6d1] rounded-2xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="font-h2 text-h2 text-[#001e40]">Canvass &amp; Abstract of Canvass Queue</h3>
                <p class="text-xs text-[#43474f] mt-1">Record supplier RFQ bids, review lowest bids or justify overrides, and sign the Abstract of Canvass (AOC).</p>
            </div>
            @php
                $canvassOfficeOptions = ['all' => 'All Offices'] + $offices->mapWithKeys(fn ($office) => [
                    (string) $office->id => $office->acronym ? "{$office->acronym} — {$office->name}" : $office->name,
                ])->all();
            @endphp
            <div class="w-full sm:w-60">
                <x-form-select
                    size="sm"
                    icon="apartment"
                    searchable
                    placeholder="All Offices"
                    wire:model.live="officeFilter"
                    :options="$canvassOfficeOptions"
                />
            </div>
        </div>

        <div class="flex border-b border-[#eeedf2] bg-[#f9f9fe] px-6 py-2 gap-2 flex-shrink-0">
            <button type="button" wire:click="$set('activeTab', 'PENDING')"
                    class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 shrink-0 {{ $activeTab === 'PENDING' ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                <x-icon name="pending_actions" class="text-[16px]" />
                <span>Pending Canvass / AOC</span>
                @if(($stats['for_canvassing'] + $stats['for_aoc']) > 0)
                    <span class="bg-[#ba1a1a] text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $stats['for_canvassing'] + $stats['for_aoc'] }}</span>
                @endif
            </button>
            <button type="button" wire:click="$set('activeTab', 'FINALIZED')"
                    class="px-4 py-2 text-xs font-bold rounded-lg transition-all flex items-center gap-2 shrink-0 {{ $activeTab === 'FINALIZED' ? 'bg-[#001e40] text-white shadow-sm' : 'hover:bg-[#eeedf2] text-[#43474f] hover:text-[#001e40]' }}">
                <x-icon name="history" class="text-[16px]" />
                <span>Finalized AOCs</span>
                @if($stats['awarded'] > 0)
                    <span class="bg-[#c3c6d1] text-[#43474f] text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none">{{ $stats['awarded'] }}</span>
                @endif
            </button>
        </div>

        <x-skeleton variant="table" :rows="5" :cols="7" :showHeader="false" class="!border-0 !rounded-none !shadow-none" wire:loading wire:target="activeTab, officeFilter" />
        <div wire:loading.remove wire:target="activeTab, officeFilter" class="overflow-x-auto custom-scrollbar">
            <table class="w-full border-collapse text-left bg-white">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1] text-xs font-bold text-[#001e40] uppercase tracking-wider">
                        <th class="p-table-cell-padding">PR / AOC No.</th>
                        <th class="p-table-cell-padding">End-User / Origin</th>
                        <th class="p-table-cell-padding">Purpose</th>
                        <th class="p-table-cell-padding text-right">Total Amount</th>
                        <th class="p-table-cell-padding text-center">RFQs</th>
                        <th class="p-table-cell-padding">Status</th>
                        <th class="p-table-cell-padding text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                    @forelse ($folders as $folder)
                        <tr class="{{ $folder->urgency_row_class }}">
                            <td class="p-table-cell-padding">
                                <div class="font-mono font-bold text-[#001e40]">{{ $folder->pr_number ?: $folder->tracking_number }}</div>
                                @if ($folder->aoc_number)
                                    <div class="font-mono text-[11px] text-emerald-700 font-bold">{{ $folder->aoc_number }}</div>
                                @endif
                            </td>
                            <td class="p-table-cell-padding">
                                <div class="font-bold text-[#001e40] leading-snug">{{ $folder->end_user_name }}</div>
                                <div class="text-[11px] text-[#43474f] mt-0.5">{{ $folder->origin_group_label }} · {{ $folder->office_display_label }}</div>
                            </td>
                            <td class="p-table-cell-padding text-[#43474f] max-w-xs">
                                <div class="truncate" title="{{ $folder->overall_purpose ?: '—' }}">{{ $folder->overall_purpose ?: '—' }}</div>
                                @if(!empty($folder->resolved_event_dates))
                                    <div class="mt-1 flex items-center gap-1.5 text-[11px] {{ $folder->needs_po_reservation ? 'font-bold text-[#ba1a1a]' : ($folder->event_urgency_level === 'soon' ? 'font-bold text-amber-800' : 'font-medium text-[#43474f]') }}">
                                        <x-icon name="event" class="text-[13px] shrink-0" />
                                        <span>Event: {{ $folder->formatted_event_dates }}</span>
                                    </div>
                                @endif
                            </td>
                            <td class="p-table-cell-padding text-right font-mono font-bold text-[#001e40] whitespace-nowrap">
                                ₱{{ number_format((float) $folder->prItems->sum('estimated_total_cost'), 2) }}
                            </td>
                            <td class="p-table-cell-padding text-center">
                                @php $rfqCount = $folder->quotations->count(); @endphp
                                <button type="button"
                                        wire:click="openRfqSummaryModal('{{ $folder->id }}')"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold transition-all active:scale-95 whitespace-nowrap {{ $rfqCount > 0 ? 'bg-white border-[#c3c6d1] text-[#001e40] hover:bg-[#f4f3f8] hover:border-[#001e40] shadow-xs' : 'bg-[#f9f9fe] border-dashed border-[#c3c6d1] text-[#43474f]/70 hover:text-[#001e40] hover:border-[#001e40]' }}"
                                        title="View recorded RFQ summary and uploaded scans">
                                    <x-icon name="receipt_long" class="text-[15px]" />
                                    <span>{{ $rfqCount > 0 ? "View RFQs ({$rfqCount})" : 'No RFQs' }}</span>
                                </button>
                            </td>
                            <td class="p-table-cell-padding">
                                <x-status-badges :folder="$folder" />
                            </td>
                            <td class="p-table-cell-padding text-right">
                                <div class="flex items-center justify-end gap-1">
                                    @if ($folder->aoc_signed_at)
                                        <x-icon-button href="{{ route('procurement.aoc.pdf', $folder->id) }}"
                                                       target="_blank"
                                                       icon="print"
                                                       variant="secondary"
                                                       size="sm"
                                                       tooltip="Print Abstract of Canvass (PDF)" />
                                    @endif
                                    @if ($folder->status === 'AWARDED' && auth()->user()->hasRole('Procurement Officer') && $folder->requiresPoJo())
                                        @php
                                            $firstOrder = $folder->purchaseOrders->first(fn ($o) => $o->isIssued());
                                        @endphp
                                        @if ($firstOrder)
                                            <x-icon-button href="{{ route('procurement.po.review', $firstOrder->id) }}"
                                                           wire:navigate
                                                           icon="checklist"
                                                           variant="success-ghost"
                                                           size="sm"
                                                           tooltip="Review &amp; Finalize {{ $firstOrder->order_type }} ({{ $firstOrder->po_number }})" />
                                        @else
                                            <x-icon-button wire:click="generateOrdersFromAoc('{{ $folder->id }}')"
                                                           icon="receipt_long"
                                                           variant="success-ghost"
                                                           size="sm"
                                                           tooltip="Auto-Generate {{ $folder->order_document_type }} from Approved AOC" />
                                        @endif
                                    @endif
                                    <x-icon-button href="{{ route('procurement.canvass', ['folderId' => $folder->id, 'tab' => $folder->aoc_signed_at ? 'aoc' : 'rfqs']) }}"
                                                   wire:navigate
                                                   :icon="$folder->aoc_signed_at ? 'visibility' : 'gavel'"
                                                   variant="primary"
                                                   size="sm"
                                                   :tooltip="$folder->aoc_signed_at ? 'View / Amend AOC & Assign Order' : 'Open Canvass & AOC Workspace'" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="p-16 text-center text-[#43474f]/60 italic">
                                <div class="flex flex-col items-center gap-3">
                                    <x-icon :name="$activeTab === 'PENDING' ? 'task_alt' : 'history'" class="text-[48px] text-[#c3c6d1]" />
                                    <p class="font-bold text-[#001e40]">
                                        {{ $activeTab === 'PENDING' ? 'No Pending Canvassing / AOC Tasks' : 'No Finalized AOCs Yet' }}
                                    </p>
                                    <p class="text-xs">Purchase Requests routed to Canvassing or AOC Creation will appear here.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Global Teleported Modal: RFQ Summary & Uploaded Copies --}}
    @if ($viewingRfqFolder)
        @teleport('body')
            <div class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-[#001e40]/45 backdrop-blur-sm"
                 x-data
                 @keydown.escape.window="$wire.closeRfqSummaryModal()"
                 @click.self="$wire.closeRfqSummaryModal()">
                <div class="w-full max-w-3xl bg-white rounded-2xl shadow-2xl border border-[#c3c6d1] overflow-hidden max-h-[88vh] flex flex-col">
                    {{-- Header --}}
                    <div class="px-6 py-4 bg-gradient-to-r from-[#001e40] to-[#1f477b] text-white flex items-center justify-between gap-4 shrink-0">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <x-icon name="receipt_long" class="text-[20px] text-white/90 shrink-0" />
                                <h3 class="text-sm font-bold truncate">
                                    Recorded RFQs — {{ $viewingRfqFolder->pr_number ?: $viewingRfqFolder->tracking_number }}
                                </h3>
                                <span class="px-2 py-0.5 rounded-full bg-white/15 text-[10px] font-bold shrink-0">
                                    {{ $viewingRfqFolder->quotations->count() }} {{ \Illuminate\Support\Str::plural('RFQ', $viewingRfqFolder->quotations->count()) }}
                                </span>
                            </div>
                            <p class="text-[11px] text-white/80 truncate mt-0.5">{{ $viewingRfqFolder->overall_purpose }}</p>
                        </div>
                        <button type="button" wire:click="closeRfqSummaryModal" class="p-1 rounded-lg text-white/80 hover:text-white hover:bg-white/10 transition-colors">
                            <x-icon name="close" class="text-[20px]" />
                        </button>
                    </div>

                    {{-- Body --}}
                    <div class="p-6 overflow-y-auto space-y-4 custom-scrollbar">
                        @forelse ($viewingRfqFolder->quotations as $idx => $quotation)
                            <div class="border border-[#c3c6d1] rounded-xl overflow-hidden bg-white">
                                <div class="px-4 py-3 bg-[#f9f9fe] border-b border-[#eeedf2] flex flex-wrap items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="px-1.5 py-0.5 rounded bg-[#001e40] text-white text-[10px] font-bold">RFQ #{{ $idx + 1 }}</span>
                                            <h4 class="text-xs font-bold text-[#001e40]">{{ $quotation->supplier?->name ?? 'Supplier' }}</h4>
                                            @if ($quotation->is_winning_bid)
                                                <span class="px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10px] font-bold uppercase">Awarded</span>
                                            @endif
                                        </div>
                                        @if ($quotation->supplier?->address)
                                            <p class="text-[11px] text-[#43474f] mt-0.5">{{ $quotation->supplier->address }}</p>
                                        @endif
                                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 mt-1.5 text-[11px] text-[#43474f]">
                                            <span>Total Bid: <strong class="font-mono text-[#001e40]">₱{{ number_format($quotation->total_bid_amount, 2) }}</strong></span>
                                            @if ($quotation->delivery_period)
                                                <span>Delivery: <strong>{{ $quotation->delivery_period }}</strong></span>
                                            @endif
                                            @if ($quotation->terms_of_payment)
                                                <span>Payment: <strong>{{ $quotation->terms_of_payment }}</strong></span>
                                            @endif
                                            @if ($quotation->warranty_terms)
                                                <span>Warranty: <strong>{{ $quotation->warranty_terms }}</strong></span>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-1.5 shrink-0">
                                        @if ($quotation->scanned_rfq_attachment_id)
                                            <a href="{{ route('admin.file-stream', $quotation->scanned_rfq_attachment_id) }}"
                                               target="_blank"
                                               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#001e40] hover:bg-[#1f477b] text-white text-[11px] font-bold transition-colors shadow-xs">
                                                <x-icon name="visibility" class="text-[15px]" />
                                                <span>View Scanned Copy</span>
                                            </a>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-500 text-[10px] font-bold">
                                                No Scanned Copy
                                            </span>
                                        @endif
                                    </div>
                                </div>

                                <div class="px-4 py-2.5 overflow-x-auto">
                                    <table class="w-full text-left border-collapse text-xs">
                                        <thead>
                                            <tr class="text-[10px] text-[#43474f] uppercase border-b border-[#eeedf2]">
                                                <th class="py-1.5 pr-3">Item Description</th>
                                                <th class="py-1.5 text-right whitespace-nowrap">Qty</th>
                                                <th class="py-1.5 text-right whitespace-nowrap">Unit Price</th>
                                                <th class="py-1.5 text-right whitespace-nowrap">Total Price</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-[#eeedf2]">
                                            @foreach ($viewingRfqFolder->prItems as $item)
                                                @php $qi = $quotation->items->firstWhere('pr_item_id', $item->id); @endphp
                                                <tr>
                                                    <td class="py-1.5 pr-3 text-[#1a1c1f]">{{ $item->item_desc }}</td>
                                                    <td class="py-1.5 text-right whitespace-nowrap text-[#43474f]">{{ number_format($item->total_qty) }} {{ $item->unit }}</td>
                                                    <td class="py-1.5 text-right font-mono">
                                                        @if ($qi && $qi->is_not_available)
                                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 text-[10px] font-sans font-bold">N/A</span>
                                                        @else
                                                            {{ $qi && $qi->unit_price !== null ? '₱' . number_format($qi->unit_price, 2) : '—' }}
                                                        @endif
                                                    </td>
                                                    <td class="py-1.5 text-right font-mono font-bold text-[#001e40]">
                                                        @if ($qi && $qi->is_not_available)
                                                            <span class="text-slate-400 text-[10px] font-sans font-semibold italic">Cannot Quote</span>
                                                        @else
                                                            {{ $qi && $qi->total_price !== null ? '₱' . number_format($qi->total_price, 2) : '—' }}
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @empty
                            <div class="py-12 text-center border border-dashed border-[#c3c6d1] rounded-xl bg-[#f9f9fe] text-xs text-[#43474f]">
                                <x-icon name="receipt_long" class="text-[40px] text-[#c3c6d1] mx-auto mb-2" />
                                <p class="font-bold text-[#001e40]">No RFQ Quotations Recorded Yet</p>
                                <p class="mt-1">Open the Canvass workspace to record supplier bids and upload scanned signed RFQ copies.</p>
                            </div>
                        @endforelse
                    </div>

                    {{-- Footer --}}
                    <div class="px-6 py-3.5 bg-[#f9f9fe] border-t border-[#eeedf2] flex items-center justify-between gap-3 shrink-0">
                        <a href="{{ route('procurement.canvass', $viewingRfqFolder->id) }}"
                           wire:navigate
                           class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-[#001e40] hover:bg-[#1f477b] text-white text-xs font-bold transition-colors">
                            <x-icon name="gavel" class="text-[16px]" />
                            <span>Open Canvass Workspace</span>
                        </a>
                        <x-secondary-button type="button" wire:click="closeRfqSummaryModal">Close</x-secondary-button>
                    </div>
                </div>
            </div>
        @endteleport
    @endif
</div>
