{{-- Incoming Transmittals to Receive --}}
<div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
    <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe]">
        <h3 class="font-bold text-[#001e40] text-lg">Incoming Document Transmittals</h3>
        <p class="text-xs text-[#43474f] mt-0.5">When physical documents arrive, click <strong>Receive</strong> here while signing both printed copies of the Transmittal Slip (1 copy for the receiving officer and 1 copy for the forwarding officer).</p>
    </div>

    <div class="overflow-x-auto custom-scrollbar">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Transmittal No.</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">From</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Documents Included</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Total Amount</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Date Forwarded</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Status</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                @forelse ($incomingTransmittals as $trm)
                    <tr class="hover:bg-[#f4f3f8] transition-colors">
                        <td class="p-table-cell-padding">
                            <div class="font-mono font-bold text-[#001e40]">{{ $trm->transmittal_number }}</div>
                            <div class="text-[11px] text-[#43474f]">{{ $trm->stage_label }}</div>
                        </td>
                        <td class="p-table-cell-padding">
                            <div class="font-semibold text-[#1a1c1f]">{{ $trm->forwardedBy?->fullname ?? '—' }}</div>
                            <div class="text-[11px] text-[#43474f]">{{ $trm->from_office }}</div>
                        </td>
                        <td class="p-table-cell-padding">
                            <div class="flex flex-wrap gap-1">
                                @foreach ($trm->items->take(3) as $item)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-[#eeedf2] text-[#001e40] font-mono text-[11px] font-bold">
                                        <span class="text-[9px] font-extrabold text-[#43474f]">{{ $item->resolved_document_type }}</span>
                                        <span>{{ $item->document_reference }}</span>
                                    </span>
                                @endforeach
                                @if ($trm->items->count() > 3)
                                    <span class="px-2 py-0.5 rounded bg-blue-50 text-[#001e40] text-[11px] font-bold">
                                        +{{ $trm->items->count() - 3 }} more
                                    </span>
                                @endif
                            </div>
                            @if ($trm->remarks)
                                <p class="text-[11px] text-[#43474f] italic mt-1 truncate max-w-xs">{{ $trm->remarks }}</p>
                            @endif
                        </td>
                        <td class="p-table-cell-padding text-right font-mono font-bold text-[#001e40] whitespace-nowrap">
                            @php
                                $trmTotal = $trm->items->sum(fn ($it) => $it->purchase_order_id && $it->purchaseOrder
                                    ? (float) $it->purchaseOrder->total_amount
                                    : (float) ($it->folder?->prItems->sum('estimated_total_cost') ?? 0));
                                if ($trmTotal <= 0 && $trm->folders->isNotEmpty()) {
                                    $trmTotal = $trm->folders->sum(fn ($f) => (float) $f->prItems->sum('estimated_total_cost'));
                                }
                            @endphp
                            ₱{{ number_format($trmTotal, 2) }}
                        </td>
                        <td class="p-table-cell-padding text-xs text-[#43474f]">
                            {{ $trm->forwarded_at?->format('M d, Y h:i A') }}
                        </td>
                        <td class="p-table-cell-padding">
                            @php
                                $receivedItemCount = $trm->items->filter(fn ($i) => $i->isReceived())->count();
                                $totalItemCount = $trm->items->count();
                                $pendingAging = $trm->pending_receipt_aging_badge;
                            @endphp
                            <div class="inline-flex flex-wrap items-center gap-1">
                                @if ($trm->received_at)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>
                                        Received {{ $trm->received_at->format('M d') }}
                                    </span>
                                @elseif ($trm->isPartiallyReceived())
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-blue-50 text-blue-800 border border-blue-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                                        Partial ({{ $receivedItemCount }}/{{ $totalItemCount }})
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-amber-50 text-amber-800 border border-amber-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Pending Receipt
                                    </span>
                                @endif
                                @if ($pendingAging)
                                    <x-status-badges :badges="[$pendingAging]" />
                                @endif
                            </div>
                        </td>
                        <td class="p-table-cell-padding text-right">
                            <div class="flex items-center justify-end gap-1">
                                <x-icon-button href="{{ route('procurement.transmittal.pdf', $trm->id) }}"
                                               target="_blank"
                                               icon="print"
                                               variant="tertiary"
                                               size="sm"
                                               tooltip="View / Print Transmittal Slip" />

                                @if (!$trm->received_at)
                                    <x-icon-button wire:click="openReceiveModal('{{ $trm->id }}')"
                                                   icon="fact_check"
                                                   variant="success-ghost"
                                                   size="sm"
                                                   tooltip="Verify Checklist & Receive" />
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-6 py-16 text-center">
                            <div class="flex flex-col items-center gap-2 text-[#43474f]">
                                <x-icon name="move_to_inbox" class="text-[48px] text-[#c3c6d1]" />
                                <p class="font-bold text-[#001e40]">No Incoming Transmittals</p>
                                <p class="text-xs max-w-sm">Documents forwarded to you, your office, or your role will appear here for receipt confirmation.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
