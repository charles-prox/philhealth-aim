@props([
    'label' => 'Date of Event',
    'required' => false,
    'disabled' => false,
    'error' => null,
    'minDate' => null,
    'placeholder' => 'Select date, range, or multiple dates...',
])

@php
    $resolvedMinDate = $minDate ?: now()->addDay()->format('Y-m-d');
    $wireModel = $attributes->wire('model');
@endphp

<div
    data-disabled="{{ $disabled ? '1' : '0' }}"
    x-data="{
        open: false,
        mode: 'multiple',
        selected: @entangle($wireModel),
        minDate: '{{ $resolvedMinDate }}',
        popoverStyle: '',
        get disabled() {
            return this.$el.dataset.disabled === '1';
        },
        viewYear: Number('{{ substr($resolvedMinDate, 0, 4) }}'),
        viewMonth: Number('{{ substr($resolvedMinDate, 5, 2) }}') - 1,
        rangeStart: null,
        hoverDate: null,
        monthNames: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        shortMonths: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
        dayHeaders: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],

        updatePosition() {
            if (!this.$refs.trigger) return;
            const rect = this.$refs.trigger.getBoundingClientRect();
            const popWidth = window.innerWidth >= 640 ? 330 : Math.min(310, window.innerWidth - 24);
            const popHeight = 395;

            let left = rect.right - popWidth;
            if (left < 12) left = Math.max(12, rect.left);
            if (left + popWidth > window.innerWidth - 12) {
                left = Math.max(12, window.innerWidth - popWidth - 12);
            }

            let top = rect.bottom + 8;
            if (top + popHeight > window.innerHeight - 12 && rect.top - popHeight - 8 >= 12) {
                top = rect.top - popHeight - 8;
            }

            this.popoverStyle = `top: ${Math.round(top)}px; left: ${Math.round(left)}px; width: ${Math.round(popWidth)}px; z-index: 9999;`;
        },

        toggleOpen() {
            if (this.disabled) return;
            this.open = !this.open;
            if (this.open) {
                this.$nextTick(() => this.updatePosition());
            }
        },

        init() {
            if (!Array.isArray(this.selected)) {
                this.selected = [];
            }
            if (this.selected.length > 0) {
                const first = this.parseDate(this.selected[0]);
                if (first) {
                    this.viewYear = first.getFullYear();
                    this.viewMonth = first.getMonth();
                }
            }
            this.$watch('selected', (val) => {
                if (!Array.isArray(val)) {
                    this.selected = [];
                }
            });
        },

        pad(n) {
            return String(n).padStart(2, '0');
        },

        toYmd(year, monthIndex, day) {
            return `${year}-${this.pad(monthIndex + 1)}-${this.pad(day)}`;
        },

        parseDate(ymd) {
            if (!ymd || typeof ymd !== 'string') return null;
            const parts = ymd.split('-').map(Number);
            if (parts.length !== 3 || parts.some(isNaN)) return null;
            return new Date(parts[0], parts[1] - 1, parts[2]);
        },

        isDisabledDate(ymd) {
            return ymd < this.minDate;
        },

        isSelected(ymd) {
            return Array.isArray(this.selected) && this.selected.includes(ymd);
        },

        isInRangePreview(ymd) {
            if (this.mode !== 'range' || !this.rangeStart || !this.hoverDate) return false;
            if (this.isDisabledDate(ymd)) return false;
            const a = this.rangeStart <= this.hoverDate ? this.rangeStart : this.hoverDate;
            const b = this.rangeStart <= this.hoverDate ? this.hoverDate : this.rangeStart;
            return ymd >= a && ymd <= b;
        },

        get calendarCells() {
            const firstDayOfWeek = new Date(this.viewYear, this.viewMonth, 1).getDay();
            const daysInMonth = new Date(this.viewYear, this.viewMonth + 1, 0).getDate();
            const cells = [];

            for (let i = 0; i < firstDayOfWeek; i++) {
                cells.push({ empty: true, key: `empty-${i}` });
            }

            for (let d = 1; d <= daysInMonth; d++) {
                const ymd = this.toYmd(this.viewYear, this.viewMonth, d);
                cells.push({
                    empty: false,
                    key: ymd,
                    day: d,
                    ymd: ymd,
                    disabled: this.isDisabledDate(ymd),
                });
            }

            return cells;
        },

        prevMonth() {
            if (this.viewMonth === 0) {
                this.viewMonth = 11;
                this.viewYear--;
            } else {
                this.viewMonth--;
            }
        },

        nextMonth() {
            if (this.viewMonth === 11) {
                this.viewMonth = 0;
                this.viewYear++;
            } else {
                this.viewMonth++;
            }
        },

        setMode(newMode) {
            this.mode = newMode;
            this.rangeStart = null;
            this.hoverDate = null;
        },

        selectDate(ymd) {
            if (this.disabled || this.isDisabledDate(ymd)) return;

            const current = Array.isArray(this.selected) ? [...this.selected] : [];

            if (this.mode === 'multiple') {
                const idx = current.indexOf(ymd);
                if (idx >= 0) {
                    current.splice(idx, 1);
                } else {
                    current.push(ymd);
                }
                this.selected = [...new Set(current)].sort();
                return;
            }

            // Date Range mode
            if (!this.rangeStart) {
                this.rangeStart = ymd;
                this.hoverDate = ymd;
                this.selected = [ymd];
            } else {
                const startYmd = this.rangeStart <= ymd ? this.rangeStart : ymd;
                const endYmd = this.rangeStart <= ymd ? ymd : this.rangeStart;
                const dates = [];
                const cursor = this.parseDate(startYmd);
                const end = this.parseDate(endYmd);
                let guard = 0;

                while (cursor && end && cursor <= end && guard < 180) {
                    dates.push(this.toYmd(cursor.getFullYear(), cursor.getMonth(), cursor.getDate()));
                    cursor.setDate(cursor.getDate() + 1);
                    guard++;
                }

                this.selected = dates;
                this.rangeStart = null;
                this.hoverDate = null;
            }
        },

        removeDate(ymd) {
            if (this.disabled) return;
            this.selected = (this.selected || []).filter(d => d !== ymd);
            if (this.rangeStart === ymd) {
                this.rangeStart = null;
            }
        },

        clearAll() {
            if (this.disabled) return;
            this.selected = [];
            this.rangeStart = null;
            this.hoverDate = null;
        },

        formatChip(ymd) {
            const dt = this.parseDate(ymd);
            if (!dt) return ymd;
            return `${this.shortMonths[dt.getMonth()]} ${dt.getDate()}, ${dt.getFullYear()}`;
        },

        get summaryText() {
            const list = Array.isArray(this.selected) ? [...this.selected].sort() : [];
            if (list.length === 0) return '';
            if (list.length === 1) return this.formatChip(list[0]);

            // Group consecutive runs for readable summary
            const runs = [];
            let currentRun = [];
            for (const ymd of list) {
                const dt = this.parseDate(ymd);
                if (!dt) continue;
                if (currentRun.length === 0) {
                    currentRun = [dt];
                    continue;
                }
                const prev = currentRun[currentRun.length - 1];
                const nextDay = new Date(prev.getFullYear(), prev.getMonth(), prev.getDate() + 1);
                if (nextDay.getTime() === dt.getTime()) {
                    currentRun.push(dt);
                } else {
                    runs.push(currentRun);
                    currentRun = [dt];
                }
            }
            if (currentRun.length > 0) runs.push(currentRun);

            const years = [...new Set(list.map(d => d.slice(0, 4)))];
            const singleYear = years.length === 1;

            const parts = runs.map(run => {
                const first = run[0];
                const last = run[run.length - 1];
                if (first.getTime() === last.getTime()) {
                    return singleYear
                        ? `${this.shortMonths[first.getMonth()]} ${first.getDate()}`
                        : `${this.shortMonths[first.getMonth()]} ${first.getDate()}, ${first.getFullYear()}`;
                }
                if (first.getFullYear() === last.getFullYear() && first.getMonth() === last.getMonth()) {
                    const r = `${this.shortMonths[first.getMonth()]} ${first.getDate()}–${last.getDate()}`;
                    return singleYear ? r : `${r}, ${first.getFullYear()}`;
                }
                if (singleYear) {
                    return `${this.shortMonths[first.getMonth()]} ${first.getDate()} – ${this.shortMonths[last.getMonth()]} ${last.getDate()}`;
                }
                return `${this.shortMonths[first.getMonth()]} ${first.getDate()}, ${first.getFullYear()} – ${this.shortMonths[last.getMonth()]} ${last.getDate()}, ${last.getFullYear()}`;
            });

            const label = singleYear ? `${parts.join(', ')}, ${years[0]}` : parts.join(', ');
            return `${label} (${list.length} ${list.length === 1 ? 'day' : 'days'})`;
        }
    }"
    @click.window="if (open && !($refs.trigger && $refs.trigger.contains($event.target)) && !($refs.popover && $refs.popover.contains($event.target))) open = false"
    @scroll.window.passive="if (open) updatePosition()"
    @resize.window.passive="if (open) updatePosition()"
    @keydown.escape.window="open = false"
    class="relative w-full"
