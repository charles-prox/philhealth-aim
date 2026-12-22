<div class="flex flex-col gap-6">
    {{-- Selected Day Panel --}}
    <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <x-icon name="event_note" class="text-[#001e40] text-[20px]" />
                <h3 class="text-sm font-bold text-[#001e40] truncate">
                    {{ $selectedDate ? \Carbon\Carbon::parse($selectedDate)->format('M d, Y') : 'Select a Day' }}
                </h3>
            </div>
            <span class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider bg-[#eeedf2] px-2 py-0.5 rounded-full">
                {{ $selectedDayEvents->count() }} {{ Str::plural('PR', $selectedDayEvents->count()) }}
            </span>
        </div>

        <div class="p-4 space-y-3 max-h-[320px] overflow-y-auto custom-scrollbar">
            @forelse ($selectedDayEvents as $ev)
                <div wire:click="openEventDetail('{{ $ev['id'] }}')"
                     class="w-full text-left p-3 rounded-xl border transition-all space-y-2 cursor-pointer {{ !empty($ev['needs_po_reservation']) ? 'border-red-300 bg-red-50/70 hover:border-[#ba1a1a] hover:bg-red-100/60' : 'border-[#c3c6d1] hover:border-[#001e40] hover:bg-[#f9f9fe]' }}">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-mono text-xs font-bold text-[#001e40]">{{ $ev['reference'] }}</span>
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $ev['badge_class'] }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ $ev['dot_class'] }}"></span>
                            {{ $ev['status_group_label'] }}
                        </span>
                    </div>
                    <p class="text-xs font-semibold text-[#1a1c1f] line-clamp-2">{{ $ev['purpose'] }}</p>
                    <div class="flex items-center justify-between text-[11px] text-[#43474f]">
                        <span class="font-bold">{{ $ev['office'] }}</span>
                        <span>{{ $ev['date_range_label'] }}</span>
                    </div>
                    @if (!empty($ev['needs_po_reservation']) || !empty($ev['reserved_po_number']))
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1.5 border-t border-red-200/70">
                            @if (!empty($ev['reserved_po_number']))
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-indigo-50 text-indigo-800 border border-indigo-200">
                                    <x-icon name="lock_clock" class="text-[12px]" />
                                    Reserved ({{ $ev['reserved_po_number'] }})
                                </span>
                            @elseif (!empty($ev['imminent_warning_label']))
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-[#ffdad6] text-[#ba1a1a] border border-red-300">
                                    <x-icon name="warning" class="text-[12px]" />
                                    {{ $ev['imminent_warning_label'] }}
                                </span>
                            @endif

                            @if (($canReservePo ?? false) && !empty($ev['needs_po_reservation']))
                                <button type="button"
                                        wire:click.stop="openReserveOrderModal('{{ $ev['id'] }}')"
                                        class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-[#ba1a1a] text-white hover:bg-red-800 text-[10px] font-bold transition-colors">
                                    <x-icon name="lock_clock" class="text-[12px]" />
                                    <span>Reserve {{ $ev['order_document_type'] }}</span>
                                </button>
                            @endif
                        </div>
                    @endif
                </div>
            @empty
                <div class="py-8 text-center text-[#43474f]/60 space-y-1.5">
                    <x-icon name="event_available" class="text-[32px] text-[#c3c6d1]" />
                    <p class="text-xs font-semibold">No event-linked PRs on this date.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- Month Summary List --}}
    <div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-[#c3c6d1] bg-[#f9f9fe] flex items-center justify-between">
            <div class="flex items-center gap-2">
                <x-icon name="calendar_month" class="text-[#001e40] text-[20px]" />
                <h3 class="text-sm font-bold text-[#001e40]">{{ $monthLabel }} Schedule</h3>
            </div>
            <span class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider">{{ $monthEvents->count() }}</span>
        </div>

        <div class="divide-y divide-[#eeedf2] max-h-[340px] overflow-y-auto custom-scrollbar">
            @forelse ($monthEvents as $ev)
                <button type="button"
                        wire:click="openEventDetail('{{ $ev['id'] }}')"
                        class="w-full text-left px-4 py-3 hover:bg-[#f4f3f8] transition-colors flex items-start gap-3">
                    <span class="w-2.5 h-2.5 rounded-full mt-1.5 flex-shrink-0 {{ $ev['dot_class'] }}"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-[#001e40] truncate">{{ $ev['reference'] }}</span>
                            <span class="text-[10px] font-bold text-[#43474f]/70 whitespace-nowrap">{{ $ev['date_range_label'] }}</span>
                        </div>
                        <p class="text-xs text-[#43474f] truncate mt-0.5">{{ $ev['purpose'] }}</p>
                    </div>
                </button>
            @empty
                <div class="py-10 px-4 text-center text-[#43474f]/60 space-y-1.5">
                    <x-icon name="calendar_today" class="text-[32px] text-[#c3c6d1]" />
                    <p class="text-xs font-semibold">No scheduled PR events in {{ $monthLabel }}.</p>
                </div>
            @endforelse
        </div>
    </div>
</div>
