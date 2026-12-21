<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    @php
        $orderType = strtoupper($po->order_type ?: $folder->order_document_type);
        $isJo = $orderType === 'JO';
        $docTitle = $isJo ? 'JOB ORDER' : 'PURCHASE ORDER';
        $docShort = $isJo ? 'J.O.' : 'P.O.';
    @endphp
    <title>{{ $docTitle }} - {{ $po->po_number }}</title>
    <style>
        @include('pdf.partials.gelasio-font')

        @page {
            size: A4 portrait;
            margin: 10mm 13mm 12mm 13mm;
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
            padding: 0;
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

        .logo-philhealth { height: 50px; width: auto; }
        .logo-pilipinas { height: 58px; width: auto; }
        .logo-address { height: 52px; width: auto; }

        .vline {
            display: inline-block;
            width: 1.5px;
            height: 54px;
            background: #000;
            vertical-align: middle;
            margin-right: 6px;
        }

        .doc-heading {
            text-align: center;
            font-weight: bold;
            font-size: 12px;
            letter-spacing: 0.4px;
            margin: 6px 0 2px 0;
        }

        .doc-subtitle {
            text-align: center;
            font-size: 9.5px;
            margin-bottom: 8px;
        }

        .meta-grid {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
            font-size: 9.5px;
        }

        .meta-grid td {
            border: none;
            padding: 2px 4px;
            vertical-align: bottom;
        }

        .meta-line {
            border-bottom: 1px solid #000 !important;
            font-weight: bold;
            padding-bottom: 1px;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9px;
            margin-top: 6px;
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

        .terms-list {
            margin: 4px 0 0 0;
            padding-left: 20px;
            font-size: 8px;
            line-height: 1.32;
            text-align: justify;
        }

        .terms-list li {
            margin-bottom: 2px;
        }

        .conforme-box {
            border: 1px solid #000;
            padding: 6px 10px 8px 10px;
            margin-top: 10px;
            font-size: 9px;
        }

        .approval-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            font-size: 8.5px;
        }

        .approval-grid td {
            border: 1px solid #000;
            padding: 5px 8px;
            vertical-align: top;
        }

        .cob-mini {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            font-size: 8px;
        }

        .cob-mini td {
            border: 1px solid #000;
            padding: 2px 5px;
        }

        .page-break {
            page-break-before: always;
        }

        .po-page-sheet {
            min-height: 274mm;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .page-footer {
            margin-top: auto;
            padding-top: 8px;
            font-size: 8.5px;
        }
    </style>
</head>
<body>
@php
    $toBase64 = function ($path) {
        return file_exists($path) ? base64_encode(file_get_contents($path)) : null;
    };

    $philhealthLogo = $toBase64(public_path('images/philhealth-log.png'));
    $bagongLogo = $toBase64(public_path('images/bagong-pilipinas-logo.png'));
    $addressLogo = $toBase64(public_path('images/philhealth-header-address.png'));
    $footerLogo = $toBase64(public_path('images/footer-logo.png'));

    $supplier = $po->supplier;
    $awardedQuotItems = collect();
    foreach ($folder->quotations as $q) {
        if ($supplier && (string) $q->supplier_id !== (string) $supplier->id) {
            continue;
        }
        foreach ($q->items as $qi) {
            if ($qi->is_awarded) {
                $awardedQuotItems->put((string) $qi->pr_item_id, $qi);
            }
        }
    }

    $itemsForOrder = !empty($po->items_json)
        ? collect($po->items_json)->map(fn ($row) => (object) $row)->values()
        : ($awardedQuotItems->isNotEmpty()
            ? $folder->prItems->filter(fn ($prItem) => $awardedQuotItems->has((string) $prItem->id))->values()
            : $folder->prItems);

    $officeName = $folder->office?->acronym ?: ($folder->office?->name ?: ($folder->requesting_unit ?: 'PRO X'));
    $deliveryPeriod = $po->delivery_period ?: ($folder->aoc_delivery_period ?: '15 Working days');
    $termOfPayment = $po->term_of_payment ?: ($folder->aoc_terms_of_payment ?: '30 days');
    $modeLabel = $po->mode_of_procurement ?: 'Small value Procurement - Sec 53.9';

    $msdHeadId = \App\Models\SignatoryRegistry::getActiveSignatoryFor('MSD_HEAD');
    $msdHead = $msdHeadId ? \App\Models\Employee::find($msdHeadId) : null;

    $budgetOfficerId = $folder->budget_signed_by_id ?: \App\Models\SignatoryRegistry::getActiveSignatoryFor('BUDGET_OFFICER');
    $budgetOfficer = $budgetOfficerId ? \App\Models\Employee::find($budgetOfficerId) : null;

    $rvpId = \App\Models\SignatoryRegistry::getActiveSignatoryFor('RVP');
    $rvpEmp = $rvpId ? \App\Models\Employee::find($rvpId) : $folder->approvedBy;

    $securityCode = \App\Services\BarcodeService::securityCodeFor($folder);
    $securityBarcodeSvg = \App\Services\BarcodeService::renderCode128Svg($securityCode, 1, 18);

    $termsAll = [
        1 => 'The Supplier holds PHIC free and harmless from any claims, obligation or liability that may be caused to any third party that may be injured or harmed due to the willful, unlawful or negligent act or omission of the Supplier or any of its personnel or representative, without prejudice to any other legal action that PHIC may have against the Supplier for, in relation to the implementation of the Contract.',
        2 => 'The agency shall impose a penalty in an amount equivalent to 1/10 of one (1%) percent of the total value of undelivered goods/services for each day of the delay as liquidated damages.',
        3 => 'If the date of receipt of the Purchase Order (P.O.) by the dealer is not indicated, it shall be deemed received on the day it was acknowledged to have been received by a representative either through fax or e-mail.',
        4 => 'Delivery of the above item(s) shall be made within the prescribed schedule dates. Suppliers are advised to inform the General Services Unit least two (2) days before the delivery. All item(s) delivered shall be accepted by the General Services Unit (GSU) at Ground Floor Gateway Tower 2, Limketkai Center, C.M. Recto Ave., Cagayan de Oro City.',
        5 => 'Delivery Receipt and Sales Invoice shall be required for one-time complete delivery of the goods.',
        6 => 'Defective, incompatible or non-compliant goods as to specification when quoted shall be rejected and returned at the time of delivery with provision for a back-up unit in case of repair.',
        7 => 'The contracting parties undertake to comply with Office Order No. 0018-2015 entitled (Reiteration of PhilHealth No Gift Policy (Revision 1)) which is deemed incorporated into this Contract. No PhilHealth personnel shall solicit, demand, or accept, directly or indirectly, any gift from any person, group or association, or juridical entity, whether from the public or private sector, at anytime, on or off the work premises where such gift is given in the course of official duties or which in connection with any transaction which may affect the functions of their office or influence the actions of directors or employees, or create the appearance of a conflict of interest.',
        8 => 'In all cases, the request for extension should be submitted before the lapse of the original delivery date. The maximum allowable extension shall not be longer than the initial delivery period as stated in the original contract.',
        9 => 'In case of mistake on the part of the Supplier in quoting the unit price of an item/s subject of the contract, the Supplier shall shoulder the loss resulting therefrom and the delivery must still push through on the scheduled date. PhilHealth is not liable for the fault / mistake / negligence of the Supplier.',
        10 => 'Payment shall be processed upon receipt of the Billing Statement/Charge Invoice upon Clearance of the PRO X Inspection Committee following the terms of payment as stated above.',
        11 => 'Payment shall be released within the Term of Payment as stated above.',
        12 => 'Any legal action, suit or proceeding arising out of or relating to the Contract shall be submitted to arbitration in the Philippines according to the provisions of R.A. 876, otherwise known as the "Arbitration Law" and R.A. 9285, otherwise known as the "Alternative Dispute Resolution Act of 2004".',
        13 => 'Whenever necessary to promote arbitration or to seek judicial relief, PHIC and the Supplier agree that any legal action, suit or proceeding arising out of or relating to the Contract may be instituted in any competent court in Cagayan de Oro City, to the exclusion of other courts of equal jurisdiction.',
        14 => "Attorney's Fees - In the event that PHIC is compelled to commence arbitration or to seek judicial relief to enforce the provisions of the Contract, it shall be entitled to attorney's fees and liquidated damages equivalent to ten percent (10%) and fifteen (15%), respectively, of the contract price or the amount claimed in the arbitration or judicial action, whichever is higher, aside from the cost of arbitration or litigation, whichever is applicable, and other expenses incidental thereto.",
        15 => 'EFFECTIVITY CLAUSE. This agreement shall take effect upon signing hereof by the Parties and the Supplier shall commence performance of its obligations upon the acceptance of PHIC Purchase Order.',
    ];

    $page1Terms = $isJo ? range(1, 5) : range(1, 11);
    $page2Terms = $isJo ? range(6, 15) : range(12, 15);
@endphp

@foreach ([1, 2] as $pageNum)
    <div class="po-page-sheet {{ $pageNum === 2 ? 'page-break' : '' }}">
    <div>

    {{-- Official Letterhead --}}
    <table class="header-table">
        <tr>
            <td style="width: 36%;">
                @if ($philhealthLogo)
                    <img src="data:image/png;base64,{{ $philhealthLogo }}" class="logo-philhealth" alt="PhilHealth Logo">
                @endif
            </td>
            <td style="width: 24%; text-align: center;">
                @if ($bagongLogo)
                    <img src="data:image/png;base64,{{ $bagongLogo }}" class="logo-pilipinas" alt="Bagong Pilipinas">
                @endif
            </td>
            <td style="width: 40%; text-align: left;">
                <span class="vline"></span>
                @if ($addressLogo)
                    <img src="data:image/png;base64,{{ $addressLogo }}" class="logo-address" alt="PhilHealth PRO X Address">
                @endif
            </td>
        </tr>
    </table>

    <div class="doc-heading">{{ $docTitle }}</div>
    @if ($isJo)
        <div class="doc-subtitle">(Non-Inventoriable Items)</div>
    @endif

    <table class="meta-grid">
        <tr>
            <td style="width: 14%;">Supplier:</td>
            <td class="meta-line" style="width: 41%;">{{ $supplier?->name ?? '—' }}</td>
            <td style="width: 22%; text-align: right;">{{ $isJo ? 'Job Order No. :' : 'Purchase Order No. :' }}</td>
            <td class="meta-line" style="width: 23%;">{{ $po->po_number }}</td>
        </tr>
        <tr>
            <td>Address :</td>
            <td class="meta-line">{{ $supplier?->address ?: '—' }}</td>
            <td style="text-align: right;">Date :</td>
            <td class="meta-line">{{ ($po->po_date ?? $po->created_at ?? now())->format('m/d/Y') }}</td>
        </tr>
        <tr>
            <td>Tel. Fax No. :</td>
            <td class="meta-line">{{ $supplier?->contact_number ?: '—' }}</td>
            <td style="text-align: right;">Term of Payment :</td>
            <td class="meta-line">{{ $termOfPayment }}</td>
        </tr>
        <tr>
            <td>Supplier Registered with:</td>
            <td class="meta-line">{{ $supplier?->philgeps_number ?: '—' }}</td>
            <td style="text-align: right;">Mode of Procurement :</td>
            <td class="meta-line">{{ $modeLabel }}</td>
        </tr>
    </table>

    @if ($isJo)
        <p style="margin: 6px 0 4px 0; font-size: 9.5px;">
            Please deliver to this office within <strong style="text-decoration: underline;">{{ $deliveryPeriod }}</strong> upon approval of the following
        </p>
    @else
        <p style="margin: 6px 0 4px 0; font-size: 9.5px;">
            <strong>Gentlemen:</strong><br>
            <span style="display: inline-block; margin-left: 22px;">
                Please deliver the following article(s), product(s), supplies, or materials listed below, subject to the terms and conditions contained herein:<br>
                Please deliver to this office within <strong style="text-decoration: underline;">{{ $deliveryPeriod }}</strong> from receipt hereof the following
            </span>
        </p>
    @endif

    @if ($pageNum === 1)
        <table class="items-table">
            <thead>
                <tr>
                    <th style="width: 7%;">Item<br>No.</th>
                    <th style="width: 8%;">QTY</th>
                    <th style="width: 9%;">UNIT</th>
                    <th style="width: 48%;">{{ $isJo ? 'SERVICE DETAILS' : 'ITEM DESCRIPTION' }}</th>
                    <th style="width: 13%;">{{ $isJo ? 'UNIT PRICE' : 'UNIT COST' }}</th>
                    <th style="width: 15%;">TOTAL AMOUNT</th>
                </tr>
            </thead>
            <tbody>
                @php $grandTotal = 0.0; @endphp
                @foreach ($itemsForOrder as $idx => $item)
                    @php
                        $isJsonItem = empty($item->id) && isset($item->description);
                        if ($isJsonItem) {
                            $qty = (float) ($item->qty ?: 1);
                            $unitDesc = (string) ($item->unit ?? '');
                            $itemDesc = (string) ($item->description ?? '');
                            $unitPrice = (float) ($item->unit_price ?? 0);
                            $lineTotal = (float) ($item->total_price ?? ($qty * $unitPrice));
                        } else {
                            $awardedQi = $awardedQuotItems->get((string) $item->id);
                            $qty = (float) ($item->quantity ?: 1);
                            $unitDesc = (string) ($item->unit ?? '');
                            $itemDesc = (string) ($item->item_desc ?? '');
                            $unitPrice = $awardedQi ? (float) $awardedQi->unit_price : (float) ($item->estimated_unit_cost ?? 0);
                            $lineTotal = $awardedQi ? (float) $awardedQi->total_price : ($qty * $unitPrice);
                        }
                        $grandTotal += $lineTotal;
                    @endphp
                    <tr>
                        <td style="text-align: center;">{{ $idx + 1 }}</td>
                        <td style="text-align: center;">{{ fmod($qty, 1.0) === 0.0 ? number_format($qty, 0) : number_format($qty, 2) }}</td>
                        <td style="text-align: center;">{{ $unitDesc }}</td>
                        <td>{{ $itemDesc }}</td>
                        <td style="text-align: right;">{{ number_format($unitPrice, 2) }}</td>
                        <td style="text-align: right;">{{ number_format($lineTotal, 2) }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td></td>
                    <td></td>
                    <td></td>
                    <td style="padding-top: 6px; padding-bottom: 6px;">
                        @if ($po->purpose ?: $folder->overall_purpose)
                            <div style="font-weight: bold;">{{ $po->purpose ?: $folder->overall_purpose }}</div>
                        @endif
                        <div style="margin-top: 4px; font-weight: bold;">P.R. No.: {{ $folder->pr_number ?: $folder->tracking_number }}</div>
                        <div style="font-weight: bold;">Requesting Unit: {{ $officeName }}</div>
                    </td>
                    <td></td>
                    <td></td>
                </tr>
                <tr>
                    <td colspan="5" style="font-weight: bold;">TOTAL</td>
                    <td style="text-align: right; font-weight: bold;">{{ number_format((float) ($po->total_amount ?: $grandTotal), 2) }}</td>
                </tr>
                <tr>
                    <td colspan="3" style="font-weight: bold;">Total Amount in Words</td>
                    <td colspan="3" style="text-align: center; font-weight: bold;">{{ $po->total_in_words }}</td>
                </tr>
            </tbody>
        </table>

        <div style="margin-top: 6px;">
            <strong style="font-size: 9px;">Terms &amp; Conditions:</strong>
            <ol class="terms-list" start="1">
                @foreach ($page1Terms as $num)
                    <li>{{ $termsAll[$num] }}</li>
                @endforeach
            </ol>
        </div>
    @else
        <div style="margin-top: 8px;">
            <ol class="terms-list" start="{{ $page2Terms[0] }}">
                @foreach ($page2Terms as $num)
                    <li>{{ $termsAll[$num] }}</li>
                @endforeach
            </ol>
        </div>

        <table style="width: 100%; border-collapse: collapse; margin-top: 14px; font-size: 9.5px;">
            <tr>
                <td style="width: 52%;"></td>
                <td style="width: 48%; text-align: center;">
                    <div style="text-align: left; margin-bottom: {{ $po->msd_signed_at ? '8px' : '26px' }};">Very truly yours,</div>
                    @if ($po->msd_signed_at)
                        <div style="font-family: 'Courier New', monospace; font-size: 7.5px; color: #1e3a8a; line-height: 1.2; border: 1px dashed #1e3a8a; padding: 2px 6px; display: inline-block; margin-bottom: 4px;">
                            <strong>DIGITALLY SIGNED</strong> · {{ $po->msd_signed_at->timezone('Asia/Manila')->format('M d, Y h:i A') }}
                        </div>
                    @endif
                    <div style="font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #000; padding-bottom: 2px;">
                        {{ ($po->msdSignedBy?->fullname ?: $msdHead?->fullname) ?? 'Officer-in-Charge, Management Services Division' }}
                    </div>
                    <div style="font-size: 8.5px; margin-top: 2px;">
                        {{ ($po->msdSignedBy?->designation ?: $msdHead?->designation) ?? 'Officer-in-Charge, Management Services Division' }}
                    </div>
                </td>
            </tr>
        </table>

        <table class="approval-grid">
            <tr>
                <td style="width: 24%; font-weight: bold;">Certified Budget Available:</td>
                <td style="width: 22%; font-weight: bold;">Funds Available in the amount of:</td>
                <td style="width: 14%; font-weight: bold;">Php {{ number_format((float) $po->total_amount, 2) }}</td>
                <td rowspan="2" style="width: 40%; text-align: center;">
                    <div style="text-align: left; font-weight: bold;">APPROVED:</div>
                    @if ($po->rvp_signed_at)
                        <div style="font-family: 'Courier New', monospace; font-size: 7.5px; color: #1e3a8a; line-height: 1.2; border: 1px dashed #1e3a8a; padding: 2px 6px; display: inline-block; margin-top: 10px; margin-bottom: 4px;">
                            <strong>DIGITALLY SIGNED</strong> · {{ $po->rvp_signed_at->timezone('Asia/Manila')->format('M d, Y h:i A') }}
                        </div>
                        <div style="font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #000; padding-bottom: 2px;">
                            {{ ($po->rvpSignedBy?->fullname ?: $rvpEmp?->fullname) ?? 'Acting Regional Vice President, PRO X' }}
                        </div>
                    @else
                        <div style="margin-top: 30px; font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #000; padding-bottom: 2px;">
                            {{ $rvpEmp?->fullname ?? 'Acting Regional Vice President, PRO X' }}
                        </div>
                    @endif
                    <div style="font-size: 8px; margin-top: 2px;">
                        {{ ($po->rvpSignedBy?->designation ?: $rvpEmp?->designation) ?? 'Acting Regional Vice President, PRO X' }}<br>
                        <strong>HEAD OF THE AGENCY</strong><br>
                        or Authorized Representative
                    </div>
                </td>
            </tr>
            <tr>
                <td colspan="3" style="text-align: center; padding: 8px;">
                    @if ($po->budget_signed_at)
                        <div style="font-family: 'Courier New', monospace; font-size: 7.5px; color: #1e3a8a; line-height: 1.2; border: 1px dashed #1e3a8a; padding: 2px 6px; display: inline-block; margin-top: 6px; margin-bottom: 4px;">
                            <strong>DIGITALLY SIGNED</strong> · {{ $po->budget_signed_at->timezone('Asia/Manila')->format('M d, Y h:i A') }}
                        </div>
                        <div style="font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #000; display: inline-block; min-width: 200px; padding-bottom: 2px;">
                            {{ ($po->budgetSignedBy?->fullname ?: $budgetOfficer?->fullname) ?? 'Budget Officer' }}
                        </div>
                    @else
                        <div style="margin-top: 22px; font-weight: bold; text-transform: uppercase; border-bottom: 1px solid #000; display: inline-block; min-width: 200px; padding-bottom: 2px;">
                            {{ $budgetOfficer?->fullname ?? 'Budget Officer' }}
                        </div>
                    @endif
                    <div style="font-size: 8px; margin-top: 2px;">
                        {{ ($po->budgetSignedBy?->designation ?: $budgetOfficer?->designation) ?? 'Fiscal Examiner - A' }}
                    </div>

                    <table class="cob-mini">
                        @if ($po->obligation_number)
                            <tr>
                                <td style="width: 34%; font-weight: bold; text-align: left;">Obligation No.:</td>
                                <td style="text-align: left; font-weight: bold;">{{ $po->obligation_number }}</td>
                            </tr>
                        @endif
                        <tr>
                            <td style="width: 34%; font-weight: bold; text-align: left;">Within the COB:</td>
                            <td style="text-align: left;">{{ $po->budget_cob_year ?: ($folder->budget_cob_year ?: '') }}</td>
                        </tr>
                        <tr>
                            <td style="font-weight: bold; text-align: left;">Expense Code:</td>
                            <td style="text-align: left;">{{ $po->budget_code ?: ($folder->budget_code ?: '') }}</td>
                        </tr>
                        <tr>
                            <td style="font-weight: bold; text-align: left;">Budget:</td>
                            <td style="text-align: left;">{{ $po->budget_ppa_code ?: ($folder->budget_ppa_code ?: '') }}</td>
                        </tr>
                        <tr>
                            <td style="font-weight: bold; text-align: left;">Remarks:</td>
                            <td style="text-align: left;">{{ $po->budget_remarks ?: ($folder->budget_remarks ?: '') }}</td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    @endif

    {{-- Conforme & Page Footer --}}
    <div class="conforme-box">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="width: 62%; font-weight: bold;">CONFORME:</td>
                <td style="width: 38%; font-weight: bold;">Received copy of {{ $docShort }}</td>
            </tr>
            <tr>
                <td style="padding-top: 20px; text-align: center;">
                    <div style="border-top: 1px solid #000; width: 78%; margin: 0 auto; padding-top: 2px; font-size: 8px;">
                        Signature over Printed Name and<br>Position of Authorized Representative
                    </div>
                </td>
                <td style="padding-top: 20px; text-align: center; vertical-align: top;">
                    <div style="border-top: 1px solid #000; width: 75%; margin: 0 auto; padding-top: 2px; font-size: 8px;">
                        Date
                    </div>
                </td>
            </tr>
        </table>
    </div>

    </div>

    <div class="page-footer">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="width: 33%; text-align: left; vertical-align: bottom;">
                    @if ($footerLogo)
                        <img src="data:image/png;base64,{{ $footerLogo }}" style="height: 46px; width: auto;" alt="Accreditation Logo">
                    @endif
                </td>
                <td style="width: 34%; text-align: center; vertical-align: bottom;">Page {{ $pageNum }} of 2 pages</td>
                <td style="width: 33%; text-align: right; vertical-align: bottom;">
                    <div style="display: inline-block; text-align: center; border: 1px solid #374151; padding: 2px 5px; background: #fff;">
                        <div style="display: inline-block;">{!! $securityBarcodeSvg !!}</div>
                        <div style="font-family: 'Courier New', monospace; font-size: 6.5px; font-weight: bold; color: #111827;">{{ $securityCode }}</div>
                    </div>
                </td>
            </tr>
        </table>
    </div>
    </div>
@endforeach

</body>
</html>
