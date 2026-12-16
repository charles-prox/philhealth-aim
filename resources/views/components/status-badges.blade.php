@props([
    'folder' => null,
    'badges' => null,
    'size' => 'sm',
    'showAging' => true,
])

@php
    $resolvedBadges = is_array($badges)
        ? $badges
        : ($folder instanceof \App\Models\ProcurementFolder ? $folder->status_badges : []);

    if ($showAging && !is_array($badges) && $folder instanceof \App\Models\ProcurementFolder) {
        $agingBadge = $folder->desk_aging;
        if ($agingBadge) {
            $firstNewlineIdx = null;
            foreach ($resolvedBadges as $idx => $b) {
                if (!empty($b['newline'])) {
                    $firstNewlineIdx = $idx;
                    break;
                }
            }
            if ($firstNewlineIdx !== null) {
                array_splice($resolvedBadges, $firstNewlineIdx, 0, [$agingBadge]);
            } else {
                $resolvedBadges[] = $agingBadge;
            }
        }
    }

    $pillSize = match ($size) {
        'xs' => 'px-2 py-0.5 text-[9px] gap-1',
        'md' => 'px-2.5 py-1 text-[11px] gap-1.5',
        default => 'px-2 py-0.5 text-[10px] gap-1',
    };

    $iconSize = match ($size) {
        'xs' => 'text-[12px]',
        'md' => 'text-[15px]',
        default => 'text-[13px]',
    };

    $toneClasses = [
        'blue' => 'bg-blue-50 text-[#001e40] border-blue-200 hover:bg-blue-100/80',
        'sky' => 'bg-sky-50 text-sky-900 border-sky-200 hover:bg-sky-100/80',
        'indigo' => 'bg-indigo-50 text-indigo-900 border-indigo-200 hover:bg-indigo-100/80',
        'cyan' => 'bg-cyan-50 text-cyan-900 border-cyan-200 hover:bg-cyan-100/80',
        'teal' => 'bg-teal-50 text-teal-900 border-teal-200 hover:bg-teal-100/80',
        'amber' => 'bg-amber-50 text-amber-900 border-amber-200 hover:bg-amber-100/80',
        'purple' => 'bg-purple-50 text-purple-900 border-purple-200 hover:bg-purple-100/80',
        'violet' => 'bg-violet-50 text-violet-900 border-violet-200 hover:bg-violet-100/80',
        'rose' => 'bg-rose-50 text-rose-900 border-rose-200 hover:bg-rose-100/80',
        'emerald' => 'bg-emerald-50 text-emerald-900 border-emerald-200 hover:bg-emerald-100/80',
        'red' => 'bg-red-50 text-red-800 border-red-200 hover:bg-red-100/80',
        'slate' => 'bg-[#eeedf2] text-[#43474f] border-[#c3c6d1] hover:bg-[#e3e2e9]',
    ];

    $dotClasses = [
        'blue' => 'bg-[#001e40]',
        'sky' => 'bg-sky-600',
        'indigo' => 'bg-indigo-600',
        'cyan' => 'bg-cyan-600',
        'teal' => 'bg-teal-600',
        'amber' => 'bg-amber-500',
        'purple' => 'bg-purple-600',
        'violet' => 'bg-violet-600',
        'rose' => 'bg-rose-600',
        'emerald' => 'bg-emerald-600',
        'red' => 'bg-red-600',
        'slate' => 'bg-[#6b7280]',
    ];
@endphp

@if(!empty($resolvedBadges))
    <div {{ $attributes->merge(['class' => 'inline-flex flex-wrap items-center gap-1']) }}>
        @foreach($resolvedBadges as $badge)
            @if(!empty($badge['newline']) && !$loop->first)
                <span class="basis-full h-0" aria-hidden="true"></span>
            @endif
            @php
                $tone = $badge['tone'] ?? 'blue';
                $pillClass = $toneClasses[$tone] ?? $toneClasses['blue'];
                $dotClass = $dotClasses[$tone] ?? $dotClasses['blue'];
                $docCode = $badge['doc'] ?? null;
                $label = $badge['label'] ?? 'Status';
                $icon = $badge['icon'] ?? 'description';
                $tooltipTitle = $badge['tooltip_title'] ?? $label;
                $tooltipDetail = $badge['tooltip_detail'] ?? null;
                $tooltipMeta = $badge['tooltip_meta'] ?? null;
            @endphp
            <span
                x-data="{
                    open: false,
                    top: 0,
                    left: 0,
                    place() {
                        const rect = this.$refs.trigger.getBoundingClientRect();
                        const tipWidth = 264;
                        let left = rect.left + (rect.width / 2) - (tipWidth / 2);
                        left = Math.max(12, Math.min(left, window.innerWidth - tipWidth - 12));
                        const showAbove = rect.bottom + 96 > window.innerHeight && rect.top > 110;
                        this.left = left;
                        this.top = showAbove ? Math.max(12, rect.top - 8) : rect.bottom + 8;
                        this.above = showAbove;
                    },
                    above: false,
                }"
                x-ref="trigger"
                @mouseenter="place(); open = true"
                @mouseleave="open = false"
                @focus="place(); open = true"
                @blur="open = false"
                tabindex="0"
                class="inline-flex items-center rounded-full border font-bold tracking-tight whitespace-nowrap cursor-help transition-colors select-none focus:outline-none focus:ring-2 focus:ring-[#001e40]/30 {{ $pillSize }} {{ $pillClass }}"
            >
                <x-icon :name="$icon" class="{{ $iconSize }} shrink-0 opacity-85" />
                @if($docCode)
                    <span class="uppercase tracking-wider">{{ $docCode }}</span>
                    <span class="opacity-45 font-normal">·</span>
                @endif
                <span>{{ $label }}</span>

                <template x-teleport="body">
                    <div
                        x-show="open"
                        x-transition:enter="transition ease-out duration-120"
                        x-transition:enter-start="opacity-0 scale-95"
                        x-transition:enter-end="opacity-100 scale-100"
                        x-transition:leave="transition ease-in duration-75"
                        x-transition:leave-start="opacity-100 scale-100"
                        x-transition:leave-end="opacity-0 scale-95"
                        class="fixed z-[99999] w-[264px] pointer-events-none rounded-xl bg-[#001e40] text-white shadow-xl border border-white/10 p-3 text-left"
                        style="display: none;"
                        :style="`top: ${top}px; left: ${left}px; ${above ? 'transform: translateY(-100%);' : ''}`"
                    >
                        <div class="flex items-start gap-2">
                            <span class="mt-1 w-2 h-2 rounded-full shrink-0 {{ $dotClass }} ring-2 ring-white/25"></span>
                            <div class="min-w-0 flex-1">
                                <div class="text-[11px] font-bold leading-snug text-white">
                                    {{ $tooltipTitle }}
                                </div>
                                @if($tooltipDetail)
                                    <div class="text-[11px] text-white/80 mt-1 leading-snug">
                                        {{ $tooltipDetail }}
                                    </div>
                                @endif
                                @if($tooltipMeta)
                                    <div class="text-[10px] text-white/60 mt-1 pt-1 border-t border-white/10 leading-snug font-mono">
                                        {{ $tooltipMeta }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </template>
            </span>
        @endforeach
    </div>
@endif
