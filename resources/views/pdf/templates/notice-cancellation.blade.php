<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $isPoCancellation ? 'Notice of PO/JO Cancellation' : 'Request for Cancellation of Purchase Request' }}</title>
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
        .ref-list {
            margin: 8px 0 14px 18px;
            padding: 0;
            font-size: 11.5px;
        }
        .ref-list li {
            margin-bottom: 3px;
        }
        .sig-stack {
            margin-top: 22px;
        }
        .sig-block {
            margin-bottom: 20px;
            page-break-inside: avoid;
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
    </style>
</head>
<body>
    @php
        $refNo = $folder->pr_number ?: $folder->tracking_number;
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
                                    <strong>
                                        {{ $isPoCancellation
                                            ? 'Request for Cancellation of Order(s) ' . implode(', ', $cancelledPoNumbers) . ' / PR No. ' . $refNo
                                            : 'Request for Cancellation of Purchase Request No. ' . $refNo }}
                                    </strong>
                                </td>
                            </tr>
                        </table>

                        <hr class="memo-rule">

                        <div class="prose">
                            <p>
                                Respectfully requesting the formal <strong>cancellation</strong> of
                                {{ $isPoCancellation ? 'Purchase / Job Order No. ' . implode(', ', $cancelledPoNumbers) . ' under ' : '' }}<strong>Purchase Request No. {{ $refNo }}</strong>
                                ({{ $folder->overall_purpose ?: '—' }}) from <strong>{{ $endUser['office'] }}</strong>, with a total estimated amount of
                                <strong>PHP {{ number_format($folder->total_amount, 2) }}</strong>.
                            </p>

                            <p>
                                <strong>Reason / Justification:</strong> {{ $reason }}
                            </p>

                            <ul class="ref-list">
                                <li><strong>PR / Tracking No.:</strong> {{ $refNo }} ({{ $folder->tracking_number }})</li>
                                @if(!empty($cancelledPoNumbers))
                                    <li><strong>Cancelled PO / JO No.:</strong> {{ implode(', ', $cancelledPoNumbers) }}</li>
                                @endif
                                <li><strong>Request Type / Category:</strong> {{ $folder->request_type_label }} — {{ $folder->procurement_category ?: '—' }}</li>
                                @if($folder->philgeps_reference_number)
                                    <li><strong>MPhilGEPS Posting Ref. No.:</strong> {{ $folder->philgeps_reference_number }} (for MPhilGEPS cancellation notice)</li>
                                @endif
                            </ul>

                            <p>
                                In view of the foregoing, it is respectfully requested that all reserved COB/APP budget allocations for this request be released accordingly, while retaining this notice and all prior procurement records in the official folder for audit purposes.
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
