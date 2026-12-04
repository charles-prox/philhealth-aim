@props([
    'type' => 'info',
    'title' => null,
    'dismissible' => true,
])

@php
    $styles = match ($type) {
        'success' => [
            'wrapper' => 'bg-green-50 border-green-200 text-green-900',
            'iconColor' => 'text-green-600',
            'icon' => 'check_circle',
            'closeHover' => 'hover:bg-green-100 text-green-700',
        ],
        'error', 'danger' => [
            'wrapper' => 'bg-[#ffdad6]/70 border-[#ba1a1a]/25 text-[#93000a]',
            'iconColor' => 'text-[#ba1a1a]',
            'icon' => 'error',
            'closeHover' => 'hover:bg-[#ffdad6] text-[#ba1a1a]',
        ],
        'warning' => [
            'wrapper' => 'bg-amber-50 border-amber-200 text-amber-900',
            'iconColor' => 'text-amber-600',
            'icon' => 'warning',
            'closeHover' => 'hover:bg-amber-100 text-amber-800',
        ],
        default => [
            'wrapper' => 'bg-[#d5e3ff]/70 border-[#001e40]/20 text-[#001e40]',
            'iconColor' => 'text-[#001e40]',
            'icon' => 'info',
            'closeHover' => 'hover:bg-[#d5e3ff] text-[#001e40]',
        ],
    };
@endphp

<div x-data="{ visible: true }"
     x-show="visible"
     x-transition:leave="transition ease-in duration-150"
     x-transition:leave-start="opacity-100"
     x-transition:leave-end="opacity-0"
     role="alert"
     {{ $attributes->merge(['class' => "flex items-start gap-3 px-5 py-4 border rounded-xl text-sm font-semibold shadow-sm {$styles['wrapper']}"]) }}>
    <span class="material-symbols-outlined text-[20px] flex-shrink-0 mt-0.5 {{ $styles['iconColor'] }}"
          style="font-variation-settings: 'FILL' 1;">{{ $styles['icon'] }}</span>

    <div class="flex-1 min-w-0">
        @if ($title)
            <p class="font-bold text-sm leading-snug">{{ $title }}</p>
            <div class="text-xs font-medium mt-0.5 leading-relaxed opacity-90">{{ $slot }}</div>
        @else
            <div class="leading-relaxed">{{ $slot }}</div>
        @endif
    </div>

    @if ($dismissible)
        <button type="button"
                @click="visible = false"
                aria-label="Dismiss alert"
                class="p-1 rounded-lg transition-colors flex-shrink-0 {{ $styles['closeHover'] }}">
            <span class="material-symbols-outlined text-[18px]">close</span>
        </button>
    @endif
</div>
