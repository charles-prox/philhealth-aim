@props(['active', 'icon'])

@php
$classes = ($active ?? false)
            ? 'px-4 py-2.5 flex items-center gap-3 bg-[#001e40]/10 text-[#001e40] border-l-4 border-[#001e40] font-bold transition-all duration-200'
            : 'px-4 py-2.5 flex items-center gap-3 text-[#43474f] hover:bg-[#eeedf2] border-l-4 border-transparent transition-all duration-200';
@endphp

<a {{ $attributes->merge(['class' => $classes]) }}
   data-sidebar-link
   :class="sidebarCollapsed ? 'justify-center px-0' : 'gap-3'"
   wire:navigate>
    @if($icon)
        <x-icon :name="$icon"
                class="text-[22px] shrink-0"
                x-bind:class="sidebarCollapsed ? 'mx-auto' : ''" />
    @endif
    <span class="font-body-md transition-opacity duration-200 flex-1" x-show="!sidebarCollapsed" x-transition>{{ $slot }}</span>
</a>
