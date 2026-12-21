<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>INSPECTION AND ACCEPTANCE REPORT - {{ $iar->iar_number }}</title>
    <style>
        @include('pdf.partials.gelasio-font')

        @page {
            size: A4 portrait;
            margin: 0.35in 0.45in 0.35in 0.45in;
        }

        * { box-sizing: border-box; }

        body {
            font-family: 'Gelasio', Georgia, serif;
            font-size: 9.5px;
            line-height: 1.3;
            color: #000;
            margin: 0;
            padding: 0;
            background: #fff;
        }

        @include('pdf.partials.official-header-footer-css')

        .iar-title {
            text-align: center;
            font-weight: bold;
            font-size: 11.5px;
            letter-spacing: 0.4px;
            margin: 4px 0 10px 0;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
            font-size: 9.5px;
        }
        .meta-table td {
            padding: 3px 3px 2px 3px;
            vertical-align: bottom;
        }
        .meta-label {
            white-space: nowrap;
            width: 14%;
        }
        .meta-val {
            border-bottom: 1px solid #000;
            font-weight: bold;
            padding-left: 4px;
            width: 46%;
        }
        .meta-gap {
            width: 3%;
        }
        .meta-rlabel {
            white-space: nowrap;
            width: 11%;
            text-align: right;
            padding-right: 4px;
        }
        .meta-rval {
            border-bottom: 1px solid #000;
            font-weight: bold;
            padding-left: 4px;
            width: 26%;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
            margin-bottom: 12px;
            font-size: 8.8px;
        }
        .items-table th,
        .items-table td {
            border: 1px solid #000;
            padding: 4px 4px;
            vertical-align: middle;
        }
        .items-table th {
            background: #e5e7eb;
            font-weight: bold;
            text-align: center;
            font-size: 8.5px;
            line-height: 1.2;
        }
        .items-table td.center { text-align: center; }
        .items-table td.right { text-align: right; }
        .items-table tr.closing-row td {
            text-align: center;
            font-weight: bold;
            letter-spacing: 0.4px;
        }

        .section-heading {
            font-weight: bold;
            font-size: 9.5px;
            text-transform: uppercase;
            margin-bottom: 6px;
        }

        .sign-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 4px;
            page-break-inside: avoid;
        }
        .sign-grid > tbody > tr > td {
            vertical-align: top;
            padding: 0;
        }
        .inspect-col {
            width: 58%;
            padding-right: 16px !important;
        }
        .accept-col {
            width: 42%;
            padding-left: 10px !important;
        }

        .check-line {
            margin: 4px 0 12px 0;
            font-size: 9.2px;
        }
        .chk-box {
            display: inline-block;
            font-weight: bold;
            margin-right: 4px;
        }

        .members-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
        }
        .members-table td {
            text-align: center;
            vertical-align: top;
            padding: 0 6px 18px 6px;
        }
        .sig-name {
            font-weight: bold;
            font-size: 9.2px;
            text-transform: uppercase;
            border-bottom: 1px solid #000;
            padding: 0 8px 1px 8px;
            display: inline-block;
            min-width: 150px;
        }
        .sig-role {
            font-size: 8.8px;
            margin-top: 2px;
        }

        .field-line-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
            font-size: 9px;
        }
        .field-line-table td {
            padding: 4px 2px 2px 0;
            vertical-align: bottom;
        }
        .line-blank {
            border-bottom: 1px solid #000;
            width: 100%;
            height: 14px;
        }

        .dashed-divider {
            border-top: 1.2px dashed #000;
            margin: 14px 0 8px 0;
        }

        .end-user-block {
            page-break-inside: avoid;
            font-size: 9.2px;
        }
        .end-user-sig-line {
            width: 46%;
            border-top: 1px solid #000;
            text-align: center;
            font-size: 8.5px;
            padding-top: 2px;
            margin-top: 28px;
            margin-bottom: 6px;
        }
        .rating-legend {
            margin-top: 8px;
            font-size: 8.8px;
        }
        .rating-legend span {
            margin-right: 12px;
        }
    </style>
