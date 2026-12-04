@php
    $pageName = $paginator->getPageName();
    $scrollIntoViewJs = (isset($scrollTo) && $scrollTo !== false)
        ? "(\$el.closest('{$scrollTo}') || document.querySelector('{$scrollTo}'))?.scrollIntoView({ behavior: 'smooth', block: 'start' })"
        : '';
@endphp

@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination Navigation" class="flex items-center justify-end">
        {{-- Mobile Compact Controls --}}
        <div class="flex items-center gap-2 sm:hidden">
            <button type="button"
                    wire:click="previousPage('{{ $pageName }}')"
                    @if($scrollIntoViewJs) x-on:click="{{ $scrollIntoViewJs }}" @endif
                    wire:loading.attr="disabled"
                    @disabled($paginator->onFirstPage())
                    class="inline-flex items-center gap-1 px-3 py-2 text-xs font-bold rounded-lg border border-[#c3c6d1] bg-white text-[#43474f] hover:border-[#001e40] hover:text-[#001e40] disabled:opacity-40 disabled:pointer-events-none transition-all">
                <span class="material-symbols-outlined text-[16px]">chevron_left</span>
                Prev
            </button>

            <span class="px-2.5 py-2 text-xs font-bold text-[#001e40]">
                {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}
            </span>

            <button type="button"
                    wire:click="nextPage('{{ $pageName }}')"
                    @if($scrollIntoViewJs) x-on:click="{{ $scrollIntoViewJs }}" @endif
                    wire:loading.attr="disabled"
                    @disabled(!$paginator->hasMorePages())
                    class="inline-flex items-center gap-1 px-3 py-2 text-xs font-bold rounded-lg border border-[#c3c6d1] bg-white text-[#43474f] hover:border-[#001e40] hover:text-[#001e40] disabled:opacity-40 disabled:pointer-events-none transition-all">
                Next
                <span class="material-symbols-outlined text-[16px]">chevron_right</span>
            </button>
        </div>

        {{-- Desktop Material 3 Page Controls --}}
        <div class="hidden sm:inline-flex items-center gap-1.5">
            {{-- Previous Button --}}
            <button type="button"
                    wire:click="previousPage('{{ $pageName }}')"
                    @if($scrollIntoViewJs) x-on:click="{{ $scrollIntoViewJs }}" @endif
                    wire:loading.attr="disabled"
                    @disabled($paginator->onFirstPage())
                    aria-label="Previous page"
                    class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-[#c3c6d1] bg-white text-[#43474f] hover:bg-[#f4f3f8] hover:border-[#001e40] hover:text-[#001e40] disabled:opacity-40 disabled:pointer-events-none transition-all">
                <span class="material-symbols-outlined text-[18px]">chevron_left</span>
            </button>

            {{-- Page Numbers --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span aria-disabled="true"
                          class="inline-flex items-center justify-center min-w-[32px] h-9 px-1.5 text-xs font-bold text-[#43474f]/60 select-none">
                        {{ $element }}
                    </span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span wire:key="paginator-{{ $pageName }}-page{{ $page }}"
                                  aria-current="page"
                                  class="inline-flex items-center justify-center min-w-[36px] h-9 px-3 rounded-lg border border-[#001e40] bg-[#001e40] text-white text-xs font-bold shadow-sm select-none">
                                {{ $page }}
                            </span>
                        @else
                            <button type="button"
                                    wire:key="paginator-{{ $pageName }}-page{{ $page }}"
                                    wire:click="gotoPage({{ $page }}, '{{ $pageName }}')"
                                    @if($scrollIntoViewJs) x-on:click="{{ $scrollIntoViewJs }}" @endif
                                    wire:loading.attr="disabled"
                                    aria-label="Go to page {{ $page }}"
                                    class="inline-flex items-center justify-center min-w-[36px] h-9 px-3 rounded-lg border border-[#c3c6d1] bg-white text-[#43474f] text-xs font-bold hover:bg-[#f4f3f8] hover:border-[#001e40] hover:text-[#001e40] transition-all">
                                {{ $page }}
                            </button>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Next Button --}}
            <button type="button"
                    wire:click="nextPage('{{ $pageName }}')"
                    @if($scrollIntoViewJs) x-on:click="{{ $scrollIntoViewJs }}" @endif
                    wire:loading.attr="disabled"
                    @disabled(!$paginator->hasMorePages())
                    aria-label="Next page"
                    class="inline-flex items-center justify-center w-9 h-9 rounded-lg border border-[#c3c6d1] bg-white text-[#43474f] hover:bg-[#f4f3f8] hover:border-[#001e40] hover:text-[#001e40] disabled:opacity-40 disabled:pointer-events-none transition-all">
                <span class="material-symbols-outlined text-[18px]">chevron_right</span>
            </button>
        </div>
    </nav>
@endif
