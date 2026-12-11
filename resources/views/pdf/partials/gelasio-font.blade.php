@php
    $gelasioRegular = file_exists(public_path('fonts/Gelasio/static/Gelasio-Regular.ttf'))
        ? base64_encode(file_get_contents(public_path('fonts/Gelasio/static/Gelasio-Regular.ttf'))) : '';
    $gelasioBold = file_exists(public_path('fonts/Gelasio/static/Gelasio-Bold.ttf'))
        ? base64_encode(file_get_contents(public_path('fonts/Gelasio/static/Gelasio-Bold.ttf'))) : '';
    $gelasioItalic = file_exists(public_path('fonts/Gelasio/static/Gelasio-Italic.ttf'))
        ? base64_encode(file_get_contents(public_path('fonts/Gelasio/static/Gelasio-Italic.ttf'))) : '';
    $gelasioBoldItalic = file_exists(public_path('fonts/Gelasio/static/Gelasio-BoldItalic.ttf'))
        ? base64_encode(file_get_contents(public_path('fonts/Gelasio/static/Gelasio-BoldItalic.ttf'))) : '';
@endphp
@if($gelasioRegular)
@font-face {
    font-family: 'Gelasio';
    src: url("data:font/ttf;base64,{{ $gelasioRegular }}") format('truetype');
    font-weight: normal;
    font-style: normal;
}
@endif
@if($gelasioBold)
@font-face {
    font-family: 'Gelasio';
    src: url("data:font/ttf;base64,{{ $gelasioBold }}") format('truetype');
    font-weight: bold;
    font-style: normal;
}
@endif
@if($gelasioItalic)
@font-face {
    font-family: 'Gelasio';
    src: url("data:font/ttf;base64,{{ $gelasioItalic }}") format('truetype');
    font-weight: normal;
    font-style: italic;
}
@endif
@if($gelasioBoldItalic)
@font-face {
    font-family: 'Gelasio';
    src: url("data:font/ttf;base64,{{ $gelasioBoldItalic }}") format('truetype');
    font-weight: bold;
    font-style: italic;
}
@endif