</head>
<body>
    @include('pdf.partials.official-header')
    @include('pdf.partials.official-footer')

    <table class="aim-page-shell">
        <thead>
            <tr><td class="aim-header-spacer"></td></tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <div class="iar-title">INSPECTION AND ACCEPTANCE REPORT</div>

                    @php
                        $supplierName = $po->supplier?->name ?? '—';
                        $poDate = $po->created_at ? $po->created_at->timezone('Asia/Manila')->format('m/d/Y') : '';
                        $iarDate = $iar->iar_date ? $iar->iar_date->format('m/d/Y') : now('Asia/Manila')->format('m/d/Y');
                        $drDate = $iar->dr_date ? $iar->dr_date->format('m/d/Y') : '';
                        $siDate = $iar->si_date ? $iar->si_date->format('m/d/Y') : '';
                        $prDate = $folder->pr_date ? $folder->pr_date->format('m/d/Y') : ($folder->created_at?->timezone('Asia/Manila')->format('m/d/Y') ?? '');
                        $requestingOffice = $folder->office?->acronym ?: ($folder->office?->name ?: ($folder->requesting_unit ?? '—'));

                        $memberList = collect($members ?? [])->values();
                        $topMembers = $memberList->take(2);
                        $extraMembers = $memberList->slice(2)->values();

                        $isComplete = strtoupper((string) ($iar->acceptance_type ?? 'COMPLETE')) === 'COMPLETE';
                    @endphp

                    <table class="meta-table">
                        <tr>
                            <td class="meta-label">Supplier:</td>
                            <td class="meta-val">{{ strtoupper($supplierName) }}</td>
                            <td class="meta-gap"></td>
                            <td class="meta-rlabel">IAR No. :</td>
                            <td class="meta-rval">{{ $iar->iar_number }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label"></td>
                            <td></td>
                            <td class="meta-gap"></td>
                            <td class="meta-rlabel">IAR Date :</td>
                            <td class="meta-rval">{{ $iarDate }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">Contract No.:</td>
                            <td class="meta-val">{{ $po->po_number }}</td>
                            <td class="meta-gap"></td>
                            <td class="meta-rlabel">Date :</td>
                            <td class="meta-rval">{{ $poDate }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">D.R. No. :</td>
                            <td class="meta-val">{{ $iar->dr_number ?? '' }}</td>
                            <td class="meta-gap"></td>
                            <td class="meta-rlabel">Date :</td>
                            <td class="meta-rval">{{ $drDate }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">S.I. No. :</td>
                            <td class="meta-val">{{ $iar->si_number ?? '' }}</td>
                            <td class="meta-gap"></td>
                            <td class="meta-rlabel">Date :</td>
                            <td class="meta-rval">{{ $siDate }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label">P.R. No. :</td>
                            <td class="meta-val">{{ $folder->pr_number ?? $folder->tracking_number }}</td>
                            <td class="meta-gap"></td>
                            <td class="meta-rlabel">Date :</td>
                            <td class="meta-rval">{{ $prDate }}</td>
                        </tr>
                        <tr>
                            <td class="meta-label" style="padding-top: 8px;">Requesting Office :</td>
                            <td class="meta-val" style="padding-top: 8px; width: 30%;">{{ $requestingOffice }}</td>
                            <td colspan="3"></td>
                        </tr>
                    </table>

                    <table class="items-table">
                        <thead>
                            <tr>
                                <th style="width: 6%;">Stock<br>No.</th>
                                <th style="width: 6%;">Item<br>Type</th>
                                <th style="width: 7%;">Unit</th>
                                <th style="width: 6%;">Class<br>Code</th>
                                <th style="width: 6%;">Major<br>Code</th>
                                <th style="width: 6%;">Minor<br>Code</th>
                                <th style="width: 39%;">DESCRIPTION</th>
                                <th style="width: 14%;">DETAILS</th>
                                <th style="width: 10%;">QTY</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($items as $index => $item)
                                @php
                                    $prItem = is_array($item) ? ($item['pr_item'] ?? null) : $item;
                                    $desc = $prItem?->item_description_override
                                        ?? $prItem?->appLineItem?->item_description
                                        ?? ($item['description'] ?? '—');
                                    $unit = $prItem?->unit ?? ($item['unit'] ?? '');
                                    $qty = $prItem?->total_qty ?? ($item['qty'] ?? '');
                                    $details = $prItem?->specifications ?? '';
                                @endphp
                                <tr>
                                    <td class="center">{{ $index + 1 }}</td>
                                    <td class="center"></td>
                                    <td class="center">{{ $unit }}</td>
                                    <td class="center"></td>
                                    <td class="center"></td>
                                    <td class="center"></td>
                                    <td>{{ $desc }}</td>
                                    <td>{{ $details }}</td>
                                    <td class="center">{{ is_numeric($qty) ? (floor((float)$qty) == (float)$qty ? number_format((float)$qty, 0) : number_format((float)$qty, 2)) : $qty }}</td>
                                </tr>
                            @endforeach
                            <tr class="closing-row">
                                <td>XX</td>
                                <td>XXX</td>
                                <td>XXX</td>
                                <td>XXX</td>
                                <td>XXXX</td>
                                <td>XXX</td>
                                <td>XXXX</td>
                                <td>XXXX</td>
                                <td>XXXXX</td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="section-heading">INSPECTION:</div>

                    <table class="sign-grid">
                        <tbody>
                            <tr>
                                {{-- LEFT COLUMN: INSPECTOR --}}
                                <td class="inspect-col">
                                    <div style="font-weight: bold; font-size: 9.5px; margin-bottom: 4px;">INSPECTOR</div>
                                    <div class="check-line">
                                        <span class="chk-box">({{ $iar->inspection_verified ? ' ✓ ' : '   ' }})</span>
                                        Inspected, verified and found in order as to quantity and specification
                                    </div>

                                    <table class="members-table">
                                        @if($topMembers->isNotEmpty())
                                            <tr>
                                                @foreach($topMembers as $member)
                                                    <td style="width: 50%;">
                                                        <div class="sig-name">{{ strtoupper($member->fullname) }}</div>
                                                        <div class="sig-role">Member - Inspection Comm.</div>
                                                    </td>
                                                @endforeach
                                                @if($topMembers->count() === 1)
                                                    <td style="width: 50%;"></td>
                                                @endif
                                            </tr>
                                        @endif

                                        @foreach($extraMembers as $member)
                                            <tr>
                                                <td colspan="2">
                                                    <div class="sig-name" style="min-width: 210px;">{{ strtoupper($member->fullname) }}</div>
                                                    <div class="sig-role">Member - Inspection Committee</div>
                                                </td>
                                            </tr>
                                        @endforeach

                                        <tr>
                                            <td colspan="2" style="padding-bottom: 8px;">
                                                <div class="sig-name" style="min-width: 210px;">{{ strtoupper($chairman?->fullname ?? '___________________________') }}</div>
                                                <div class="sig-role">Chairman - Inspection Committee</div>
                                            </td>
                                        </tr>
                                    </table>

                                    <table class="field-line-table">
                                        <tr>
                                            <td style="width: 14%;">Date:</td>
                                            <td class="line-blank">{{ $iar->inspection_date?->format('m/d/Y') ?? '' }}</td>
                                        </tr>
                                        <tr>
                                            <td>Remarks:</td>
                                            <td class="line-blank">{{ $iar->inspection_remarks ?? '' }}</td>
                                        </tr>
                                    </table>
                                </td>

                                {{-- RIGHT COLUMN: ACCEPTANCE --}}
                                <td class="accept-col">
                                    <div style="font-weight: bold; font-size: 9.5px; margin-bottom: 4px;">ACCEPTANCE</div>
                                    <div style="margin: 4px 0 3px 0; font-size: 9.2px;">
                                        <span class="chk-box">({{ $isComplete ? ' ✓ ' : '   ' }})</span> Complete
                                    </div>
                                    <div style="margin: 0 0 24px 0; font-size: 9.2px;">
                                        <span class="chk-box">({{ !$isComplete ? ' ✓ ' : '   ' }})</span> Partial (specify quantity){{ !$isComplete && $iar->partial_remarks ? ': ' . $iar->partial_remarks : '' }}
                                    </div>

                                    <div style="text-align: center; margin: 18px 0 22px 0;">
                                        <div class="sig-name" style="min-width: 195px;">{{ strtoupper($supplyOfficer?->fullname ?? '___________________________') }}</div>
                                        <div class="sig-role">Supply Officer</div>
                                    </div>

                                    <table class="field-line-table">
                                        <tr>
                                            <td style="width: 22%;">Date:</td>
                                            <td class="line-blank">{{ $iar->acceptance_date?->format('m/d/Y') ?? '' }}</td>
                                        </tr>
                                        <tr>
                                            <td>Remarks:</td>
                                            <td class="line-blank">{{ $iar->acceptance_remarks ?? '' }}</td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    <div class="dashed-divider"></div>

                    <div class="end-user-block">
                        <div style="font-weight: bold; font-size: 9.5px; margin-bottom: 3px;">END-USER:</div>
                        <div>
                            <span class="chk-box">({{ $iar->end_user_complied ? ' ✓ ' : '   ' }})</span>
                            Complied with approved technical specifications/scope of works
                        </div>

                        <div class="end-user-sig-line">
                            SIGNATURE OVER PRINTED NAME
                        </div>

                        <table class="field-line-table" style="width: 48%;">
                            <tr>
                                <td style="width: 18%;">Date:</td>
                                <td class="line-blank">{{ $iar->end_user_date?->format('m/d/Y') ?? '' }}</td>
                            </tr>
                            <tr>
                                <td>Remarks:</td>
                                <td class="line-blank">{{ $iar->end_user_remarks ?? '' }}</td>
                            </tr>
                        </table>

                        <div class="rating-legend">
                            <span>1-Unsatisfactory</span>
                            <span>2-Satisfactory</span>
                            <span>3-Very Satisfactory</span>
                            <span>4. Outstanding</span>
                        </div>
                        <div style="margin-top: 4px; font-size: 9px;">
                            Rating on Quality of Goods Received:
                            <span style="display: inline-block; border-bottom: 1px solid #000; min-width: 140px; padding-left: 6px; font-weight: bold;">
                                {{ $iar->quality_rating ? $iar->quality_rating : '' }}
                            </span>
                        </div>
                    </div>
                </td>
            </tr>
        </tbody>
        <tfoot>
            <tr><td class="aim-footer-spacer"></td></tr>
        </tfoot>
    </table>
</body>
</html>
