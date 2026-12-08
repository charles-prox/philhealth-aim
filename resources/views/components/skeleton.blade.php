@props([
    'variant' => 'table',
    'rows' => 6,
    'cols' => 5,
    'count' => 4,
    'showHeader' => true,
])

@if($variant === 'cards')
    <div {{ $attributes->merge(['class' => 'grid grid-cols-2 lg:grid-cols-4 gap-4 w-full']) }} aria-busy="true" aria-label="Loading summary cards">
        @for($i = 0; $i < (int) $count; $i++)
            <div class="bg-white border border-[#c3c6d1] rounded-xl p-4 shadow-2xs space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div class="h-3 w-24 rounded aim-shimmer"></div>
                    <div class="h-7 w-7 rounded-lg aim-shimmer"></div>
                </div>
                <div class="h-7 w-16 rounded-md aim-shimmer"></div>
                <div class="h-2.5 w-28 rounded aim-shimmer"></div>
            </div>
        @endfor
    </div>
@elseif($variant === 'list')
    <div {{ $attributes->merge(['class' => 'flex flex-col gap-3 w-full']) }} aria-busy="true" aria-label="Loading list items">
        @for($r = 0; $r < (int) $rows; $r++)
            <div class="bg-white border border-[#c3c6d1] rounded-xl p-4 shadow-2xs flex items-center justify-between gap-4">
                <div class="flex items-center gap-3 flex-1 min-w-0">
                    <div class="w-8 h-8 rounded-lg aim-shimmer shrink-0"></div>
                    <div class="space-y-2 flex-1">
                        <div class="h-3.5 rounded aim-shimmer {{ $r % 2 === 0 ? 'w-3/5' : 'w-1/2' }}"></div>
                        <div class="h-2.5 rounded aim-shimmer w-2/5"></div>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <div class="h-6 w-16 rounded-full aim-shimmer"></div>
                    <div class="h-8 w-8 rounded-lg aim-shimmer"></div>
                </div>
            </div>
        @endfor
    </div>
@elseif($variant === 'calendar')
    <div {{ $attributes->merge(['class' => 'bg-white border border-[#c3c6d1] rounded-2xl p-5 shadow-sm space-y-4 w-full']) }} aria-busy="true" aria-label="Loading calendar">
        <div class="flex items-center justify-between">
            <div class="h-5 w-40 rounded aim-shimmer"></div>
            <div class="flex gap-2">
                <div class="h-8 w-8 rounded-lg aim-shimmer"></div>
                <div class="h-8 w-16 rounded-lg aim-shimmer"></div>
                <div class="h-8 w-8 rounded-lg aim-shimmer"></div>
            </div>
        </div>
        <div class="grid grid-cols-7 gap-2">
            @for($c = 0; $c < 35; $c++)
                <div class="h-20 rounded-xl border border-[#eeedf2] p-2 space-y-2">
                    <div class="h-3 w-5 rounded aim-shimmer"></div>
                    @if($c % 4 === 0)
                        <div class="h-4 w-full rounded aim-shimmer"></div>
                    @endif
                </div>
            @endfor
        </div>
    </div>
@elseif($variant === 'detail')
    <div {{ $attributes->merge(['class' => 'bg-white border border-[#c3c6d1] rounded-2xl p-6 shadow-sm space-y-4 w-full']) }} aria-busy="true" aria-label="Loading details">
        <div class="flex items-center justify-between border-b border-[#eeedf2] pb-3">
            <div class="h-4 w-48 rounded aim-shimmer"></div>
            <div class="h-6 w-20 rounded-full aim-shimmer"></div>
        </div>
        <div class="space-y-2.5">
            @for($r = 0; $r < (int) $rows; $r++)
                <div class="h-3 rounded aim-shimmer {{ $r % 3 === 0 ? 'w-full' : ($r % 3 === 1 ? 'w-5/6' : 'w-2/3') }}"></div>
            @endfor
        </div>
    </div>
@else
    {{-- Default: Standard Table Skeleton --}}
    <div {{ $attributes->merge(['class' => 'bg-white border border-[#c3c6d1] rounded-xl overflow-hidden shadow-sm w-full']) }} aria-busy="true" aria-label="Loading table data">
        @if($showHeader)
            <div class="px-4 py-3.5 bg-[#f4f3f8] border-b border-[#c3c6d1] grid gap-4" style="grid-template-columns: repeat({{ max(2, (int) $cols) }}, minmax(0, 1fr));">
                @for($c = 0; $c < max(2, (int) $cols); $c++)
                    <div class="h-3 rounded aim-shimmer {{ $c === 0 ? 'w-24' : ($c === max(2, (int) $cols) - 1 ? 'w-14 ml-auto' : 'w-20') }}"></div>
                @endfor
            </div>
        @endif
        <div class="divide-y divide-[#eeedf2]">
            @for($r = 0; $r < (int) $rows; $r++)
                <div class="px-4 py-4 grid gap-4 items-center" style="grid-template-columns: repeat({{ max(2, (int) $cols) }}, minmax(0, 1fr));">
                    @for($c = 0; $c < max(2, (int) $cols); $c++)
                        @if($c === 0)
                            <div class="space-y-1.5">
                                <div class="h-3.5 rounded aim-shimmer {{ $r % 2 === 0 ? 'w-28' : 'w-24' }}"></div>
                                <div class="h-2.5 rounded aim-shimmer w-16"></div>
                            </div>
                        @elseif($c === max(2, (int) $cols) - 1)
                            <div class="flex items-center justify-end gap-1.5">
                                <div class="w-8 h-8 rounded-lg aim-shimmer"></div>
                                <div class="w-8 h-8 rounded-lg aim-shimmer"></div>
                            </div>
                        @elseif($c === max(2, (int) $cols) - 2)
                            <div class="h-5 w-16 rounded-full aim-shimmer"></div>
                        @else
                            <div class="h-3.5 rounded aim-shimmer {{ ($r + $c) % 2 === 0 ? 'w-4/5' : 'w-3/5' }}"></div>
                        @endif
                    @endfor
                </div>
            @endfor
        </div>
    </div>
@endif
