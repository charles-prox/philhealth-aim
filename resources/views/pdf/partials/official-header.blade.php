@php
    $__phLogo = file_exists(public_path('images/philhealth-log.png'))
        ? base64_encode(file_get_contents(public_path('images/philhealth-log.png'))) : '';
    $__bpLogo = file_exists(public_path('images/bagong-pilipinas-logo.png'))
        ? base64_encode(file_get_contents(public_path('images/bagong-pilipinas-logo.png'))) : '';
    $__phAddr = file_exists(public_path('images/philhealth-header-address.png'))
        ? base64_encode(file_get_contents(public_path('images/philhealth-header-address.png'))) : '';
@endphp
<div class="aim-header-fixed">
    <table class="aim-header-table">
        <tr>
            <td class="aim-ph-left">
                @if($__phLogo)
                    <img src="data:image/png;base64,{{ $__phLogo }}" class="aim-logo-philhealth" alt="PhilHealth Logo">
                @endif
            </td>
            <td class="aim-ph-center">
                @if($__bpLogo)
                    <img src="data:image/png;base64,{{ $__bpLogo }}" class="aim-logo-pilipinas" alt="Bagong Pilipinas">
                @endif
            </td>
            <td class="aim-ph-right">
                <div class="aim-vline"></div>
                @if($__phAddr)
                    <img src="data:image/png;base64,{{ $__phAddr }}" class="aim-logo-address" alt="PhilHealth Address">
                @endif
            </td>
        </tr>
    </table>
</div>
