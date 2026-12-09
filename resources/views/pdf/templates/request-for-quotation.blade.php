@php
    $philhealthLogo = file_exists(public_path('images/philhealth-log.png'))
        ? base64_encode(file_get_contents(public_path('images/philhealth-log.png'))) : '';

    $bagongPilipinasLogo = file_exists(public_path('images/bagong-pilipinas-logo.png'))
        ? base64_encode(file_get_contents(public_path('images/bagong-pilipinas-logo.png'))) : '';

    $philhealthAddress = file_exists(public_path('images/philhealth-header-address.png'))
        ? base64_encode(file_get_contents(public_path('images/philhealth-header-address.png'))) : '';

    $footerLogo = file_exists(public_path('images/footer-logo.png'))
        ? base64_encode(file_get_contents(public_path('images/footer-logo.png'))) : '';

    $officeModel = $folder->office;
    $governingLhio = $officeModel?->governing_lhio;

    $officeLabel = $officeModel?->name ?: ($folder->requesting_unit ?: 'PhilHealth Regional Office X');
    $toOfficeName = $governingLhio?->name ?: ($officeModel?->name ?: 'PhilHealth Regional Office X');
    $controlNo = $folder->rfq_control_no ?: ($folder->pr_number ?: $folder->tracking_number);

    $canvasser = \App\Services\SignatoryService::getOfficialCanvasserForOffice($officeModel);
    $officeHead = \App\Services\SignatoryService::getOfficeHeadEmployeeForRfq($officeModel);

    $canvasserName = $canvasser?->fullname ? strtoupper($canvasser->fullname) : '';
    $officeHeadName = $officeHead?->fullname ? strtoupper($officeHead->fullname) : '';
    $officeHeadDesignation = $officeHead?->designation ?: 'Office Head';

    $addressParts = $officeModel
        ? $officeModel->resolveAddressParts()
        : [
            'address' => '8F Gateway Tower 2, Limketkai Center, C.M. Recto Avenue',
            'city_address' => 'Cagayan de Oro City',
            'province' => 'Misamis Oriental',
        ];

    $officeAddress = $addressParts['address'];
    $officeCityProvince = implode(', ', array_filter([
        $addressParts['city_address'] ?? '',
        $addressParts['province'] ?? '',
    ]));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Request for Quotation - {{ $controlNo }}</title>
    <style>
        @font-face {
            font-family: 'Gelasio';
            src: url("{{ public_path('fonts/Gelasio/static/Gelasio-Regular.ttf') }}") format('truetype');
            font-weight: normal;
            font-style: normal;
        }
        @font-face {
            font-family: 'Gelasio';
            src: url("{{ public_path('fonts/Gelasio/static/Gelasio-Bold.ttf') }}") format('truetype');
            font-weight: bold;
            font-style: normal;
        }
        @font-face {
            font-family: 'Gelasio';
            src: url("{{ public_path('fonts/Gelasio/static/Gelasio-Italic.ttf') }}") format('truetype');
            font-weight: normal;
            font-style: italic;
        }
        @font-face {
            font-family: 'Gelasio';
            src: url("{{ public_path('fonts/Gelasio/static/Gelasio-BoldItalic.ttf') }}") format('truetype');
            font-weight: bold;
            font-style: italic;
        }

        @page {
            size: A4;
            margin: 0.3in 0.35in 0.3in 0.35in;
        }

        * { box-sizing: border-box; }

        body {
            font-family: 'Gelasio', Arial, sans-serif;
            font-size: 10.5px;
            line-height: 1.35;
            color: #000;
            margin: 0;
            padding: 0;
            background: #fff;
        }

        .layout-table {
            width: 100%;
            border-collapse: collapse;
            border: none !important;
        }

        .layout-table > thead > tr > td,
        .layout-table > tbody > tr > td,
        .layout-table > tfoot > tr > td {
            border: none !important;
            padding: 0 !important;
        }

        .header-content {
            width: 100%;
            padding-bottom: 10px;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
            border: none !important;
        }

        .header-table td {
            border: none !important;
            padding: 0 !important;
            vertical-align: middle;
        }

        .ph-left {
            width: 25%;
            text-align: left;
        }

        .ph-center {
            text-align: right;
            padding-right: 20px !important;
        }

        .ph-right {
            width: 45%;
            text-align: right;
            white-space: nowrap;
        }

        .vline {
            display: inline-block;
            width: 1.5px;
            height: 64px;
            background-color: #000;
            vertical-align: middle;
            margin-right: 8px;
        }

        .logo-philhealth { height: 58px; width: auto; display: inline-block; vertical-align: middle; }
        .logo-pilipinas  { height: 70px; width: auto; display: inline-block; vertical-align: middle; }
        .logo-address    { height: 62px; width: auto; display: inline-block; vertical-align: middle; }

        .footer-space { height: 58px; }

        .footer-fixed {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #fff;
        }

        .logo-footer { height: 48px; width: auto; }

        .rfq-title {
            text-align: center;
            font-size: 14px;
            font-weight: bold;
            letter-spacing: 0.5px;
            margin: 4px 0 10px 0;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 10.5px;
        }

        .meta-table td {
            padding: 2px 0;
            vertical-align: bottom;
        }

        .underline-val {
            border-bottom: 1px solid #000;
            display: inline-block;
            padding: 0 6px 1px 6px;
            font-weight: bold;
        }

        .conditions-box {
            margin: 6px 0 10px 0;
        }

        .conditions-title {
            font-weight: bold;
            margin-bottom: 4px;
        }

        .conditions-list {
            margin: 0;
            padding-left: 20px;
        }

        .conditions-list li {
            margin-bottom: 2px;
        }

        .sub-list {
            list-style-type: lower-alpha;
            margin: 2px 0 2px 18px;
            padding-left: 8px;
        }

        .blank-line {
            display: inline-block;
            border-bottom: 1px solid #000;
            min-width: 90px;
            height: 11px;
            vertical-align: baseline;
        }

        .blank-line-lg {
            display: inline-block;
            border-bottom: 1px solid #000;
            min-width: 140px;
            height: 11px;
            vertical-align: baseline;
        }

        .para {
            margin: 7px 0;
            text-align: justify;
        }

        .signatory-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
            margin-bottom: 12px;
        }

        .signatory-table td {
            width: 50%;
            vertical-align: top;
            padding: 4px 10px 0 10px;
            text-align: center;
        }

        .sig-name {
            font-weight: bold;
            text-transform: uppercase;
            border-bottom: 1px solid #000;
            display: inline-block;
            min-width: 210px;
            padding: 0 6px 2px 6px;
            min-height: 16px;
        }

        .sig-title {
            font-size: 10px;
            margin-top: 2px;
        }

        .sig-date {
            font-size: 10px;
            margin-top: 10px;
        }

        .cut-divider {
            border: none;
            border-top: 1.2px dashed #000;
            margin: 12px 0 10px 0;
        }

        .reply-header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
        }

        .reply-header-table td {
            vertical-align: top;
            padding: 2px 0;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
            margin-bottom: 10px;
            font-size: 10px;
        }

        .items-table th,
        .items-table td {
            border: 1px solid #000;
            padding: 4px 6px;
            vertical-align: top;
        }

        .items-table th {
            text-align: center;
            font-weight: bold;
            background-color: #f3f4f6;
            text-transform: uppercase;
            font-size: 9.5px;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .font-bold { font-weight: bold; }

        .terms-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            margin-bottom: 8px;
            font-size: 10px;
        }

        .terms-table td {
            padding: 2px 0;
        }

        .vendor-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
            font-size: 10px;
            page-break-inside: avoid;
        }

        .vendor-table td {
            width: 50%;
            vertical-align: top;
            padding: 3px 8px 3px 0;
        }

        .vendor-line {
            border-bottom: 1px solid #000;
            height: 16px;
            margin-top: 2px;
            margin-bottom: 2px;
        }

        .vendor-caption {
            text-align: center;
            font-size: 9.5px;
            margin-bottom: 8px;
        }
    </style>
