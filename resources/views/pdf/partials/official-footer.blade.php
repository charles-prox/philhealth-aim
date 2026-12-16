@php
    $__footerLogo = file_exists(public_path('images/footer-logo.png'))
        ? base64_encode(file_get_contents(public_path('images/footer-logo.png'))) : '';
    $__secCode = $securityCode ?? (isset($folder) ? 'TRK-' . strtoupper(substr(md5((string) $folder->id), 0, 12)) : null);
    $__secBarcode = $__secCode ? \App\Services\BarcodeService::renderCode128Svg($__secCode, 1, 22) : null;
@endphp
<div class="aim-footer-fixed">
    <table class="aim-footer-table">
        <tr>
            <td style="text-align: left; vertical-align: bottom;">
                @if($__footerLogo)
                    <img src="data:image/png;base64,{{ $__footerLogo }}" class="aim-logo-footer" alt="Accreditation Logo">
                @endif
            </td>
            @if(!empty($footerCenterText))
                <td style="text-align: center; vertical-align: bottom; font-size: 9px; color: #374151;">
                    {!! $footerCenterText !!}
                </td>
            @endif
            <td style="text-align: right; vertical-align: bottom;">
                @if($__secCode && $__secBarcode)
                    <div style="display: inline-block; text-align: center; border: 1px solid #374151; padding: 3px 6px; background: #fff;">
                        <div style="display: inline-block;">{!! $__secBarcode !!}</div>
                        <div style="font-family: 'Courier New', monospace; font-size: 7.5px; font-weight: bold; color: #111827; margin-top: 1px;">{{ $__secCode }}</div>
                    </div>
                @endif
            </td>
        </tr>
    </table>
</div>
