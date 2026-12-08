@props(['name' => null])

@php
    $iconName = trim((string) ($name ?? $slot ?? ''));
    $safeName = preg_replace('/[^a-z0-9_-]/i', '', $iconName) ?? '';

    static $iconCache = [];

    if ($safeName !== '' && !array_key_exists($safeName, $iconCache)) {
        $path = public_path("icons/{$safeName}.svg");
        if (is_file($path)) {
            $raw = trim((string) file_get_contents($path));
            // Extract inner SVG path(s) and viewBox so Blade attributes merge cleanly
            preg_match('/viewBox="([^"]+)"/i', $raw, $vb);
            $inner = preg_replace('/^<svg[^>]*>|<\/svg>$/i', '', $raw);
            $iconCache[$safeName] = [
                'viewBox' => $vb[1] ?? '0 -960 960 960',
                'inner' => $inner,
            ];
        } else {
            $iconCache[$safeName] = null;
        }
    }

    $svgData = $safeName !== '' ? ($iconCache[$safeName] ?? null) : null;
@endphp

@if($svgData)
    <svg xmlns="http://www.w3.org/2000/svg"
         viewBox="{{ $svgData['viewBox'] }}"
         width="1em"
         height="1em"
         fill="currentColor"
         aria-hidden="true"
         {{ $attributes->merge(['class' => 'inline-block shrink-0 align-middle leading-none']) }}>
        {!! $svgData['inner'] !!}
    </svg>
@elseif($safeName !== '')
    {{-- Fallback indicator if an icon SVG is missing from public/icons/ --}}
    <span {{ $attributes->merge(['class' => 'inline-flex items-center justify-center w-[1em] h-[1em] text-[10px] font-mono opacity-60']) }} title="Missing icon: public/icons/{{ $safeName }}.svg">?</span>
@endif