</head>
<body>

    <table class="layout-table">
        <thead>
            <tr>
                <td>
                    <div class="header-content">
                        <table class="header-table">
                            <tr>
                                <td class="ph-left">
                                    @if($philhealthLogo)
                                        <img src="data:image/png;base64,{{ $philhealthLogo }}" class="logo-philhealth" alt="PhilHealth Logo">
                                    @endif
                                </td>
                                <td class="ph-center">
                                    @if($bagongPilipinasLogo)
                                        <img src="data:image/png;base64,{{ $bagongPilipinasLogo }}" class="logo-pilipinas" alt="Bagong Pilipinas Logo">
                                    @endif
                                </td>
                                <td class="ph-right">
                                    <span class="vline"></span>
                                    @if($philhealthAddress)
                                        <img src="data:image/png;base64,{{ $philhealthAddress }}" class="logo-address" alt="PhilHealth Regional Office">
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </div>
                </td>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <div class="rfq-title">REQUEST FOR QUOTATION</div>

                    {{-- Office & Control No. --}}
                    <table class="meta-table">
                        <tr>
                            <td style="width: 62%;">
                                <strong>OFFICE/SECTION/UNIT:</strong>
                                <span class="underline-val" style="min-width: 220px;">{{ $officeLabel }}</span>
                            </td>
                            <td style="width: 38%; text-align: right;">
                                <strong>Control No.:</strong>
                                <span class="underline-val" style="min-width: 130px; text-align: center;">{{ $controlNo }}</span>
                            </td>
                        </tr>
                    </table>

                    {{-- General Conditions --}}
                    <div class="conditions-box">
                        <div class="conditions-title">General Conditions:</div>
                        <ol class="conditions-list">
                            <li>All entries must be typewritten or written legibly in print</li>
                            <li>Except for custom-made items, delivery period shall be within <span class="blank-line" style="min-width: 75px;"></span> calendar days from receipt of the approved Purchase Order.</li>
                            <li>
                                Standard warranty period: (from date of acceptance by PhilHealth)
                                <ol class="sub-list">
                                    <li>For Supplies &amp; Materials: at least six (6) months</li>
                                    <li>For Equipment: at least one (1) year</li>
                                </ol>
                            </li>
                            <li>Price validity shall be for a period of 30 calendar days</li>
                            <li>Valid &amp; Current Mayor's Permit/Municipal License</li>
                            <li>Recent BIR, DTI/SEC Registration Certificate and other documents required in CO 2020-0019</li>
                            <li>PhilGEPS Registration Certificate</li>
                            <li>Tax Clearance</li>
                            <li>Others: <span class="blank-line-lg" style="min-width: 210px;"></span> (eg. Swatches, sample materials, lay-out, etc.)</li>
                        </ol>
                    </div>

                    <p class="para">
                        In accordance with the General Conditions, please quote your lowest price on the item/s listed in the matrix below &amp; state the shortest time delivery. This has been posted on the G-EPS website from <span class="blank-line" style="min-width: 110px;"></span> to <span class="blank-line" style="min-width: 110px;"></span>.
                    </p>

                    <p class="para">
                        Kindly submit/fax your quotation duly signed by your representative together with the above-mentioned requirements from item nos. 5 to 9 before the close of business hours on <span class="blank-line" style="min-width: 130px;"></span>.
                    </p>

                    {{-- Canvasser & Office Head Signatories --}}
                    <table class="signatory-table">
                        <tr>
                            <td>
                                <div class="sig-name">{{ $canvasserName }}</div>
                                <div class="sig-title">Official Canvasser</div>
                                <div class="sig-date">Date: <span class="blank-line" style="min-width: 130px;"></span></div>
                            </td>
                            <td>
                                <div class="sig-name">{{ $officeHeadName }}</div>
                                <div class="sig-title">{{ $officeHeadDesignation }}</div>
                                <div class="sig-date">Date: <span class="blank-line" style="min-width: 130px;"></span></div>
                            </td>
                        </tr>
                    </table>

                    <hr class="cut-divider">

                    {{-- Supplier Return Header --}}
                    <table class="reply-header-table">
                        <tr>
                            <td colspan="2" class="text-right" style="padding-bottom: 6px;">
                                Date: <span class="blank-line" style="min-width: 140px;"></span>
                            </td>
                        </tr>
                        <tr>
                            <td style="width: 14%; font-weight: bold;">TO:</td>
                            <td style="width: 86%;">
                                <div class="font-bold">{{ $toOfficeName }}</div>
                                <div>{{ $officeAddress }}</div>
                                @if($officeCityProvince)
                                    <div>{{ $officeCityProvince }}</div>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td style="font-weight: bold; padding-top: 6px;">ATTENTION:</td>
                            <td style="padding-top: 6px;">
                                <div class="font-bold">{{ $officeHeadName ?: '____________________________' }}</div>
                                <div>{{ $officeHeadDesignation }}</div>
                            </td>
                        </tr>
                    </table>

                    <p class="para">
                        After having carefully read and accepted your General Conditions, please refer to the price quotation we have indicated on the space provided for:
                    </p>

                    {{-- Quotation Matrix --}}
                    <table class="items-table">
                        <thead>
                            <tr>
                                <th style="width: 8%;">QTY</th>
                                <th style="width: 10%;">UNIT</th>
                                <th style="width: 52%;">JOB DESCRIPTION</th>
                                <th style="width: 15%;">UNIT PRICE</th>
                                <th style="width: 15%;">TOTAL PRICE</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($folder->prItems as $item)
                                <tr>
                                    <td class="text-center">{{ number_format((float) $item->total_qty, fmod((float) $item->total_qty, 1.0) === 0.0 ? 0 : 2) }}</td>
                                    <td class="text-center">{{ $item->unit ?? 'pcs' }}</td>
                                    <td>{{ $item->item_description_override }}</td>
                                    <td>&nbsp;</td>
                                    <td>&nbsp;</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center" style="padding: 12px;">No items specified.</td>
                                </tr>
                            @endforelse
                            <tr>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                                <td style="font-style: italic;">
                                    <strong>Purpose:</strong> {{ $folder->overall_purpose ?: '—' }}
                                </td>
                                <td>&nbsp;</td>
                                <td>&nbsp;</td>
                            </tr>
                        </tbody>
                    </table>

                    {{-- Supplier Delivery / Warranty Terms --}}
                    <table class="terms-table">
                        <tr>
                            <td style="width: 55%;"></td>
                            <td style="width: 45%; text-align: right;">
                                Delivery Period: <span class="blank-line" style="min-width: 130px;"></span>
                            </td>
                        </tr>
                        <tr>
                            <td></td>
                            <td style="text-align: right;">
                                Warranty: <span class="blank-line" style="min-width: 130px;"></span>
                            </td>
                        </tr>
                        <tr>
                            <td></td>
                            <td style="text-align: right;">
                                Items available until: <span class="blank-line" style="min-width: 130px;"></span>
                            </td>
                        </tr>
                    </table>

                    <p class="para">
                        I/We bind ourselves that the prices quoted above are the lowest we can offer and are applicable from <span class="blank-line" style="min-width: 110px;"></span> to <span class="blank-line" style="min-width: 110px;"></span>.
                    </p>

                    {{-- Vendor Footer Block --}}
                    <table class="vendor-table">
                        <tr>
                            <td style="width: 50%; padding-right: 20px; vertical-align: top;">
                                <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
                                    <tr>
                                        <td style="width: 1%; white-space: nowrap; padding: 0 6px 4px 0; vertical-align: bottom;">Business Address:</td>
                                        <td style="border-bottom: 1px solid #000; padding: 0 0 4px 0;">&nbsp;</td>
                                    </tr>
                                    <tr>
                                        <td colspan="2" style="border-bottom: 1px solid #000; height: 20px; padding: 0;">&nbsp;</td>
                                    </tr>
                                    <tr>
                                        <td colspan="2" style="height: 8px; padding: 0;"></td>
                                    </tr>
                                    <tr>
                                        <td style="width: 1%; white-space: nowrap; padding: 0 6px 4px 0; vertical-align: bottom;">Tel. nos./Fax no.:</td>
                                        <td style="border-bottom: 1px solid #000; padding: 0 0 4px 0;">&nbsp;</td>
                                    </tr>
                                    <tr>
                                        <td colspan="2" style="height: 8px; padding: 0;"></td>
                                    </tr>
                                    <tr>
                                        <td style="width: 1%; white-space: nowrap; padding: 0 6px 4px 0; vertical-align: bottom;">Email Address:</td>
                                        <td style="border-bottom: 1px solid #000; padding: 0 0 4px 0;">&nbsp;</td>
                                    </tr>
                                </table>
                            </td>
                            <td style="width: 50%; padding-left: 20px; vertical-align: top;">
                                <div class="vendor-line"></div>
                                <div class="vendor-caption">Corporate Name</div>

                                <div class="vendor-line"></div>
                                <div class="vendor-caption">Signature over Printed Name of Authorized Representative</div>

                                <div class="vendor-line"></div>
                                <div class="vendor-caption" style="margin-bottom: 0;">Tax Identification Number</div>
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
        @if($footerLogo)
            <img src="data:image/png;base64,{{ $footerLogo }}" class="logo-footer" alt="Accreditation Logo">
        @endif
    </div>

</body>
</html>
