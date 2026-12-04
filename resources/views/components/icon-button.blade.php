@props([
    'variant' => 'secondary',
    'size' => 'md',
    'icon' => null,
    'tooltip' => null,
])

@php
    $tooltipText = $tooltip ?? $attributes->get('title');

    $sizes = [
        'sm' => 'w-9 h-9',
        'md' => 'w-10 h-10',
    ];
    $iconSizes = [
        'sm' => 'text-[18px]',
        'md' => 'text-[20px]',
    ];

    $baseClasses = 'inline-flex items-center justify-center rounded-lg transition-all active:scale-95 disabled:opacity-40 disabled:pointer-events-none flex-shrink-0 ' . ($sizes[$size] ?? $sizes['md']);

    $variants = [
        'primary' => 'bg-[#001e40] text-white hover:bg-[#003366] shadow-sm',
        'secondary' => 'bg-white text-[#43474f] border border-[#c3c6d1] hover:border-[#001e40] hover:text-[#001e40] hover:bg-[#f4f3f8] shadow-sm',
        'tertiary' => 'bg-transparent text-[#43474f] hover:bg-[#eeedf2] hover:text-[#001e40]',
        'error' => 'bg-[#ba1a1a] text-white hover:bg-[#93000a] shadow-sm',
        'danger-ghost' => 'bg-transparent text-[#ba1a1a] hover:bg-[#ffdad6]/80',
        'success' => 'bg-green-700 text-white hover:bg-green-800 shadow-sm',
        'success-ghost' => 'bg-transparent text-green-700 hover:bg-green-100',
        'warning-ghost' => 'bg-transparent text-amber-700 hover:bg-amber-100',
    ];

    $classes = $baseClasses . ' ' . ($variants[$variant] ?? $variants['secondary']);
    $iconClass = $iconSizes[$size] ?? $iconSizes['md'];
    $cleanAttributes = $tooltipText ? $attributes->except('title') : $attributes;
@endphp

<span class="inline-flex"
      @if($tooltipText)
      x-data="{
          tipOpen: false,
          tipStyle: '',
          showTip(el) {
              const r = el.getBoundingClientRect();
              const top = Math.max(8, r.top - 8);
              const left = Math.min(window.innerWidth - 12, Math.max(12, r.left + r.width / 2));
              this.tipStyle = `top: ${top}px; left: ${left}px; transform: translate(-50%, -100%);`;
              this.tipOpen = true;
          }
      }"
      @mouseenter="showTip($el)"
      @mouseleave="tipOpen = false"
      @focusin="showTip($el)"
      @focusout="tipOpen = false"
      @click="tipOpen = false"
      @endif>
    @if($attributes->has('href'))
        <a {{ $cleanAttributes->merge(['class' => $classes, 'aria-label' => $tooltipText]) }}>
            <span class="material-symbols-outlined {{ $iconClass }} leading-none">{{ $icon ?? $slot }}</span>
        </a>
    @else
        <button {{ $cleanAttributes->merge(['class' => $classes, 'type' => 'button', 'aria-label' => $tooltipText]) }}>
            <span class="material-symbols-outlined {{ $iconClass }} leading-none">{{ $icon ?? $slot }}</span>
        </button>
    @endif

    @if($tooltipText)
        <template x-teleport="body">
            <div x-show="tipOpen"
                 x-transition:enter="transition ease-out duration-100"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-75"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 role="tooltip"
                 :style="tipStyle"
                 style="display: none;"
                 class="fixed z-[99999] pointer-events-none px-2.5 py-1 rounded-md bg-[#001e40] text-white text-[11px] font-semibold shadow-lg whitespace-nowrap tracking-wide">
                {{ $tooltipText }}
            </div>
        </template>
    @endif
</span>
