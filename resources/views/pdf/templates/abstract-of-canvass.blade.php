<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Abstract of Canvass - {{ $folder->aoc_number ?: $folder->pr_number }}</title>
    <style>
        @include('pdf.partials.gelasio-font')

        @page {
            size: A4 landscape;
            margin: 10mm 12mm 22mm 12mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Gelasio', Georgia, serif;
            font-size: 9.5px;
            line-height: 1.25;
            color: #000;
            margin: 0;
            padding: 0;
        }

        .wrapper-table {
            width: 100%;
            border-collapse: collapse;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        .header-table td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }

        .logo-philhealth {
            height: 52px;
            width: auto;
        }

        .logo-pilipinas {
            height: 60px;
            width: auto;
        }

        .logo-address {
            height: 54px;
            width: auto;
        }

        .vline {
            display: inline-block;
            width: 1.5px;
            height: 56px;
            background: #000;
            vertical-align: middle;
            margin-right: 6px;
        }

        .title-center {
            text-align: center;
            font-weight: bold;
            font-size: 11px;
            letter-spacing: 0.4px;
            margin-top: 2px;
        }

        .office-center {
            text-align: center;
            font-size: 9.5px;
            margin-bottom: 2px;
        }

        .aoc-no-row {
            text-align: right;
            font-weight: bold;
            font-size: 9.5px;
            margin-bottom: 4px;
        }

        .aoc-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5px;
        }

        .aoc-table th,
        .aoc-table td {
            border: 1px solid #000;
            padding: 3px 5px;
            vertical-align: middle;
        }

        .aoc-table th {
            text-align: center;
            font-weight: bold;
        }

        .text-center {
            text-align: center;
        }

        .text-right {
            text-align: right;
        }

        .text-left {
            text-align: left;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5px;
            margin-top: 6px;
        }

        .meta-table td {
            border: none;
            padding: 1.5px 4px;
            vertical-align: top;
        }

        .sig-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
            font-size: 8.5px;
        }

        .sig-table td {
            border: 1px solid #000;
            padding: 6px 8px;
            vertical-align: top;
        }

        .sig-name {
            font-weight: bold;
            text-transform: uppercase;
            text-decoration: underline;
            font-size: 9px;
            display: block;
            margin-top: 10px;
        }

        .sig-title {
            font-size: 8px;
        }

        .footer-space {
            height: 62px;
        }

        .footer-fixed {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #fff;
        }

        .logo-footer {
            height: 46px;
            width: auto;
        }
    </style>
</head>
<body>
@php
    $toBase64 = function ($path) {
        if (file_exists($path)) {
            return base64_encode(file_get_contents($path));
        }

        return null;
    };

    $philhealthLogo = $toBase64(public_path('images/philhealth-log.png'));
    $bagongLogo = $toBase64(public_path('images/bagong-pilipinas-logo.png'));
    $addressLogo = $toBase64(public_path('images/philhealth-header-address.png'));
    $footerLogo = $toBase64(public_path('images/footer-logo.png'));

    $officeModel = $folder->office;
    $divisionLabel = $officeModel?->division?->acronym ? ($officeModel->division->acronym . '/') : '';
    $unitLabel = $divisionLabel . ($officeModel?->name ?? $folder->requesting_unit ?? 'PRO X');

    $quotations = $folder->quotations;

    $canvasserId = $folder->aoc_signed_by_id
        ?: \App\Models\SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', null);
    $canvasserEmp = $canvasserId ? \App\Models\Employee::find($canvasserId) : $folder->aocSignedBy;

    $gsuOfficeId = \App\Models\Office::where('acronym', 'GSU')->value('id');
    $gsuHeadId = $gsuOfficeId ? \App\Models\SignatoryRegistry::getActiveSignatoryFor('UNIT_HEAD', $gsuOfficeId) : null;
    $gsuHeadEmp = $gsuHeadId ? \App\Models\Employee::find($gsuHeadId) : null;

    $assOfficeId = \App\Models\Office::where('acronym', 'ASS')->value('id');
    $assHeadId = $assOfficeId ? \App\Models\SignatoryRegistry::getActiveSignatoryFor('SECTION_HEAD', $assOfficeId) : null;
    $assHeadEmp = $assHeadId ? \App\Models\Employee::find($assHeadId) : null;

    $securityCode = \App\Services\BarcodeService::securityCodeFor($folder);
    $securityBarcodeSvg = \App\Services\BarcodeService::renderCode128Svg($securityCode, 1, 20);
@endphp

