<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $isPoCancellation ? 'Notice of PO/JO Cancellation' : 'Request / Notice of PR Cancellation' }}</title>
    <style>
        @include('pdf.partials.gelasio-font')
        @page { margin: 18mm 18mm 22mm 18mm; }
        body {
            font-family: 'Gelasio', Georgia, serif;
            color: #111827;
            font-size: 11px;
            line-height: 1.5;
            margin: 0;
            padding: 0;
        }
        .header {
            text-align: center;
            border-bottom: 2px solid #001e40;
            padding-bottom: 10px;
            margin-bottom: 18px;
        }
        .header-sub { font-size: 9.5px; letter-spacing: 0.4px; color: #374151; }
        .header-main { font-size: 13px; font-weight: bold; color: #001e40; margin-top: 2px; }
        .doc-title {
            text-align: center;
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #991b1b;
            margin: 14px 0 16px 0;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 10.5px;
        }
        .meta-table td {
            padding: 4px 6px;
            vertical-align: top;
        }
        .meta-label {
            width: 24%;
            font-weight: bold;
            color: #374151;
        }
        .box {
            border: 1px solid #d1d5db;
            background: #f9fafb;
            padding: 10px 12px;
            margin: 12px 0 16px 0;
            border-radius: 4px;
        }
        .box-title {
            font-size: 9.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #001e40;
            margin-bottom: 4px;
        }
        .sig-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 26px;
        }
        .sig-grid td {
            width: 50%;
            vertical-align: top;
            padding: 8px 14px 18px 0;
        }
        .sig-role {
            font-size: 9.5px;
            font-weight: bold;
            text-transform: uppercase;
            color: #4b5563;
            margin-bottom: 30px;
        }
        .sig-line {
            border-top: 1px solid #111827;
            padding-top: 4px;
            width: 88%;
        }
        .sig-name {
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            color: #001e40;
        }
        .sig-desig {
            font-size: 9.5px;
            color: #374151;
        }
        .footer-fixed {
            margin-top: 28px;
            border-top: 1px solid #d1d5db;
            padding-top: 8px;
            font-size: 8.5px;
            color: #4b5563;
        }
    </style>
</head>
<body>
    @php
        $securityCode = 'TRK-' . strtoupper(substr(md5((string) $folder->id), 0, 12));
        $securityBarcodeSvg = \App\Services\BarcodeService::renderCode128Svg($securityCode, 1, 22);
        $refNo = $folder->pr_number ?: $folder->tracking_number;
    @endphp

    <div class="header">
        <div class="header-sub">Republic of the Philippines</div>
        <div class="header-main">PHILIPPINE HEALTH INSURANCE CORPORATION</div>
        <div class="header-sub">PhilHealth Regional Office X · Cagayan de Oro City</div>
    </div>

    <div class="doc-title">
        {{ $isPoCancellation ? 'NOTICE OF PURCHASE / JOB ORDER CANCELLATION' : 'REQUEST & NOTICE OF PURCHASE REQUEST CANCELLATION' }}
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Date:</td>
            <td>{{ $noticeDate }}</td>
        </tr>
        <tr>
            <td class="meta-label">TO:</td>
            <td>
                <strong>{{ $folder->approvedBy?->fullname ?? 'Approving Officer' }}</strong>
                @if($folder->approvedBy?->designation)
                    ({{ $folder->approvedBy->designation }})
                @endif
                <br>Thru: <strong>General Services Unit — Procurement Officer</strong>
            </td>
        </tr>
        <tr>
            <td class="meta-label">FROM:</td>
            <td>
                <strong>{{ $endUser['office'] }}</strong>
            </td>
        </tr>
        <tr>
            <td class="meta-label">SUBJECT:</td>
            <td>
                <strong>
                    Cancellation of {{ $isPoCancellation ? 'Order(s) ' . implode(', ', $cancelledPoNumbers) . ' / ' : '' }}Purchase Request No. {{ $refNo }}
                </strong>
            </td>
        </tr>
    </table>

    <p>
        This is to formally request and serve notice of the <strong>CANCELLATION</strong> of the procurement transaction detailed below, effective <strong>{{ $noticeDate }}</strong>:
    </p>

    <div class="box">
        <div class="box-title">Transaction Reference</div>
        <table style="width: 100%; border-collapse: collapse; font-size: 10px;">
            <tr>
                <td style="width: 28%; padding: 2px 0;"><strong>PR / Tracking No.:</strong></td>
                <td>{{ $refNo }} ({{ $folder->tracking_number }})</td>
            </tr>
            @if(!empty($cancelledPoNumbers))
                <tr>
                    <td style="padding: 2px 0;"><strong>Cancelled PO / JO No.:</strong></td>
                    <td>{{ implode(', ', $cancelledPoNumbers) }}</td>
                </tr>
            @endif
            <tr>
                <td style="padding: 2px 0;"><strong>Request Type / Category:</strong></td>
                <td>{{ $folder->request_type_label }} · {{ $folder->procurement_category ?: '—' }}</td>
            </tr>
            <tr>
                <td style="padding: 2px 0;"><strong>Purpose:</strong></td>
                <td>{{ $folder->overall_purpose ?: '—' }}</td>
            </tr>
            <tr>
                <td style="padding: 2px 0;"><strong>Total Estimated Amount:</strong></td>
                <td><strong>PHP {{ number_format($folder->total_amount, 2) }}</strong></td>
            </tr>
            @if($folder->philgeps_reference_number)
                <tr>
                    <td style="padding: 2px 0;"><strong>MPhilGEPS Post Ref.:</strong></td>
                    <td>{{ $folder->philgeps_reference_number }} <em>(For MPhilGEPS Cancellation Notice posting)</em></td>
                </tr>
            @endif
        </table>
    </div>

    <div class="box" style="background: #fef2f2; border-color: #fecaca;">
        <div class="box-title" style="color: #991b1b;">Justification / Reason for Cancellation</div>
        <div>{{ $reason }}</div>
    </div>

    <p>
        Accordingly, all reserved COB/APP budget allocations associated with this request shall be released, and this document together with all prior procurement records shall be retained in the official procurement folder for COA audit purposes.
    </p>

    {{-- Mandatory End-User & Head of Office Signatures --}}
    <table class="sig-grid">
        <tr>
            <td>
                <div class="sig-role">Requested / Prepared By (End-User):</div>
                <div class="sig-line">
                    <div class="sig-name">{{ $endUser['name'] }}</div>
                    <div class="sig-desig">{{ $endUser['designation'] }}</div>
                    <div class="sig-desig">{{ $endUser['office'] }}</div>
                </div>
            </td>
            <td>
                <div class="sig-role">Endorsed / Concurred By (Head of Office):</div>
                <div class="sig-line">
                    <div class="sig-name">{{ $officeHead['name'] }}</div>
                    <div class="sig-desig">{{ $officeHead['designation'] }}</div>
                    <div class="sig-desig">{{ $officeHead['office'] }}</div>
                </div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="sig-role">Noted By (GSU Procurement):</div>
                <div class="sig-line">
                    <div class="sig-name">Procurement Officer</div>
                    <div class="sig-desig">General Services Unit (GSU)</div>
                </div>
            </td>
            <td>
                <div class="sig-role">Approved For Cancellation By:</div>
                <div class="sig-line">
                    <div class="sig-name">{{ $folder->approvedBy?->fullname ?? 'Approving Officer' }}</div>
                    <div class="sig-desig">{{ $folder->approvedBy?->designation ?? 'Approving Authority' }}</div>
                </div>
            </td>
        </tr>
    </table>

    <div class="footer-fixed">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="vertical-align: bottom;">
                    PhilHealth AIM · Official Cancellation Notice · Generated {{ now()->format('M d, Y h:i A') }}
                </td>
                <td style="text-align: right; vertical-align: bottom;">
                    <div style="display: inline-block; text-align: center; border: 1px solid #374151; padding: 2px 5px; background: #fff;">
                        <div style="display: inline-block;">{!! $securityBarcodeSvg !!}</div>
                        <div style="font-family: 'Courier New', monospace; font-size: 7px; font-weight: bold; color: #111827;">{{ $securityCode }}</div>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
