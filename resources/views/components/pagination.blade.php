@props([
    'paginator',
    'label' => 'results',
    'variant' => 'attached',
    'perPageModel' => null,
    'perPageOptions' => [10, 15, 25, 50, 100],
    'scrollTo' => false,
    'showSummaryOnSinglePage' => true,
])

@php
    $hasItems = $paginator && $paginator->total() > 0;
    $shouldRender = $hasItems && ($paginator->hasPages() || $showSummaryOnSinglePage || $perPageModel);
    $wrapperClasses = $variant === 'card'
        ? 'px-6 py-4 bg-white border border-[#c3c6d1] rounded-xl shadow-sm flex flex-col sm:flex-row justify-between items-center gap-4'
        : 'px-6 py-4 border-t border-[#c3c6d1] bg-[#f9f9fe] flex flex-col sm:flex-row justify-between items-center gap-4';
@endphp

@if ($shouldRender)
    <div {{ $attributes->merge(['class' => $wrapperClasses]) }}>
        <div class="flex flex-wrap items-center gap-4">
            @if ($perPageModel)
                @php
                    $perPageSelectOptions = collect($perPageOptions)->mapWithKeys(fn ($opt) => [(string) $opt => (string) $opt])->all();
                @endphp
                <div class="flex items-center gap-2">
                    <label class="text-xs font-bold text-[#43474f] uppercase tracking-wider">Rows</label>
                    <div class="w-20">
                        <x-form-select
                            size="sm"
                            wire:model.live="{{ $perPageModel }}"
                            :options="$perPageSelectOptions"
                        />
                    </div>
                </div>
                <div class="h-4 w-px bg-[#c3c6d1] hidden sm:block"></div>
            @endif

            <p class="text-xs font-semibold text-[#43474f]">
                Showing
                <span class="font-bold text-[#001e40]">{{ number_format($paginator->firstItem()) }}</span>–<span class="font-bold text-[#001e40]">{{ number_format($paginator->lastItem()) }}</span>
                of
                <span class="font-bold text-[#001e40]">{{ number_format($paginator->total()) }}</span>
                {{ $label }}
            </p>
        </div>

        @if ($paginator->hasPages())
            {{ $paginator->onEachSide(1)->links('components.pagination-links', ['scrollTo' => $scrollTo]) }}
        @endif
    </div>
@endif
