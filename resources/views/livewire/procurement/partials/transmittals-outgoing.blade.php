{{-- Outgoing / Sent Transmittals --}}
<div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
    <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe]">
        <h3 class="font-bold text-[#001e40] text-lg">Sent Document Transmittals</h3>
        <p class="text-xs text-[#43474f] mt-0.5">Track receipt status of every transmittal you have forwarded and reprint official transmittal slips.</p>
    </div>

    <div class="overflow-x-auto custom-scrollbar">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Transmittal No.</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">From → To</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center">Documents</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Total Amount</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Date Sent</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Receipt Status</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                @forelse ($outgoingTransmittals as $trm)
                    <tr class="hover:bg-[#f4f3f8] transition-colors">
                        <td class="p-table-cell-padding">
                            <div class="font-mono font-bold text-[#001e40]">{{ $trm->transmittal_number }}</div>
                            <div class="text-[11px] text-[#43474f]">{{ $trm->stage_label }}</div>
                        </td>
                        <td class="p-table-cell-padding">
                            <div class="text-xs font-semibold text-[#1a1c1f]">{{ $trm->from_office }}</div>
                            <div class="text-[11px] text-[#001e40] font-bold">→ {{ $trm->to_office }}</div>
                        </td>
                        <td class="p-table-cell-padding text-center font-bold text-[#001e40]">{{ $trm->items->count() ?: $trm->folders->count() }}</td>
                        <td class="p-table-cell-padding text-right font-mono font-bold text-[#001e40] whitespace-nowrap">
                            @php
                                $sentTotal = $trm->items->sum(fn ($it) => $it->purchase_order_id && $it->purchaseOrder
                                    ? (float) $it->purchaseOrder->total_amount
                                    : (float) ($it->folder?->prItems->sum('estimated_total_cost') ?? 0));
                                if ($sentTotal <= 0 && $trm->folders->isNotEmpty()) {
                                    $sentTotal = $trm->folders->sum(fn ($f) => (float) $f->prItems->sum('estimated_total_cost'));
                                }
                            @endphp
                            ₱{{ number_format($sentTotal, 2) }}
                        </td>
                        <td class="p-table-cell-padding text-xs text-[#43474f]">{{ $trm->forwarded_at?->format('M d, Y h:i A') }}</td>
                        <td class="p-table-cell-padding">
                            @if ($trm->received_at)
                                <div class="flex flex-col gap-0.5">
                                    <span class="inline-flex items-center gap-1 w-fit px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Received {{ $trm->received_at->format('M d, h:i A') }}
                                    </span>
                                    <span class="text-[11px] text-[#43474f]">by {{ $trm->receivedBy?->fullname ?? '—' }}</span>
                                </div>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-amber-50 text-amber-800 border border-amber-200">
                                    In Transit · Pending Receipt
                                </span>
                            @endif
                        </td>
                        <td class="p-table-cell-padding text-right">
                            <div class="flex justify-end">
                                <x-icon-button href="{{ route('procurement.transmittal.pdf', $trm->id) }}"
                                               target="_blank"
                                               icon="print"
                                               variant="tertiary"
                                               size="sm"
                                               tooltip="View / Print Transmittal Slip" />
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-6 py-16 text-center">
                            <div class="flex flex-col items-center gap-2 text-[#43474f]">
                                <x-icon name="outbox" class="text-[48px] text-[#c3c6d1]" />
                                <p class="font-bold text-[#001e40]">No Sent Transmittals</p>
                                <p class="text-xs max-w-sm">Forwarded transmittals will appear here with real-time recipient confirmation.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
