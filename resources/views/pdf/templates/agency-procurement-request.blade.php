<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    @php
        $isBlank = (bool) ($isBlank ?? false);
        $items = $isBlank ? $folder->prItems : $folder->aprQuotedPrItems();
        $controlNo = $isBlank ? '' : ($folder->apr_number ?: '');
        $datePrepared = $isBlank
            ? now()->format('m/d/Y')
            : ($folder->apr_date?->format('m/d/Y') ?? $folder->apr_created_at?->format('m/d/Y') ?? now()->format('m/d/Y'));

        $canvasserId = $folder->apr_created_by_id
            ?: \App\Models\SignatoryRegistry::getActiveSignatoryFor('OFFICIAL_CANVASSER', null);
        $canvasserEmp = $canvasserId ? \App\Models\Employee::find($canvasserId) : $folder->aprCreatedBy;

        $msdHeadId = $folder->apr_msd_signed_by_id ?: \App\Models\SignatoryRegistry::getActiveSignatoryFor('MSD_HEAD');
        $msdHeadEmp = $msdHeadId ? \App\Models\Employee::find($msdHeadId) : $folder->aprMsdSignedBy;

        $budgetId = $folder->apr_budget_signed_by_id ?: \App\Models\SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER');
        $budgetEmp = $budgetId ? \App\Models\Employee::find($budgetId) : $folder->aprBudgetSignedBy;

        $rvpId = $folder->apr_rvp_signed_by_id ?: \App\Models\SignatoryRegistry::getActiveSignatoryFor('RVP');
        $rvpEmp = $rvpId ? \App\Models\Employee::find($rvpId) : $folder->aprRvpSignedBy;

        $selectedActions = $folder->apr_actions ?? [];
        $actionLabels = [
            'price_estimate' => 'Please furnish with us Price Estimate (for office equipment/furniture & supplementary items)',
            'purchase_per_estimate' => 'Please purchase for our agency/furniture/supplementary items per your Price Estimate',
            'issue_common_use' => 'Please issue common-use supplies/materials per price list as of ___________________',
            'cert_reasonableness' => 'Please issue Certificate or Price Reasonableness',
            'latest_price_list' => 'Please furnish us with your latest/updated Price List',
        ];

        $securityCode = \App\Services\BarcodeService::securityCodeFor($folder);
        $securityBarcodeSvg = \App\Services\BarcodeService::renderCode128Svg($securityCode, 1, 18);
    @endphp
    <title>Agency Procurement Request - {{ $controlNo ?: ($folder->pr_number ?: $folder->tracking_number) }}</title>
    <style>
        @include('pdf.partials.gelasio-font')

        @page {
            size: A4 portrait;
            margin: 12mm 14mm 14mm 14mm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Gelasio', Georgia, serif;
            font-size: 9.5px;
            line-height: 1.3;
            color: #000;
            margin: 0;
            padding: 0 0 60px 0;
        }

        .apr-footer-fixed {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: #fff;
            padding-top: 4px;
        }

        .outer-box {
            border: 1.5px solid #000;
            width: 100%;
        }

        .top-table {
            width: 100%;
            border-collapse: collapse;
        }

        .top-table td {
            border: 1px solid #000;
            padding: 4px 8px;
            vertical-align: middle;
        }

        .gray-bar {
            background: #d9d9d9;
            font-weight: bold;
            text-align: center;
            font-size: 10.5px;
            letter-spacing: 0.4px;
        }

        .urgent-badge {
            display: inline-block;
            border: 1.5px solid #991b1b;
            color: #991b1b;
            font-weight: bold;
            font-size: 8.5px;
            padding: 2px 6px;
            letter-spacing: 0.4px;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9px;
        }

        .items-table th,
        .items-table td {
            border: 1px solid #000;
            padding: 4px 6px;
            vertical-align: middle;
        }

        .items-table th {
            background: #d9d9d9;
            font-weight: bold;
            text-align: center;
            font-size: 8.5px;
        }

        .sig-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5px;
        }

        .sig-table td {
            border: 1px solid #000;
            padding: 6px 8px;
            vertical-align: top;
        }

        .digi-box {
            font-family: 'Courier New', monospace;
            font-size: 7px;
            color: #1e3a8a;
            border: 1px dashed #1e3a8a;
            padding: 2px 5px;
            display: inline-block;
            margin: 4px auto 0 auto;
            line-height: 1.2;
        }
    </style>
</head>
<body>

