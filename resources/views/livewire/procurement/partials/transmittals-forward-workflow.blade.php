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
                    <td class="p-table-cell-padding text-[#43474f] max-w-xs truncate">{{ $doc->overall_purpose ?: '—' }}</td>
                    <td class="p-table-cell-padding">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-teal-50 text-teal-800 border border-teal-200">
                            {{ $doc->status_label }}
                        </span>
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
                    <td colspan="6" class="px-6 py-16 text-center">
                        <div class="flex flex-col items-center gap-2 text-[#43474f]">
                            <span class="material-symbols-outlined text-[48px] text-[#c3c6d1]">outbox</span>
                            <p class="font-bold text-[#001e40]">No Signed PRs Waiting to Forward</p>
                            <p class="text-xs max-w-sm">Once you sign a Purchase Request on the Review page, it will appear here so you can create a Transmittal Slip and forward it to the next officer.</p>
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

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
                <span class="material-symbols-outlined text-[18px]">send</span>
                <span>Create Transmittal &amp; Forward ({{ count($selectedWorkflowFolders) }})</span>
            </button>
        </div>
    </div>
@endif