<table class="wrapper-table">
    <thead>
        <tr>
            <td>
                <table class="header-table">
                    <tr>
                        <td style="width: 30%; text-align: left;">
                            @if($philhealthLogo)
                                <img src="data:image/png;base64,{{ $philhealthLogo }}" class="logo-philhealth" alt="PhilHealth">
                            @endif
                        </td>
                        <td style="width: 30%; text-align: right; padding-right: 16px;">
                            @if($bagongLogo)
                                <img src="data:image/png;base64,{{ $bagongLogo }}" class="logo-pilipinas" alt="Bagong Pilipinas">
                            @endif
                        </td>
                        <td style="width: 40%; text-align: right;">
                            <div class="vline"></div>
                            @if($addressLogo)
                                <img src="data:image/png;base64,{{ $addressLogo }}" class="logo-address" alt="PhilHealth PRO X">
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>
                <div class="title-center">ABSTRACT OF CANVASS</div>
                <div class="office-center">OFFICE/SECTION/UNIT: <strong>{{ $unitLabel }}</strong></div>
                <div class="aoc-no-row">
                    <span style="text-decoration: underline;">{{ $folder->aoc_number ?: \App\Models\ProcurementFolder::generateNextAocNumber() }}</span>
                </div>

                <table class="aoc-table">
                    <thead>
                        <tr>
                            <th rowspan="3" style="width: 4%;">QTY</th>
                            <th rowspan="3" style="width: 5%;">UNIT</th>
                            <th rowspan="3" style="width: 25%;">ITEM DESCRIPTION</th>
                            @foreach($quotations as $q)
                                <th colspan="2">SUPPLIER</th>
                            @endforeach
                            <th rowspan="3" style="width: 14%;">AWARDED TO</th>
                        </tr>
                        <tr>
                            @foreach($quotations as $q)
                                <th colspan="2" style="font-weight: bold;">
                                    <div>{{ $q->supplier?->name }}</div>
                                    <div style="font-weight: normal; font-size: 7.5px;">{{ $q->supplier?->address }}</div>
                                </th>
                            @endforeach
                        </tr>
                        <tr>
                            @foreach($quotations as $q)
                                <th style="font-size: 7.5px;">UNIT PRICE</th>
                                <th style="font-size: 7.5px;">TOTAL PRICE</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($folder->prItems as $item)
                            @php
                                $awardedName = '—';
                                foreach ($quotations as $q) {
                                    $qiCheck = $q->items->firstWhere('pr_item_id', $item->id);
                                    if ($qiCheck && $qiCheck->is_awarded) {
                                        $awardedName = $q->supplier?->name ?? '—';
                                        break;
                                    }
                                }
                            @endphp
                            <tr>
                                <td class="text-center">{{ number_format($item->total_qty) }}</td>
                                <td class="text-center">{{ $item->unit }}</td>
                                <td class="text-left">{{ $item->item_desc }}</td>
                                @foreach($quotations as $q)
                                    @php
                                        $qi = $q->items->firstWhere('pr_item_id', $item->id);
                                    @endphp
                                    <td class="text-right">{{ $qi ? number_format($qi->unit_price, 2) : '—' }}</td>
                                    <td class="text-right">{{ $qi ? number_format($qi->total_price, 2) : '—' }}</td>
                                @endforeach
                                <td class="text-center" style="font-weight: bold;">{{ $awardedName }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td></td>
                            <td></td>
                            <td class="text-left">
                                <div>{{ $folder->overall_purpose }}</div>
                                <div class="text-center" style="font-weight: bold; margin-top: 2px;">xxxnothing followsxxx</div>
                            </td>
                            @foreach($quotations as $q)
                                <td></td>
                                <td></td>
                            @endforeach
                            <td></td>
                        </tr>
                    </tbody>
                </table>

                <table class="meta-table">
                    <tr>
                        <td style="width: 14%; text-align: right;"><strong>Other info:</strong></td>
                        <td style="width: 46%;"></td>
                        <td style="width: 16%; text-align: right;"><strong>Requesting Unit:</strong></td>
                        <td style="width: 24%; border-bottom: 1px solid #000;">{{ $unitLabel }}</td>
                    </tr>
                    <tr>
                        <td style="text-align: right;">Delivery Period:</td>
                        <td style="border-bottom: 1px solid #000;">{{ $folder->aoc_delivery_period ?: '' }}</td>
                        <td style="text-align: right;"><strong>PR No.:</strong></td>
                        <td style="border-bottom: 1px solid #000;"><strong>{{ $folder->pr_number ?: $folder->tracking_number }}</strong></td>
                    </tr>
                    <tr>
                        <td style="text-align: right;">Warranty:</td>
                        <td style="border-bottom: 1px solid #000;">{{ $folder->aoc_warranty ?: '' }}</td>
                        <td colspan="2" rowspan="3" style="padding-left: 12px; font-size: 7.5px;">
                            @if($folder->aoc_override_justification)
                                <strong>Lowest-Bid Override Justification:</strong><br>
                                {!! nl2br(e($folder->aoc_override_justification)) !!}
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="text-align: right;">Price Validity:</td>
                        <td style="border-bottom: 1px solid #000;">{{ $folder->aoc_price_validity ?: '' }}</td>
                    </tr>
                    <tr>
                        <td style="text-align: right;">Terms of Payment:</td>
                        <td style="border-bottom: 1px solid #000;">{{ $folder->aoc_terms_of_payment ?: '' }}</td>
                    </tr>
                </table>

                <table class="sig-table">
                    <tr>
                        <td style="width: 34%;">
                            <div style="font-style: italic; font-size: 8px; line-height: 1.25;">
                                I certify that the items above have been canvassed through local shopping, that suppliers are qualified and have quoted the lowest price they can offer as of:
                            </div>
                            <div style="margin-top: 4px; font-size: 8px;">
                                From: <strong>{{ $folder->aoc_canvass_date?->format('M d, Y') }}</strong>
                            </div>
                            @if($folder->aoc_signed_at)
                                <div style="margin-top: 6px; text-align: center;">
                                    <div style="font-family: 'Courier New', monospace; font-size: 7.5px; color: #1e3a8a; line-height: 1.2; border: 1px dashed #1e3a8a; padding: 3px 6px; display: inline-block;">
                                        <strong>DIGITALLY SIGNED</strong><br>
                                        {{ $folder->aoc_signed_at->format('M d, Y h:i A') }}
                                    </div>
                                </div>
                            @endif
                            <div class="text-center">
                                <span class="sig-name">{{ $canvasserEmp?->fullname ?? 'Official Canvasser' }}</span>
                                <span class="sig-title">Canvasser</span>
                            </div>
                        </td>
                        <td style="width: 33%; text-align: center;">
                            <div class="text-left" style="font-weight: bold;">Recommending Approval:</div>
                            @if($folder->aoc_gsu_signed_at)
                                <div style="margin-top: 10px; text-align: center;">
                                    <div style="font-family: 'Courier New', monospace; font-size: 7.5px; color: #1e3a8a; line-height: 1.2; border: 1px dashed #1e3a8a; padding: 3px 6px; display: inline-block;">
                                        <strong>DIGITALLY SIGNED</strong><br>
                                        {{ $folder->aoc_gsu_signed_at->format('M d, Y h:i A') }}
                                    </div>
                                </div>
                            @endif
                            <div style="margin-top: {{ $folder->aoc_gsu_signed_at ? '8px' : '38px' }};">
                                <span class="sig-name">{{ $folder->aocGsuSignedBy?->fullname ?? $gsuHeadEmp?->fullname ?? 'Head, General Services Unit' }}</span>
                                <span class="sig-title">Head, General Services Unit</span>
                            </div>
                        </td>
                        <td style="width: 33%; text-align: center;">
                            <div class="text-left" style="font-weight: bold;">Approved by:</div>
                            @if($folder->aoc_ass_signed_at)
                                <div style="margin-top: 10px; text-align: center;">
                                    <div style="font-family: 'Courier New', monospace; font-size: 7.5px; color: #1e3a8a; line-height: 1.2; border: 1px dashed #1e3a8a; padding: 3px 6px; display: inline-block;">
                                        <strong>DIGITALLY SIGNED</strong><br>
                                        {{ $folder->aoc_ass_signed_at->format('M d, Y h:i A') }}
                                    </div>
                                </div>
                            @endif
                            <div style="margin-top: {{ $folder->aoc_ass_signed_at ? '8px' : '38px' }};">
                                <span class="sig-name">{{ $folder->aocAssSignedBy?->fullname ?? $assHeadEmp?->fullname ?? 'Head, Administrative Services Section' }}</span>
                                <span class="sig-title">Head, Administrative Services Section</span>
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </tbody>
    <tfoot>
        <tr>
            <td>
                <div class="footer-space"></div>
            </td>
        </tr>
    </tfoot>
</table>

<div class="footer-fixed">
    <table style="width: 100%; border-collapse: collapse; border: none;">
        <tr>
            <td style="border: none; padding: 0; text-align: left; vertical-align: bottom;">
                @if($footerLogo)
                    <img src="data:image/png;base64,{{ $footerLogo }}" class="logo-footer" alt="Accreditation Logo">
                @endif
            </td>
            <td style="border: none; padding: 0; text-align: right; vertical-align: bottom;">
                <div style="display: inline-block; text-align: center; border: 1px solid #374151; padding: 3px 6px; background: #fff;">
                    <div style="font-size: 6.5px; font-weight: bold; letter-spacing: 0.4px; color: #111827; margin-bottom: 2px;">SYSTEM SECURITY CODE</div>
                    <div style="display: inline-block;">{!! $securityBarcodeSvg !!}</div>
                    <div style="font-family: 'Courier New', monospace; font-size: 7.5px; font-weight: bold; color: #111827; margin-top: 1px;">{{ $securityCode }}</div>
                </div>
            </td>
        </tr>
    </table>
</div>

</body>
</html>
