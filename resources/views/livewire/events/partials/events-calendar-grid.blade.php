<div class="bg-white border border-[#c3c6d1] rounded-xl shadow-sm overflow-hidden flex flex-col relative">
    {{-- Loading Overlay --}}
    <div wire:loading wire:target="previousMonth, nextMonth, goToToday, setStatusFilter, officeFilter, search"
         class="absolute inset-x-0 bottom-0 top-[68px] bg-white/60 backdrop-blur-[2px] z-30 flex items-center justify-center">
        <div class="flex flex-col items-center gap-2">
            <div class="w-9 h-9 border-4 border-[#eeedf2] border-t-[#001e40] rounded-full animate-spin"></div>
            <span class="text-[11px] font-bold text-[#001e40] uppercase tracking-widest">Loading Calendar...</span>
        </div>
    </div>

    {{-- Calendar Top Bar --}}
    <div class="px-6 py-4 border-b border-[#c3c6d1] bg-[#f9f9fe] flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="flex items-center gap-1">
                <x-icon-button wire:click="previousMonth" icon="chevron_left" variant="secondary" size="sm" tooltip="Previous Month" />
                <x-icon-button wire:click="nextMonth" icon="chevron_right" variant="secondary" size="sm" tooltip="Next Month" />
            </div>
            <h2 class="text-lg font-bold text-[#001e40] tracking-tight min-w-[155px]">{{ $monthLabel }}</h2>
            <button type="button"
                    wire:click="goToToday"
                    class="px-3 py-1.5 text-xs font-bold text-[#001e40] bg-white border border-[#c3c6d1] hover:border-[#001e40] hover:bg-[#f4f3f8] rounded-lg transition-all">
                Today
            </button>
        </div>

        {{-- Color Legend + Admin Holiday Button --}}
        <div class="flex flex-wrap items-center gap-4 text-[11px] font-bold text-[#43474f]">
            @foreach (['pending', 'processing', 'approved', 'cancelled'] as $key)
                <span class="inline-flex items-center gap-1.5">
                    <span class="w-2.5 h-2.5 rounded-full {{ $statusMeta[$key]['dot'] }}"></span>
                    {{ $statusMeta[$key]['label'] }}
                </span>
            @endforeach
            <span class="inline-flex items-center gap-1.5 text-rose-700">
                <x-icon name="flag" class="text-[14px]" />
                Holiday (Non-Working)
            </span>
            @if ($isSystemAdmin ?? false)
                <x-secondary-button type="button" size="sm" icon="flag" wire:click="openHolidayModal">
                    Manage Holidays
                </x-secondary-button>
            @endif
        </div>
    </div>

    {{-- Weekday Headers --}}
    <div class="grid grid-cols-7 bg-[#eeedf2] border-b border-[#c3c6d1]">
        @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dayName)
            <div class="px-3 py-2.5 text-center text-[11px] font-bold text-[#001e40] uppercase tracking-wider">
                {{ $dayName }}
            </div>
        @endforeach
    </div>

    {{-- Month Days Grid --}}
    <div class="grid grid-cols-7 divide-x divide-y divide-[#eeedf2] border-t border-[#eeedf2]">
        @foreach ($calendarDays as $cell)
            @php
                $isSelected = $selectedDate === $cell['date'];
                $dayEvents = $cell['events'];
                $dayHoliday = ($holidaysByDate ?? collect())->get($cell['date']);
                $visibleEvents = array_slice($dayEvents, 0, $dayHoliday ? 2 : 3);
                $overflowCount = max(0, count($dayEvents) - count($visibleEvents));
            @endphp
            <div wire:click="selectDate('{{ $cell['date'] }}')"
                 class="min-h-[124px] p-2 flex flex-col gap-1.5 cursor-pointer transition-colors relative
                        {{ $dayHoliday ? 'bg-rose-50/45' : (!$cell['in_month'] ? 'bg-[#f9f9fe]/80 text-[#43474f]/40' : 'bg-white hover:bg-[#f9f9fe]') }}
                        {{ $isSelected ? 'ring-2 ring-inset ring-[#001e40] bg-[#d5e3ff]/20' : '' }}">

                {{-- Date Header --}}
                <div class="flex items-center justify-between">
                    <span class="w-7 h-7 rounded-full inline-flex items-center justify-center text-xs font-bold
                                 {{ $cell['is_today'] ? 'bg-[#001e40] text-white shadow-sm' : ($dayHoliday ? 'text-rose-700' : ($cell['in_month'] ? 'text-[#001e40]' : 'text-[#43474f]/40')) }}">
                        {{ $cell['day'] }}
                    </span>
                    @if (count($dayEvents) > 0)
                        <span class="text-[10px] font-bold text-[#43474f]/60 px-1.5 py-0.5 rounded bg-[#f4f3f8]">
                            {{ count($dayEvents) }}
                        </span>
                    @endif
                </div>

                @if ($dayHoliday)
                    <div class="w-full px-2 py-1 rounded-md border border-rose-200 bg-rose-50 text-rose-800 text-[10px] font-bold leading-tight flex items-center gap-1 truncate"
                         title="{{ $dayHoliday->name }} ({{ $dayHoliday->type_label }} — Excluded from working-day aging)">
                        <x-icon name="flag" class="text-[12px] shrink-0 text-rose-600" />
                        <span class="truncate">{{ $dayHoliday->name }}</span>
                    </div>
                @endif

                {{-- Plotted PR Event Pills --}}
                <div class="flex flex-col gap-1">
                    @foreach ($visibleEvents as $ev)
                        @php $isUrgentPill = !empty($ev['needs_po_reservation']); @endphp
                        <button type="button"
                                wire:click.stop="openEventDetail('{{ $ev['id'] }}')"
                                class="w-full text-left px-2 py-1 rounded-md border text-[11px] leading-tight transition-all flex items-center gap-1.5 truncate {{ $isUrgentPill ? 'bg-red-100 border-[#ba1a1a] text-[#93000a] ring-1 ring-[#ba1a1a]/30 hover:bg-red-200/80' : $ev['pill_class'] }}"
                                title="{{ $ev['reference'] }} — {{ $ev['purpose'] }} ({{ $ev['status_group_label'] }}){{ $isUrgentPill ? ' · Needs PO/JO Reservation' : '' }}">
                            @if ($isUrgentPill)
                                <x-icon name="warning" class="text-[12px] flex-shrink-0 text-[#ba1a1a]" />
                            @else
                                <span class="w-1.5 h-1.5 rounded-full flex-shrink-0 {{ $ev['dot_class'] }}"></span>
                            @endif
                            <span class="font-bold truncate">{{ $ev['reference'] }}</span>
                            @if ($ev['is_multi_day'])
                                <x-icon name="date_range" class="text-[12px] ml-auto flex-shrink-0 opacity-70" />
                            @endif
                        </button>
                    @endforeach

                    @if ($overflowCount > 0)
                        <button type="button"
                                wire:click.stop="selectDate('{{ $cell['date'] }}')"
                                class="text-[10px] font-bold text-[#001e40] hover:underline text-left px-1.5 py-0.5">
                            +{{ $overflowCount }} more
                        </button>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