>
    @if($label)
        <div class="flex justify-between items-center mb-2">
            <label class="text-[12px] text-[#43474f] font-bold uppercase tracking-wide">
                {{ $label }}
                @if($required)
                    <span class="text-red-500 ml-0.5">*</span>
                @endif
            </label>
        </div>
    @endif

    {{-- Trigger Button (matches x-form-select styling and expand_more caret) --}}
    <div class="relative">
        <button
            x-ref="trigger"
            type="button"
            @click="toggleOpen()"
            :disabled="disabled"
            class="w-full py-2.5 pl-10 pr-4 bg-white border rounded-lg text-left text-sm transition-all flex items-center justify-between gap-2 focus:outline-none focus:ring-2 focus:ring-[#001e40] focus:border-[#001e40] group {{ $error ? 'border-red-500' : 'border-[#c3c6d1] hover:border-[#001e40]' }} disabled:bg-[#eeedf2]/60 disabled:cursor-not-allowed"
        >
            <div class="flex items-center min-w-0 flex-1">
                <x-icon name="calendar_month" class="absolute left-3 top-1/2 -translate-y-1/2 text-[20px] text-[#43474f] group-hover:text-[#001e40] transition-colors pointer-events-none" />
                <span class="truncate pr-7" :class="summaryText ? 'text-[#1a1c1f]' : 'text-[#1a1c1f]'" x-text="summaryText || '{{ $placeholder }}'"></span>
            </div>
            <x-icon name="expand_more" class="inline-block text-[#43474f] text-[20px] transition-transform duration-200 flex-shrink-0" x-bind:class="open ? 'rotate-180' : 'rotate-0'" />
        </button>

        <template x-if="!disabled && selected && selected.length > 0">
            <button
                type="button"
                @click.stop="clearAll()"
                title="Clear selected dates"
                class="absolute right-10 top-1/2 -translate-y-1/2 p-1 rounded-md text-[#43474f]/60 hover:text-[#ba1a1a] hover:bg-red-50 transition-colors"
            >
                <x-icon name="close" class="text-[15px]" />
            </button>
        </template>
    </div>

    {{-- Selected Date Chips (when 1–10 dates selected) --}}
    <template x-if="!disabled && selected && selected.length > 0">
        <div class="mt-2 flex flex-wrap items-center gap-1.5">
            <template x-for="ymd in selected.slice(0, 10)" :key="ymd">
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-[#001e40]/10 text-[#001e40] border border-[#001e40]/15 text-[10px] font-bold">
                    <span x-text="formatChip(ymd)"></span>
                    <button type="button" @click="removeDate(ymd)" class="hover:text-[#ba1a1a] transition-colors leading-none" title="Remove date">
                        <x-icon name="close" class="text-[12px]" />
                    </button>
                </span>
            </template>
            <template x-if="selected.length > 10">
                <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-[#eeedf2] text-[#43474f] text-[10px] font-bold" x-text="`+${selected.length - 10} more`"></span>
            </template>
        </div>
    </template>

    {{-- Popover Calendar (teleported to body so it is always on top of all cards and sticky headers) --}}
    <template x-teleport="body">
        <div
            x-ref="popover"
            x-show="open && !disabled"
            x-transition:enter="transition ease-out duration-150"
            x-transition:enter-start="opacity-0 translate-y-1"
            x-transition:enter-end="opacity-100 translate-y-0"
            x-transition:leave="transition ease-in duration-100"
            x-transition:leave-start="opacity-100 translate-y-0"
            x-transition:leave-end="opacity-0 translate-y-1"
            :style="popoverStyle"
            style="display: none;"
            class="fixed z-[9999] bg-white border border-[#c3c6d1] rounded-2xl shadow-2xl p-4 space-y-3"
        >
        {{-- Selection Mode Switcher --}}
        <div class="grid grid-cols-2 gap-1 p-1 bg-[#f1f3f6] rounded-xl border border-[#eeedf2]">
            <button
                type="button"
                @click="setMode('multiple')"
                class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition-all flex items-center justify-center gap-1.5"
                :class="mode === 'multiple' ? 'bg-[#001e40] text-white shadow-xs' : 'text-[#43474f] hover:text-[#001e40]'"
            >
                <x-icon name="event_note" class="text-[15px]" />
                <span>Multiple Dates</span>
            </button>
            <button
                type="button"
                @click="setMode('range')"
                class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold transition-all flex items-center justify-center gap-1.5"
                :class="mode === 'range' ? 'bg-[#001e40] text-white shadow-xs' : 'text-[#43474f] hover:text-[#001e40]'"
            >
                <x-icon name="date_range" class="text-[15px]" />
                <span>Date Range</span>
            </button>
        </div>

        <p class="text-[10px] text-[#43474f] leading-snug"
           x-text="mode === 'multiple'
                ? 'Click any dates (consecutive or non-consecutive) to add or remove them.'
                : (rangeStart ? 'Now click the end date of your event range.' : 'Click the start date, then click the end date for a consecutive range.')">
        </p>

        {{-- Month Header --}}
        <div class="flex items-center justify-between pt-1">
            <button type="button" @click="prevMonth()" class="p-1.5 rounded-lg hover:bg-[#eeedf2] text-[#001e40] transition-colors" title="Previous month">
                <x-icon name="chevron_left" class="text-[18px]" />
            </button>
            <span class="text-xs font-extrabold text-[#001e40] tracking-wide" x-text="`${monthNames[viewMonth]} ${viewYear}`"></span>
            <button type="button" @click="nextMonth()" class="p-1.5 rounded-lg hover:bg-[#eeedf2] text-[#001e40] transition-colors" title="Next month">
                <x-icon name="chevron_right" class="text-[18px]" />
            </button>
        </div>

        {{-- Weekday Labels --}}
        <div class="grid grid-cols-7 gap-1 text-center">
            <template x-for="dh in dayHeaders" :key="dh">
                <div class="text-[10px] font-bold uppercase text-[#43474f]/60 py-1" x-text="dh"></div>
            </template>
        </div>

        {{-- Day Grid --}}
        <div class="grid grid-cols-7 gap-1">
            <template x-for="cell in calendarCells" :key="cell.key">
                <div>
                    <template x-if="!cell.empty">
                        <button
                            type="button"
                            @click="selectDate(cell.ymd)"
                            @mouseenter="if (mode === 'range' && rangeStart && !cell.disabled) hoverDate = cell.ymd"
                            :disabled="cell.disabled"
                            class="w-full h-8 rounded-lg text-[11px] font-bold transition-all flex items-center justify-center"
                            :class="{
                                'bg-[#001e40] text-white shadow-xs': !cell.disabled && isSelected(cell.ymd),
                                'bg-[#d5e3ff] text-[#001e40]': !cell.disabled && !isSelected(cell.ymd) && isInRangePreview(cell.ymd),
                                'text-[#001e40] hover:bg-[#eeedf2]': !cell.disabled && !isSelected(cell.ymd) && !isInRangePreview(cell.ymd),
                                'text-[#c3c6d1] cursor-not-allowed line-through': cell.disabled,
                            }"
                            x-text="cell.day"
                        ></button>
                    </template>
                </div>
            </template>
        </div>

        {{-- Footer Actions --}}
        <div class="pt-2 border-t border-[#eeedf2] flex items-center justify-between gap-2">
            <button
                type="button"
                @click="clearAll()"
                :disabled="!selected || selected.length === 0"
                class="text-[11px] font-bold text-[#ba1a1a] hover:underline disabled:opacity-40 disabled:no-underline"
            >
                Clear All
            </button>
            <div class="flex items-center gap-2">
                <span class="text-[10px] font-semibold text-[#43474f]" x-text="selected && selected.length ? `${selected.length} selected` : 'None selected'"></span>
                <button
                    type="button"
                    @click="open = false"
                    class="px-3 py-1.5 bg-[#001e40] hover:bg-[#1f3f66] text-white text-[11px] font-bold rounded-lg transition-colors"
                >
                    Done
                </button>
            </div>
        </div>
        </div>
    </template>

    @if($error)
        <p class="text-[11px] text-[#ba1a1a] mt-1 font-medium">{{ $error }}</p>
    @endif
</div>
