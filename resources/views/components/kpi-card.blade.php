@props([
    'label',
    'value' => '0',
    'icon' => 'analytics',
    'sub' => null,
    'color' => 'navy',
])

@php
    $palette = match ($color) {
        'amber' => ['bg' => 'bg-amber-50', 'icon' => 'text-amber-700', 'val' => 'text-[#001e40]'],
        'emerald', 'green' => ['bg' => 'bg-emerald-50', 'icon' => 'text-emerald-700', 'val' => 'text-emerald-700'],
        'teal' => ['bg' => 'bg-teal-50', 'icon' => 'text-teal-700', 'val' => 'text-teal-700'],
        'blue' => ['bg' => 'bg-[#d5e3ff]/60', 'icon' => 'text-[#1f477b]', 'val' => 'text-[#001e40]'],
        'red' => ['bg' => 'bg-red-50', 'icon' => 'text-[#ba1a1a]', 'val' => 'text-[#ba1a1a]'],
        'gray' => ['bg' => 'bg-[#eeedf2]', 'icon' => 'text-[#43474f]', 'val' => 'text-[#43474f]'],
        default => ['bg' => 'bg-[#001e40]/8', 'icon' => 'text-[#001e40]', 'val' => 'text-[#001e40]'],
    };
@endphp

<div {{ $attributes->merge(['class' => 'bg-white border border-[#c3c6d1] rounded-xl px-4 py-3 shadow-xs flex items-center gap-3 min-w-0 aim-spring-card aim-fade-up']) }}>
    <div class="w-9 h-9 rounded-lg {{ $palette['bg'] }} {{ $palette['icon'] }} flex items-center justify-center shrink-0">
        <x-icon :name="$icon" class="text-[20px]" />
    </div>
    <div class="min-w-0 flex-1">
        <p class="text-[10px] font-bold text-[#43474f] uppercase tracking-wider leading-tight truncate">{{ $label }}</p>
        <p class="text-xl font-bold {{ $palette['val'] }} leading-tight mt-0.5 truncate">{{ $value }}</p>
        @if ($sub)
            <p class="text-[10px] text-[#43474f]/75 font-medium truncate mt-0.5">{{ $sub }}</p>
        @endif
    </div>
</div>
