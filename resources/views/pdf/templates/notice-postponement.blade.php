<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Notice of Event Postponement / Reschedule - {{ $folder->pr_number ?: $folder->tracking_number }}</title>
    <style>
        @include('pdf.partials.gelasio-font')

        @page {
            size: A4;
            margin: 0.35in 0.5in 0.35in 0.5in;
        }

        * { box-sizing: border-box; }

        body {
            font-family: 'Gelasio', Georgia, serif;
            color: #000;
            font-size: 12px;
            line-height: 1.55;
            margin: 0;
            padding: 0;
            background: #fff;
        }

        @include('pdf.partials.official-header-footer-css')

        .letter-body {
            padding: 6px 14px 10px 14px;
        }
        .letter-date {
            font-weight: bold;
            font-size: 12px;
            text-transform: uppercase;
            margin-bottom: 18px;
        }
        .memo-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }
        .memo-table td {
            vertical-align: top;
            padding: 4px 0;
            font-size: 12px;
            line-height: 1.45;
        }
        .memo-label {
            width: 15%;
            font-weight: bold;
            letter-spacing: 0.3px;
        }
        .memo-colon {
            width: 4%;
            font-weight: bold;
            text-align: center;
        }
        .memo-value {
            width: 81%;
        }
        .memo-rule {
            border: none;
            border-top: 2px solid #000;
            margin: 8px 0 18px 0;
        }
        .prose p {
            margin: 0 0 12px 0;
            text-align: justify;
        }
        .schedule-table {
            width: 100%;
            border-collapse: collapse;
            margin: 10px 0 16px 0;
            font-size: 11.5px;
        }
        .schedule-table th, .schedule-table td {
            border: 1px solid #000;
            padding: 6px 10px;
            text-align: left;
        }
        .schedule-table th {
            background: #f3f4f6;
            font-weight: bold;
            font-size: 10.5px;
            text-transform: uppercase;
        }
        .sig-two-col {
            width: 100%;
            border-collapse: collapse;
            margin-top: 22px;
        }
        .sig-two-col td {
            width: 50%;
            vertical-align: top;
            padding: 0 18px 22px 0;
        }
        .sig-label {
            font-size: 11.5px;
            margin-bottom: 28px;
        }
        .sig-name {
            font-size: 12px;
            font-weight: bold;
            text-transform: uppercase;
            line-height: 1.25;
        }
        .sig-desig {
            font-size: 11px;
            line-height: 1.3;
        }
    </style>
</head>
<body>
    @php
        $refNo = $folder->pr_number ?: $folder->tracking_number;
        $hasActiveOrders = $activeOrders && $activeOrders->isNotEmpty();
        $endorsed = $endorsedBy ?? $officeHead ?? $endUser;
        $budget = $budgetOfficer ?? ['name' => 'Budget Officer', 'designation' => 'Budget Officer, Comptrollership Unit'];
        $gsu = $gsuHead ?? ['name' => 'Head, General Services Unit', 'designation' => 'Head, General Services Unit'];
    @endphp

    @include('pdf.partials.official-header')
    @include('pdf.partials.official-footer', ['folder' => $folder])

    <table class="aim-layout-table">
        <thead>
            <tr>
                <td><div class="aim-header-space"></div></td>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <div class="letter-body">
                        <div class="letter-date">{{ strtoupper($noticeDate) }}</div>

                        <table class="memo-table">
                            <tr>
                                <td class="memo-label">FOR</td>
                                <td class="memo-colon">:</td>
                                <td class="memo-value">
                                    <strong>{{ strtoupper($gsu['name']) }}</strong><br>
                                    {{ $gsu['designation'] }}
                                </td>
                            </tr>
                            <tr>
                                <td class="memo-label">THRU</td>
                                <td class="memo-colon">:</td>
                                <td class="memo-value">
                                    <strong>{{ strtoupper($budget['name']) }}</strong><br>
                                    {{ $budget['designation'] }}
                                </td>
                            </tr>
                            <tr>
                                <td class="memo-label">SUBJECT</td>
                                <td class="memo-colon">:</td>
                                <td class="memo-value">
                                    <strong>Notice of Event Postponement / Reschedule for PR No. {{ $refNo }}</strong>
                                </td>
                            </tr>
                        </table>

                        <hr class="memo-rule">

                        <div class="prose">
                            <p>
                                Please be formally informed that the activity / event covered by <strong>Purchase Request No. {{ $refNo }}</strong>
                                ({{ $folder->overall_purpose ?: '—' }}) from <strong>{{ $endUser['office'] }}</strong>
                                @if($hasActiveOrders)
                                    under active Order(s) <strong>{{ $activeOrders->map(fn ($po) => $po->po_number . ' — ' . ($po->supplier?->name ?? 'Supplier'))->implode('; ') }}</strong>
                                @endif
                                has been postponed and rescheduled as indicated below:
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
                                        <td style="text-decoration: line-through; color: #4b5563;">{{ $oldDatesLabel }}</td>
                                        <td><strong>{{ $newDatesLabel }}</strong></td>
                                    </tr>
                                </tbody>
                            </table>

                            <p>
                                <strong>Reason for Postponement / Reschedule:</strong> {{ $reason }}
                            </p>

                            <p>
                                All items, quantities, approved budget allocations, and terms under <strong>PR No. {{ $refNo }}</strong> remain valid and unchanged.
                            </p>

                            <p>For your favorable consideration and approval.</p>
                        </div>

                        <table class="sig-two-col">
                            <tr>
                                <td>
                                    <div class="sig-label">Prepared by:</div>
                                    <div class="sig-name">{{ $endUser['name'] }}</div>
                                    <div class="sig-desig">{{ $endUser['designation'] }}</div>
                                </td>
                                <td>
                                    <div class="sig-label">Endorsed by:</div>
                                    <div class="sig-name">{{ $endorsed['name'] }}</div>
                                    <div class="sig-desig">{{ $endorsed['designation'] }}</div>
                                </td>
                            </tr>
                            <tr>
                                <td>
                                    <div class="sig-label">Noted by:</div>
                                    <div class="sig-name">{{ $budget['name'] }}</div>
                                    <div class="sig-desig">{{ $budget['designation'] }}</div>
                                </td>
                                <td>
                                    <div class="sig-label">Approved by:</div>
                                    <div class="sig-name">{{ $gsu['name'] }}</div>
                                    <div class="sig-desig">{{ $gsu['designation'] }}</div>
                                </td>
                            </tr>
                            @if($hasActiveOrders)
                                <tr>
                                    <td colspan="2" style="padding-top: 8px;">
                                        <div class="sig-label">Supplier Conforme (Acknowledged New Schedule):</div>
                                        <div class="sig-name">Authorized Supplier Representative</div>
                                        <div class="sig-desig">Signature Over Printed Name &amp; Date</div>
                                    </td>
                                </tr>
                            @endif
                        </table>
                    </div>
                </td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td><div class="aim-footer-space"></div></td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
