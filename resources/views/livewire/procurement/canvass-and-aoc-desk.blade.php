<div class="p-container-padding bg-background flex flex-col gap-6">
    @section('header_title', 'Canvassing & Abstract of Canvass Desk')

    {{-- Metric Cards (aligned with Approval Desk) --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-gutter">
        <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-amber-50 flex items-center justify-center text-amber-700">
                <x-icon name="pending_actions" class="text-[28px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">For Regional Canvass</p>
                <h3 class="text-2xl font-bold text-[#001e40] mt-0.5">{{ $stats['for_canvassing'] }}</h3>
            </div>
        </div>
        <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-blue-50 flex items-center justify-center text-[#001e40]">
                <x-icon name="gavel" class="text-[28px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">For AOC Creation</p>
                <h3 class="text-2xl font-bold text-[#001e40] mt-0.5">{{ $stats['for_aoc'] }}</h3>
            </div>
        </div>
        <div class="bg-white p-6 border border-[#c3c6d1] rounded-2xl shadow-sm flex items-center gap-4">
            <div class="w-12 h-12 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-700">
                <x-icon name="verified_user" class="text-[28px]" />
            </div>
            <div>
                <p class="text-[11px] font-bold text-[#43474f] uppercase tracking-wider">Signed AOCs</p>
                <h3 class="text-2xl font-bold text-emerald-700 mt-0.5">{{ $stats['awarded'] }}</h3>
            </div>
        </div>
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

        <x-skeleton variant="table" :rows="5" :cols="6" :showHeader="false" class="!border-0 !rounded-none !shadow-none" wire:loading wire:target="activeTab, officeFilter" />
        <div wire:loading.remove wire:target="activeTab, officeFilter" class="overflow-x-auto custom-scrollbar">
            <table class="w-full border-collapse text-left bg-white">
                <thead>
                    <tr class="bg-[#eeedf2] border-b border-[#c3c6d1] text-xs font-bold text-[#001e40] uppercase tracking-wider">
                        <th class="p-table-cell-padding">PR / AOC No.</th>
                        <th class="p-table-cell-padding">End-User / Origin</th>
                        <th class="p-table-cell-padding">Purpose</th>
                        <th class="p-table-cell-padding text-center">RFQs</th>
                        <th class="p-table-cell-padding">Status</th>
                        <th class="p-table-cell-padding text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#c3c6d1] text-[13px]">
                    @forelse ($folders as $folder)
                        <tr class="hover:bg-[#f4f3f8] transition-colors">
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
                            <td class="p-table-cell-padding text-[#43474f] max-w-xs truncate">{{ $folder->overall_purpose ?: '—' }}</td>
                            <td class="p-table-cell-padding text-center">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $folder->quotations->count() >= 3 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-800 border border-amber-200' }}">
                                    {{ $folder->quotations->count() }} RFQ(s)
                                </span>
                            </td>
                            <td class="p-table-cell-padding">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase bg-[#eeedf2] text-[#001e40]">
                                    {{ $folder->status_label }}
                                </span>
                                @if ($folder->aoc_signed_at)
                                    <div class="text-[10px] text-[#43474f] mt-0.5">Signed {{ $folder->aoc_signed_at->format('M d, Y h:i A') }}</div>
                                @endif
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
                                    <x-icon-button href="{{ route('procurement.canvass', $folder->id) }}"
                                                   wire:navigate
                                                   :icon="$folder->aoc_signed_at ? 'visibility' : 'gavel'"
                                                   variant="primary"
                                                   size="sm"
                                                   :tooltip="$folder->aoc_signed_at ? 'View Canvass & AOC' : 'Open Canvass & AOC Workspace'" />
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-16 text-center text-[#43474f]/60 italic">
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
</div>
