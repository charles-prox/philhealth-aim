{{-- Bulk Forward to CU Processor + Transmittal History --}}
<div class="flex flex-col gap-6">
    {{-- Ready for Transmittal Queue --}}
    <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
            <div>
                <h3 class="font-bold text-[#001e40] text-lg">Ready to Forward to Comptrollership Unit (CU Processor)</h3>
                <p class="text-xs text-[#43474f] mt-0.5">Select one or more verified & numbered PRs to generate a bulk Transmittal sheet.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select wire:model.live="officeFilter"
                        class="pl-3 pr-8 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs font-semibold text-[#001e40] focus:ring-2 focus:ring-[#001e40] outline-none">
                    <option value="all">All Offices</option>
                    @foreach($offices as $office)
                        <option value="{{ $office->id }}">{{ $office->acronym ? "{$office->acronym} — {$office->name}" : $office->name }}</option>
                    @endforeach
                </select>
                @if ($readyForTransmittal->isNotEmpty())
                    <button type="button"
                            wire:click="toggleSelectAllTransmittal"
                            class="px-3 py-2 text-xs font-bold text-[#001e40] bg-white border border-[#c3c6d1] hover:border-[#001e40] rounded-lg transition-all">
                        {{ count($selectedForTransmittal) === $readyForTransmittal->count() ? 'Clear Selection' : 'Select All (' . $readyForTransmittal->count() . ')' }}
                    </button>
                @endif
            </div>
        </div>

        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                        <th class="p-table-cell-padding w-10 text-center">
                            <input type="checkbox"
                                   wire:click="toggleSelectAllTransmittal"
                                   @checked($readyForTransmittal->isNotEmpty() && count($selectedForTransmittal) === $readyForTransmittal->count())
                                   class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                        </th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">PR Number</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Tracking No.</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">End-User / Office</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Purpose</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                    @forelse ($readyForTransmittal as $folder)
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
                            <td class="p-table-cell-padding text-center">
                                <input type="checkbox"
                                       wire:model.live="selectedForTransmittal"
                                       value="{{ $folder->id }}"
                                       class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                            </td>
                            <td class="p-table-cell-padding font-mono font-bold text-[#001e40]">{{ $folder->pr_number }}</td>
                            <td class="p-table-cell-padding font-mono text-xs text-[#43474f]">{{ $folder->tracking_number }}</td>
                            <td class="p-table-cell-padding">
                                <div class="font-bold text-[#001e40] leading-snug">{{ $folder->end_user_name }}</div>
                                <div class="text-[11px] text-[#43474f] mt-0.5">{{ $folder->office_display_label }}</div>
                            </td>
                            <td class="p-table-cell-padding text-[#43474f] max-w-xs truncate">{{ $folder->overall_purpose ?: '—' }}</td>
                            <td class="p-table-cell-padding text-right font-bold text-[#001e40]">₱{{ number_format($folder->prItems->sum('estimated_total_cost'), 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-16 text-center">
                                <div class="flex flex-col items-center gap-2 text-[#43474f]">
                                    <x-icon name="outbox" class="text-[48px] text-[#c3c6d1]" />
                                    <p class="font-bold text-[#001e40]">No PRs Waiting for Transmittal</p>
                                    <p class="text-xs max-w-sm">Verify attachments and assign official PR numbers in GSU Inbox to queue PRs for bulk transmittal to CU Processor.</p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($readyForTransmittal->isNotEmpty())
            <div class="p-gutter border-t border-[#c3c6d1] bg-[#f9f9fe] flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4">
                <input type="text"
                       wire:model="transmittalRemarks"
                       placeholder="Optional transmittal remarks (e.g., Batch 1 for FY 2026 MOOE)..."
                       class="flex-1 px-4 py-2.5 bg-white border border-[#c3c6d1] rounded-lg text-sm focus:ring-2 focus:ring-[#001e40] outline-none"/>

                <button type="button"
                        @disabled(empty($selectedForTransmittal))
                        @click="$dispatch('confirm', {
                            title: 'Create Transmittal & Forward?',
                            message: 'Generate an official Transmittal Slip and forward ' + {{ count($selectedForTransmittal) }} + ' selected PR(s) to the Comptrollership Unit (CU Processor)? Please print 2 copies of the transmittal so the receiving officer can sign both (1 copy for the receiving officer and 1 copy for the forwarding officer).',
                            type: 'info',
                            icon: 'send',
                            confirmLabel: 'Create & Forward',
                            onConfirm: () => $wire.forwardBulkToCu()
                        })"
                        class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-[#001e40] hover:bg-[#003366] text-white text-xs font-bold rounded-lg shadow-sm transition-all disabled:opacity-40 disabled:pointer-events-none">
                    <x-icon name="send" class="text-[18px]" />
                    <span>Create Transmittal & Forward ({{ count($selectedForTransmittal) }})</span>
                </button>
            </div>
        @endif
    </div>

    {{-- Transmittal History --}}
    <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
        <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe]">
            <h3 class="font-bold text-[#001e40] text-lg">Transmittals Sent to CU Processor</h3>
        </div>
        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Transmittal No.</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Forwarded By</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Date Sent</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-center">PR Count</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">CU Status</th>
                        <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                    @forelse ($gsuTransmittals as $trm)
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
                            <td class="p-table-cell-padding font-mono font-bold text-[#001e40]">{{ $trm->transmittal_number }}</td>
                            <td class="p-table-cell-padding text-[#1a1c1f]">{{ $trm->forwardedBy?->fullname ?? '—' }}</td>
                            <td class="p-table-cell-padding text-[#43474f]">{{ $trm->forwarded_at?->format('M d, Y h:i A') }}</td>
                            <td class="p-table-cell-padding text-center font-bold text-[#001e40]">{{ $trm->folders->count() }}</td>
                            <td class="p-table-cell-padding">
                                @if ($trm->received_at)
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Received {{ $trm->received_at->format('M d') }}
                                    </span>
                                @else
                                    <span class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase bg-amber-50 text-amber-800 border border-amber-200">
                                        Awaiting CU Receipt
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
                                                   tooltip="View / Print Transmittal" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-xs text-[#43474f]/70">No transmittals have been sent to CU Processor yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
