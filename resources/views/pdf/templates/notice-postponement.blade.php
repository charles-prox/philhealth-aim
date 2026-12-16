<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Notice of Event Postponement / Reschedule</title>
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
            color: #001e40;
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
        .schedule-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0;
            font-size: 10.5px;
        }
        .schedule-table th, .schedule-table td {
            border: 1px solid #9ca3af;
            padding: 6px 8px;
            text-align: left;
        }
        .schedule-table th {
            background: #eef2ff;
            color: #001e40;
            font-size: 9.5px;
            text-transform: uppercase;
        }
        .sig-grid {
            width: 100%;
            border-collapse: collapse;
            margin-top: 24px;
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
        $hasActiveOrders = $activeOrders && $activeOrders->isNotEmpty();
    @endphp

    <div class="header">
        <div class="header-sub">Republic of the Philippines</div>
        <div class="header-main">PHILIPPINE HEALTH INSURANCE CORPORATION</div>
        <div class="header-sub">PhilHealth Regional Office X · Cagayan de Oro City</div>
    </div>

    <div class="doc-title">
        NOTICE OF EVENT POSTPONEMENT / RESCHEDULE
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Date:</td>
            <td>{{ $noticeDate }}</td>
        </tr>
        <tr>
            <td class="meta-label">TO:</td>
            <td>
                <strong>General Services Unit — Procurement Officer</strong>
                @if($hasActiveOrders)
                    <br>And Concerned Awarded Supplier(s):
                    <strong>{{ $activeOrders->map(fn ($po) => $po->supplier?->name . ' (' . $po->po_number . ')')->filter()->implode('; ') }}</strong>
                @endif
            </td>
        </tr>
        <tr>
            <td class="meta-label">FROM:</td>
            <td><strong>{{ $endUser['office'] }}</strong></td>
        </tr>
        <tr>
            <td class="meta-label">SUBJECT:</td>
            <td><strong>Reschedule / Postponement of Event Tied to PR No. {{ $refNo }}</strong></td>
        </tr>
    </table>

    <p>
        Please be informed that the scheduled event / activity covered by <strong>Purchase Request No. {{ $refNo }}</strong> ({{ $folder->overall_purpose ?: '—' }}) has been formally postponed / rescheduled as follows:
    </p>

    <table class="schedule-table">
        <thead>
            <tr>
                <th style="width: 50%;">Previous Event Date(s)</th>
                <th style="width: 50%;">New / Rescheduled Event Date(s)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td style="text-decoration: line-through; color: #6b7280;">{{ $oldDatesLabel }}</td>
                <td><strong style="color: #001e40;">{{ $newDatesLabel }}</strong></td>
            </tr>
        </tbody>
    </table>

    <div class="box">
        <div class="box-title">Reason for Postponement / Reschedule</div>
        <div>{{ $reason }}</div>
    </div>

    <p>
        All items, quantities, approved budget allocations, and procurement terms under <strong>PR No. {{ $refNo }}</strong> remain valid and unchanged unless otherwise amended in writing.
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
                <div class="sig-role">Endorsed / Approved By (Head of Office):</div>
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
            @if($hasActiveOrders)
                <td>
                    <div class="sig-role">Supplier Conforme (Acknowledged New Schedule):</div>
                    <div class="sig-line">
                        <div class="sig-name">Authorized Supplier Representative</div>
                        <div class="sig-desig">Signature Over Printed Name &amp; Date</div>
                    </div>
                </td>
            @else
                <td></td>
            @endif
        </tr>
    </table>

    <div class="footer-fixed">
        <table style="width: 100%; border-collapse: collapse;">
            <tr>
                <td style="vertical-align: bottom;">
                    PhilHealth AIM · Official Postponement Notice · Generated {{ now()->format('M d, Y h:i A') }}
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
