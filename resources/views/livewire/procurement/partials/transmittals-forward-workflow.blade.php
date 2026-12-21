{{-- Workflow Next-Step Bulk Forwarding Table & Action Bar --}}
<div class="overflow-x-auto custom-scrollbar max-h-[380px] overflow-y-auto">
    <table class="w-full text-left border-collapse">
        <thead class="sticky top-0 z-10">
            <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                <th class="p-table-cell-padding w-10 text-center">
                    <input type="checkbox" wire:click="toggleSelectAllWorkflow"
                           @checked($workflowForwardable->isNotEmpty() && count($selectedWorkflowFolders) === $workflowForwardable->count())
                           class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                </th>
                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">PR / Tracking No.</th>
                @if ($showEndUserColumn ?? false)
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">End-User / Office</th>
                @endif
                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Purpose</th>
                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Current Status</th>
                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Forward To (Next Officer)</th>
                <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Amount</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
            @forelse ($workflowForwardable as $doc)
                @php $meta = $workflowMetaMap[$doc->id] ?? null; @endphp
                <tr class="hover:bg-[#f4f3f8] transition-colors">
                    <td class="p-table-cell-padding text-center">
                        <input type="checkbox" wire:model.live="selectedWorkflowFolders" value="{{ $doc->id }}"
                               class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                    </td>
                    <td class="p-table-cell-padding">
                        <div class="font-mono font-bold text-[#001e40]">{{ $doc->pr_number ?: $doc->tracking_number }}</div>
                        @if ($doc->pr_number)
                            <div class="font-mono text-[11px] text-[#43474f]">{{ $doc->tracking_number }}</div>
                        @endif
                    </td>
                    @if ($showEndUserColumn ?? false)
                        <td class="p-table-cell-padding">
                            <div class="font-bold text-[#001e40] leading-snug">{{ $doc->end_user_name }}</div>
                            <div class="text-[11px] text-[#43474f] mt-0.5">{{ $doc->office_display_label }}</div>
                        </td>
                    @endif
                    <td class="p-table-cell-padding text-[#43474f] max-w-xs truncate">{{ $doc->overall_purpose ?: '—' }}</td>
                    <td class="p-table-cell-padding">
                        <x-status-badges :folder="$doc" />
                    </td>
                    <td class="p-table-cell-padding text-xs font-bold text-[#001e40]">
                        → {{ $meta['to_office'] ?? 'Next Officer' }}
                    </td>
                    <td class="p-table-cell-padding text-right font-bold text-[#001e40]">
                        ₱{{ number_format($doc->prItems->sum('estimated_total_cost'), 2) }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ ($showEndUserColumn ?? false) ? 7 : 6 }}" class="px-6 py-16 text-center">
                        <div class="flex flex-col items-center gap-2 text-[#43474f]">
                            <x-icon name="outbox" class="text-[48px] text-[#c3c6d1]" />
                            <p class="font-bold text-[#001e40]">No Signed PRs Waiting to Forward</p>
                            <p class="text-xs max-w-sm">Once you sign a Purchase Request on the Review page, it will appear here so you can create a Transmittal Slip and forward it to the next officer.</p>
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@if ($workflowForwardablePos->isNotEmpty())
    <div class="border-t-2 border-[#001e40]/20 bg-[#f4f3f8]/60 px-4 py-2.5 flex items-center justify-between">
        <span class="text-xs font-bold uppercase tracking-wider text-[#001e40] flex items-center gap-1.5">
            <x-icon name="receipt_long" class="text-[16px]" />
            <span>Purchase Orders &amp; Job Orders Ready to Forward ({{ $workflowForwardablePos->count() }})</span>
        </span>
    </div>
    <div class="overflow-x-auto custom-scrollbar max-h-[340px] overflow-y-auto">
        <table class="w-full text-left border-collapse">
            <thead class="sticky top-0 z-10">
                <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                    <th class="p-table-cell-padding w-10 text-center">
                        <input type="checkbox" wire:click="toggleSelectAllWorkflowPos"
                               @checked($workflowForwardablePos->isNotEmpty() && count($selectedWorkflowPos) === $workflowForwardablePos->count())
                               class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                    </th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">PO / JO &amp; PR No.</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Supplier &amp; Office</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Current Status</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Forward To (Next Officer)</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider text-right">Total Amount</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#c3c6d1] text-[13px] bg-white">
                @foreach ($workflowForwardablePos as $poItem)
                    @php $poMeta = $workflowPoMetaMap[$poItem->id] ?? null; @endphp
                    <tr class="hover:bg-[#f4f3f8] transition-colors">
                        <td class="p-table-cell-padding text-center">
                            <input type="checkbox" wire:model.live="selectedWorkflowPos" value="{{ $poItem->id }}"
                                   class="rounded border-[#c3c6d1] text-[#001e40] focus:ring-[#001e40]"/>
                        </td>
                        <td class="p-table-cell-padding">
                            <div class="font-mono font-bold text-[#001e40]">{{ $poItem->po_number }}</div>
                            <div class="font-mono text-[11px] text-[#43474f]">PR: {{ $poItem->folder?->pr_number ?: $poItem->folder?->tracking_number }}</div>
                        </td>
                        <td class="p-table-cell-padding">
                            <div class="font-bold text-[#001e40]">{{ $poItem->supplier?->name ?? '—' }}</div>
                            <div class="text-[11px] text-[#43474f]">{{ $poItem->folder?->office_display_label }}</div>
                        </td>
                        <td class="p-table-cell-padding">
                            <x-status-badges :badges="[$poItem->routing_status_badge]" />
                        </td>
                        <td class="p-table-cell-padding text-xs font-bold text-[#001e40]">
                            → {{ $poMeta['to_office'] ?? 'Next Officer' }}
                        </td>
                        <td class="p-table-cell-padding text-right font-mono font-bold text-[#001e40]">
                            ₱{{ number_format((float) $poItem->total_amount, 2) }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="p-gutter border-t border-[#c3c6d1] bg-[#f9f9fe] flex flex-col gap-3">
        @error('selectedWorkflowPos') <p class="text-xs font-bold text-[#ba1a1a]">{{ $message }}</p> @enderror
        <div class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4">
            <input type="text" wire:model="forwardRemarks" placeholder="Optional PO/JO forwarding remarks..."
                   class="flex-1 px-4 py-2.5 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"/>

            <button type="button"
                    @disabled(empty($selectedWorkflowPos))
                    wire:click="forwardWorkflowPosSelected"
                    class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-[#1f477b] hover:bg-[#001e40] text-white text-xs font-bold rounded-lg shadow-sm transition-all disabled:opacity-40 disabled:pointer-events-none">
                <x-icon name="send" class="text-[18px]" />
                <span>Forward Selected PO/JO ({{ count($selectedWorkflowPos) }})</span>
            </button>
        </div>
    </div>
@endif

@if ($workflowForwardable->isNotEmpty())
    <div class="p-gutter border-t border-[#c3c6d1] bg-[#f9f9fe] flex flex-col gap-3">
        @error('selectedWorkflowFolders') <p class="text-xs font-bold text-[#ba1a1a]">{{ $message }}</p> @enderror
        <div class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-4">
            <input type="text" wire:model="forwardRemarks" placeholder="Optional forwarding remarks..."
                   class="flex-1 px-4 py-2.5 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none"/>

            <button type="button"
                    @disabled(empty($selectedWorkflowFolders))
                    @click="$dispatch('confirm', {
                        title: 'Create Transmittal & Forward?',
                        message: 'Generate an official Transmittal Slip for ' + {{ count($selectedWorkflowFolders) }} + ' selected Purchase Request(s)? Please print 2 copies of the transmittal so the receiving officer can sign both (1 copy for the receiving officer and 1 copy for the forwarding officer).',
                        type: 'info',
                        icon: 'send',
                        confirmLabel: 'Create & Forward',
                        onConfirm: () => $wire.forwardWorkflowSelected()
                    })"
                    class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-[#001e40] hover:bg-[#003366] text-white text-xs font-bold rounded-lg shadow-sm transition-all disabled:opacity-40 disabled:pointer-events-none">
                <x-icon name="send" class="text-[18px]" />
                <span>Create Transmittal &amp; Forward ({{ count($selectedWorkflowFolders) }})</span>
            </button>
        </div>
    </div>
@endif