<div class="outer-box">
    {{-- Top Header Block --}}
    <table class="top-table">
        <tr>
            <td rowspan="2" style="width: 56%; text-align: center; font-weight: bold; font-size: 10.5px;">
                PHILIPPINE HEALTH INSURANCE CORPORATION<br>
                CAGAYAN DE ORO CITY
                @if (!$isBlank && $folder->apr_is_urgent)
                    <div style="margin-top: 4px;">
                        <span class="urgent-badge">KALIWAAN · URGENT (PS-DBM)</span>
                    </div>
                @endif
            </td>
            <td style="width: 44%; font-size: 9px;">
                <strong>AGENCY ACCT. CODE :</strong> {{ $folder->apr_agency_acct_code ?: '' }}
            </td>
        </tr>
        <tr>
            <td style="font-size: 9px;">
                <strong>AGENCY CONTROL No. :</strong><br>
                <div style="text-align: center; font-weight: bold; font-size: 10px; margin-top: 2px;">
                    {{ $controlNo ?: ($isBlank ? '(For PS-DBM Quotation)' : '') }}
                </div>
            </td>
        </tr>
        <tr>
            <td class="gray-bar">AGENCY PROCUREMENT REQUEST</td>
            <td style="font-size: 9px;">
                <strong>PS APR No.</strong> {{ $folder->apr_ps_no ?: '' }}
            </td>
        </tr>
    </table>

    {{-- Recipient & Action Requested --}}
    <div style="padding: 8px 10px; border-bottom: 1px solid #000;">
        <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
            <tr>
                <td style="width: 65%; vertical-align: top;">
                    <strong>To:</strong>&nbsp;&nbsp;&nbsp;<strong>THE PROCUREMENT SERVICE</strong><br>
                    <span style="margin-left: 24px;">DBM RO - X</span><br>
                    <span style="margin-left: 24px;">Zone 1, National Highway, Bulua, CDO</span>
                </td>
                <td style="width: 35%; text-align: center; vertical-align: bottom;">
                    <div style="border-bottom: 1px solid #000; font-weight: bold; padding-bottom: 2px;">{{ $datePrepared }}</div>
                    <div style="font-size: 8.5px; margin-top: 2px;">Date Prepared</div>
                </td>
            </tr>
        </table>

        <div style="text-align: center; font-weight: bold; font-size: 9.5px; margin: 10px 0 6px 0;">
            ACTION REQUESTED ON THE ITEM LISTED BELOW
        </div>

        <div style="font-size: 8.8px; line-height: 1.55;">
            @foreach ($actionLabels as $key => $label)
                <div>
                    [ {{ in_array($key, $selectedActions, true) ? 'X' : ' ' }} ] {{ $label }}
                </div>
            @endforeach
            <div>
                [ {{ !empty($folder->apr_other_action) ? 'X' : ' ' }} ] Other (Specify)
                <span style="border-bottom: 1px solid #000; display: inline-block; min-width: 260px;">
                    {{ $folder->apr_other_action ?: '' }}
                </span>
            </div>
        </div>

        <div style="text-align: center; font-weight: bold; font-size: 9px; margin-top: 8px;">
            IMPORTANT!! PLEASE SEE THE INSTRUCTIONS/CONDITIONS AT THE BACK OF ORIGINAL COPY
        </div>
    </div>

    {{-- Items Table --}}
    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 8%;">ITEM No.</th>
                <th style="width: 48%;">ITEM DESCRIPTION/SPECIFICATIONS/STOCK No.</th>
                <th style="width: 9%;">QTY.</th>
                <th style="width: 9%;">UNIT</th>
                <th style="width: 13%;">UNIT PRICE</th>
                <th style="width: 13%;">AMOUNT</th>
            </tr>
        </thead>
        <tbody>
            @php $grandTotal = 0.0; @endphp
            @foreach ($items as $idx => $item)
                @php
                    $qty = (float) ($item->quantity ?: $item->total_qty ?: 1);
                    $unitPrice = $isBlank ? null : (float) $item->apr_unit_price;
                    $amount = $isBlank ? null : (float) ($item->apr_total_price ?? ($qty * $unitPrice));
                    if (!$isBlank) {
                        $grandTotal += $amount;
                    }
                @endphp
                <tr>
                    <td style="text-align: center;">{{ $idx + 1 }}</td>
                    <td>{{ $item->item_desc }}</td>
                    <td style="text-align: center;">{{ fmod($qty, 1.0) === 0.0 ? number_format($qty, 0) : number_format($qty, 2) }}</td>
                    <td style="text-align: center;">{{ $item->unit }}</td>
                    <td style="text-align: right;">{{ $isBlank ? '' : number_format($unitPrice, 2) }}</td>
                    <td style="text-align: right;">{{ $isBlank ? '' : number_format($amount, 2) }}</td>
                </tr>
            @endforeach
            <tr>
                <td></td>
                <td style="text-align: center; font-style: italic;">xxx Nothing Follows xxx</td>
                <td></td>
                <td></td>
                <td colspan="2" style="text-align: center; padding-top: 14px;">
                    <div style="border-top: 1px solid #000; font-weight: bold; text-transform: uppercase; font-size: 8.5px; padding-top: 2px;">
                        {{ $canvasserEmp?->fullname ?? 'Canvasser' }}
                    </div>
                    <div style="font-size: 8px;">Canvasser</div>
                </td>
            </tr>
            @if (!$isBlank)
                <tr>
                    <td colspan="5" style="text-align: right; font-weight: bold;">TOTAL</td>
                    <td style="text-align: right; font-weight: bold;">Php {{ number_format((float) ($folder->apr_total_amount ?: $grandTotal), 2) }}</td>
                </tr>
            @endif
        </tbody>
    </table>

    <div style="text-align: center; font-weight: bold; font-size: 9px; padding: 3px 0; border-bottom: 1px solid #000;">
        NOTE: ALL SIGNATURES MUST BE OVER PRINTED NAME
    </div>

    {{-- Signatories Grid: MSD Head, Budget Officer, RVP --}}
    <table class="sig-table">
        <tr>
            <td style="width: 34%; text-align: center;">
                <div style="text-align: left; font-weight: bold; font-size: 8px;">
                    STOCKS REQUESTED ARE CERTIFIED TO BE WITHIN APPROVED PROGRAM:
                </div>
                @if ($folder->apr_msd_signed_at)
                    <div class="digi-box">
                        <strong>DIGITALLY SIGNED</strong><br>
                        {{ $folder->apr_msd_signed_at->format('M d, Y h:i A') }}
                    </div>
                @endif
                <div style="margin-top: {{ $folder->apr_msd_signed_at ? '8px' : '28px' }}; border-top: 1px solid #000; padding-top: 2px; font-weight: bold; text-transform: uppercase;">
                    {{ $msdHeadEmp?->fullname ?? 'Head, Management Services Division' }}
                </div>
                <div style="font-size: 8px;">{{ $msdHeadEmp?->designation ?? 'OIC, Management Services Division' }}</div>
            </td>
            <td style="width: 33%; text-align: center;">
                <div style="text-align: left; font-weight: bold; font-size: 8px;">
                    FUNDS CERTIFIED AVAILABLE:
                </div>
                @if ($folder->apr_budget_signed_at)
                    <div class="digi-box">
                        <strong>DIGITALLY SIGNED</strong><br>
                        {{ $folder->apr_budget_signed_at->format('M d, Y h:i A') }}
                    </div>
                @endif
                <div style="margin-top: {{ $folder->apr_budget_signed_at ? '8px' : '38px' }}; border-top: 1px solid #000; padding-top: 2px; font-weight: bold; text-transform: uppercase;">
                    {{ $budgetEmp?->fullname ?? 'Budget Officer' }}
                </div>
                <div style="font-size: 8px;">{{ $budgetEmp?->designation ?? 'Fiscal Examiner-A' }}</div>
            </td>
            <td style="width: 33%; text-align: center;">
                <div style="text-align: left; font-weight: bold; font-size: 8px;">
                    APPROVED:
                </div>
                @if ($folder->apr_rvp_signed_at)
                    <div class="digi-box">
                        <strong>DIGITALLY SIGNED</strong><br>
                        {{ $folder->apr_rvp_signed_at->format('M d, Y h:i A') }}
                    </div>
                @endif
                <div style="margin-top: {{ $folder->apr_rvp_signed_at ? '8px' : '38px' }}; border-top: 1px solid #000; padding-top: 2px; font-weight: bold; text-transform: uppercase;">
                    {{ $rvpEmp?->fullname ?? 'Regional Vice President' }}
                </div>
                <div style="font-size: 8px;">{{ $rvpEmp?->designation ?? 'ARVP PRO-10' }}</div>
            </td>
        </tr>
    </table>

    {{-- Bottom Check / Funds Deposited Footer --}}
    <div style="padding: 8px 10px; font-size: 8.5px; line-height: 1.7;">
        <div>
            [ ] FUNDS DEPOSITED WITH PS [ ] _____________________________&nbsp;&nbsp;&nbsp;CHECK No.: _______________________________
        </div>
        <div>
            IN THE AMOUNT OF: ________________________________________ (P _____________________________) ENCLOSED
        </div>
    </div>
</div>

<div class="apr-footer-fixed">
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="font-size: 8px; color: #374151; vertical-align: bottom;">
                P.R. No.: <strong>{{ $folder->pr_number ?: $folder->tracking_number }}</strong>
                @if (!$isBlank && $folder->apr_is_urgent)
                    · <strong>KALIWAAN / URGENT</strong>
                @endif
            </td>
            <td style="text-align: right; vertical-align: bottom;">
                <div style="display: inline-block; text-align: center; border: 1px solid #374151; padding: 2px 5px; background: #fff;">
                    <div style="display: inline-block;">{!! $securityBarcodeSvg !!}</div>
                    <div style="font-family: 'Courier New', monospace; font-size: 6.5px; font-weight: bold; color: #111827;">{{ $securityCode }}</div>
                </div>
            </td>
        </tr>
    </table>
</div>

</body>
</html>
