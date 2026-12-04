{{-- Chronological Forwarding & Receiving Movement Log --}}
<div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
    <div class="p-gutter border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
        <div>
            <h3 class="font-bold text-[#001e40] text-lg">Forwarding &amp; Receiving Movement Log</h3>
            <p class="text-xs text-[#43474f] mt-0.5">Immutable chronological audit trail of every document forwarding and receiving action.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <div class="inline-flex items-center p-1 bg-[#eeedf2] border border-[#c3c6d1] rounded-lg gap-1">
                <button type="button" wire:click="$set('logActionFilter', 'all')"
                        class="px-3 py-1.5 rounded-md text-xs font-bold transition-all {{ $logActionFilter === 'all' ? 'bg-[#001e40] text-white' : 'text-[#43474f]' }}">
                    All
                </button>
                <button type="button" wire:click="$set('logActionFilter', 'FORWARDED')"
                        class="px-3 py-1.5 rounded-md text-xs font-bold transition-all {{ $logActionFilter === 'FORWARDED' ? 'bg-blue-700 text-white' : 'text-[#43474f]' }}">
                    Forwarded
                </button>
                <button type="button" wire:click="$set('logActionFilter', 'RECEIVED')"
                        class="px-3 py-1.5 rounded-md text-xs font-bold transition-all {{ $logActionFilter === 'RECEIVED' ? 'bg-emerald-700 text-white' : 'text-[#43474f]' }}">
                    Received
                </button>
            </div>
            <div class="relative">
                <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-[#43474f] text-[18px]">search</span>
                <input type="text" wire:model.live.debounce.300ms="logSearch" placeholder="Search transmittal, PR, officer..."
                       class="pl-9 pr-4 py-2 bg-white border border-[#c3c6d1] rounded-lg text-xs focus:ring-2 focus:ring-[#001e40] outline-none w-60"/>
            </div>
        </div>
    </div>

    <div class="overflow-x-auto custom-scrollbar">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-[#eeedf2] border-b border-[#c3c6d1]">
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Date &amp; Time</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Action</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Transmittal / Document</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Officer</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Route (From → To)</th>
                    <th class="p-table-cell-padding text-[11px] font-bold text-[#001e40] uppercase tracking-wider">Remarks</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                @forelse ($movementLogs as $entry)
                    <tr class="hover:bg-[#f4f3f8] transition-colors">
                        <td class="p-table-cell-padding text-xs font-mono text-[#43474f] whitespace-nowrap">
                            {{ $entry->logged_at?->format('M d, Y h:i A') }}
                        </td>
                        <td class="p-table-cell-padding">
                            @if ($entry->action === 'FORWARDED')
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-blue-50 text-blue-800 border border-blue-200">
                                    <span class="material-symbols-outlined text-[13px]">send</span>
                                    Forwarded
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    <span class="material-symbols-outlined text-[13px]">mark_email_read</span>
                                    Received
                                </span>
                            @endif
                        </td>
                        <td class="p-table-cell-padding">
                            <div class="font-mono font-bold text-[#001e40]">{{ $entry->transmittal?->transmittal_number ?? '—' }}</div>
                            @if ($entry->folder)
                                <div class="font-mono text-[11px] text-[#43474f]">{{ $entry->folder->pr_number ?: $entry->folder->tracking_number }}</div>
                            @endif
                        </td>
                        <td class="p-table-cell-padding font-semibold text-[#1a1c1f]">
                            {{ $entry->actorEmployee?->fullname ?? 'System' }}
                        </td>
                        <td class="p-table-cell-padding text-xs">
                            <div class="text-[#43474f]">{{ $entry->from_office ?? '—' }}</div>
                            <div class="font-bold text-[#001e40]">→ {{ $entry->to_office ?? '—' }}</div>
                        </td>
                        <td class="p-table-cell-padding text-xs text-[#43474f] max-w-xs">
                            {{ $entry->remarks ?: '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-16 text-center">
                            <div class="flex flex-col items-center gap-2 text-[#43474f]">
                                <span class="material-symbols-outlined text-[48px] text-[#c3c6d1]">history</span>
                                <p class="font-bold text-[#001e40]">No Movement Log Entries Yet</p>
                                <p class="text-xs max-w-sm">Every document forwarding and receiving event will be permanently recorded here.</p>
                            </div>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <x-pagination :paginator="$movementLogs" label="log entries" />
</div>
