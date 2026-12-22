@php
    $philhealthLogo = file_exists(public_path('images/philhealth-log.png'))
        ? base64_encode(file_get_contents(public_path('images/philhealth-log.png'))) : '';

    $bagongPilipinasLogo = file_exists(public_path('images/bagong-pilipinas-logo.png'))
        ? base64_encode(file_get_contents(public_path('images/bagong-pilipinas-logo.png'))) : '';

    $philhealthAddress = file_exists(public_path('images/philhealth-header-address.png'))
        ? base64_encode(file_get_contents(public_path('images/philhealth-header-address.png'))) : '';

    $grandTotal = 0;
@endphp
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Document Transmittal - {{ $transmittal->transmittal_number }}</title>
    <style>
        @include('pdf.partials.gelasio-font')

        @page {
            size: A4 portrait;
            margin: 0.4in 0.4in 0.5in 0.4in;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Gelasio', serif;
            font-size: 10px;
            color: #111827;
            margin: 0;
            padding: 0;
            background: #fff;
        }

        .header-wrapper {
            width: 100%;
            text-align: center;
            margin-bottom: 14px;
        }

        .header-logos {
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .logo-philhealth {
            height: 46px;
            width: auto;
            display: block;
            margin-right: 48px;
        }

        .logo-pilipinas {
            height: 54px;
            width: auto;
            display: block;
        }

        .vline {
            display: block;
            width: 1.5px;
            height: 62px;
            background-color: #111827;
            margin: 0 12px;
            flex-shrink: 0;
        }

        .logo-address {
            height: 70px;
            width: auto;
            display: block;
        }

        .doc-title-bar {
            text-align: center;
            padding: 4px 0 10px 0;
            margin-bottom: 10px;
        }

        .doc-title {
            font-size: 15px;
            font-weight: bold;
            letter-spacing: 1.4px;
            color: #001e40;
            text-transform: uppercase;
        }

        .doc-subtitle {
            font-size: 9.5px;
            color: #374151;
            margin-top: 3px;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 9.5px;
        }

        .meta-table td {
            border: 1px solid #9ca3af;
            padding: 5px 7px;
            vertical-align: top;
        }

        .meta-label {
            font-weight: bold;
            color: #001e40;
            background-color: #f3f4f6;
            width: 18%;
            text-transform: uppercase;
            font-size: 8.2px;
            letter-spacing: 0.3px;
        }

        .meta-val {
            width: 32%;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 8.8px;
        }

        .items-table th {
            background-color: #001e40;
            color: #ffffff;
            border: 1px solid #001e40;
            padding: 6px 5px;
            text-align: left;
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }

        .items-table td {
            border: 1px solid #9ca3af;
            padding: 5px 5px;
            vertical-align: top;
        }

        .items-table tbody tr:nth-child(even) {
            background-color: #f9fafb;
        }

        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .font-bold { font-weight: bold; }
        .font-mono { font-family: 'Gelasio', serif; }
        .muted { color: #4b5563; font-size: 8px; }

        .total-row td {
            background-color: #eef2ff !important;
            font-weight: bold;
            color: #001e40;
            border-top: 2px solid #001e40;
            font-size: 9.5px;
        }

        .notice-box {
            border: 1.5px solid #001e40;
            background-color: #f0f4ff;
            padding: 7px 10px;
            margin-top: 8px;
            margin-bottom: 12px;
            font-size: 8.5px;
            color: #001e40;
            line-height: 1.4;
            page-break-inside: avoid;
        }

        .sig-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            page-break-inside: avoid;
        }

        .sig-table td {
            width: 50%;
            border: 1px solid #9ca3af;
            padding: 10px 14px 12px 14px;
            vertical-align: top;
        }

        .sig-heading {
            font-size: 8.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #001e40;
            margin-bottom: 8px;
            border-bottom: 1px solid #e5e7eb;
            padding-bottom: 4px;
        }

        .sig-line {
            border-bottom: 1px solid #111827;
            height: 36px;
            margin: 0 auto 5px auto;
            width: 90%;
        }

        .sig-name {
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
            color: #111827;
            text-align: center;
        }

        .sig-sub {
            font-size: 8px;
            color: #4b5563;
            text-align: center;
            margin-top: 2px;
        }

        .sig-meta {
            font-size: 8px;
            color: #374151;
            margin-top: 10px;
        }

        .footer-fixed {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 7.5px;
            color: #6b7280;
            border-top: 1px solid #e5e7eb;
            padding-top: 4px;
        }
    </style>
</head>

<body>
    <div class="header-wrapper">
        <div class="header-logos">
            @if($philhealthLogo)
                <img src="data:image/png;base64,{{ $philhealthLogo }}" class="logo-philhealth" alt="PhilHealth">
            @endif

            @if($bagongPilipinasLogo)
                <img src="data:image/png;base64,{{ $bagongPilipinasLogo }}" class="logo-pilipinas" alt="Bagong Pilipinas">
            @endif

            <span class="vline"></span>

            @if($philhealthAddress)
                <img src="data:image/png;base64,{{ $philhealthAddress }}" class="logo-address" alt="PhilHealth Regional Office X">
            @endif
        </div>
    </div>

    <div class="doc-title-bar">
        <div class="doc-title">Document Transmittal Slip</div>
    </div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Transmittal No.</td>
            <td class="meta-val font-bold font-mono" style="font-size: 11px; color: #001e40;">{{ $transmittal->transmittal_number }}</td>
            <td class="meta-label">Date Forwarded</td>
            <td class="meta-val">{{ $transmittal->forwarded_at?->format('F d, Y · h:i A') ?? '—' }}</td>
        </tr>
        <tr>
            <td class="meta-label">From</td>
            <td class="meta-val font-bold">{{ $transmittal->from_office }}</td>
            <td class="meta-label">To</td>
            <td class="meta-val">
                @if($transmittal->toEmployee)
                    <div class="font-bold">{{ $transmittal->toEmployee->fullname }}</div>
                    @if($transmittal->toEmployee->designation || $transmittal->toEmployee->office_division)
                        <div class="muted">{{ $transmittal->toEmployee->designation ?: $transmittal->toEmployee->office_division }}</div>
                    @endif
                @elseif(preg_match('/^(.+?)\s*\((.+)\)$/', (string) $transmittal->to_office, $toMatches))
                    <div class="font-bold">{{ trim($toMatches[1]) }}</div>
                    <div class="muted">{{ trim($toMatches[2]) }}</div>
                @else
                    <div class="font-bold">{{ $transmittal->to_office }}</div>
                @endif
            </td>
        </tr>
        <tr>
            <td class="meta-label">Documents</td>
            <td class="meta-val">{{ $transmittal->items->count() }} {{ \Illuminate\Support\Str::plural('Document', $transmittal->items->count()) }}</td>
            <td class="meta-label">System Status</td>
            <td class="meta-val">
                @if($transmittal->received_at)
                    <strong>RECEIVED</strong> — {{ $transmittal->received_at->format('M d, Y · h:i A') }}
                @else
                    <strong>IN TRANSIT / PENDING RECEIPT</strong>
                @endif
            </td>
        </tr>
        @if($transmittal->remarks)
            <tr>
                <td class="meta-label">Remarks</td>
                <td colspan="3">{{ $transmittal->remarks }}</td>
            </tr>
        @endif
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 5%;" class="text-center">#</th>
                <th style="width: 19%;">Document No. &amp; Type</th>
                <th style="width: 17%;">Requesting Office</th>
                <th style="width: 30%;">Purpose / Particulars</th>
                <th style="width: 13%;">Attachments</th>
                <th style="width: 16%;" class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            @forelse($transmittal->items as $idx => $item)
                @php
                    $folder = $item->folder;
                    $po = $item->purchaseOrder;
                    $docType = $item->resolved_document_type;
                    $docRef = $item->document_reference;
                    $itemTotal = $item->document_amount;
                    $grandTotal += $itemTotal;
                    $attachmentCount = $folder?->attachments->count() ?? 0;
                    $supportingCount = $folder ? $folder->attachments->filter(fn ($a) => !str_starts_with((string) $a->attachment_type, 'SYSTEM_'))->count() : 0;
                @endphp
                <tr>
                    <td class="text-center font-bold">{{ $idx + 1 }}</td>
                    <td>
                        <div class="font-bold font-mono" style="color: #001e40;">[{{ $docType }}] {{ $docRef }}</div>
                        @if($po)
                            <div class="muted font-mono">PR: {{ $folder?->pr_number ?: $folder?->tracking_number ?: '—' }}</div>
                        @elseif($docType === 'AOC')
                            <div class="muted font-mono">PR: {{ $folder?->pr_number ?: $folder?->tracking_number ?: '—' }}</div>
                        @elseif($folder?->tracking_number)
                            <div class="muted font-mono">{{ $folder->tracking_number }}</div>
                        @endif
                    </td>
                    <td>
                        <div class="font-bold">{{ $folder?->office?->acronym ?? $folder?->requesting_unit ?? '—' }}</div>
                        @if($folder?->requestedBy)
                            <div class="muted">{{ $folder->requestedBy->fullname }}</div>
                        @endif
                        @if($folder && !empty($folder->resolved_event_dates))
                            <div class="muted">Event: {{ $folder->formatted_event_dates }}</div>
                        @endif
                    </td>
                    <td>
                        @if($po && $po->supplier)
                            <div class="font-bold" style="color: #001e40;">{{ $po->supplier->name }}</div>
                        @endif
                        <div>{{ \Illuminate\Support\Str::limit(($po?->purpose ?: $folder?->overall_purpose) ?: '—', 140) }}</div>
                        <div class="muted" style="margin-top: 2px;">
                            <strong>{{ $folder?->request_type_label ?? 'Standard' }}</strong> · {{ $folder?->procurement_category ?: 'Standard' }}
                            @if($po && $po->obligation_number)
                                · Ob: {{ $po->obligation_number }}
                            @elseif($folder)
                                · {{ $folder->prItems->count() }} {{ \Illuminate\Support\Str::plural('item', $folder->prItems->count()) }}
                            @endif
                        </div>
                    </td>
                    <td>
                        <div><strong>{{ $attachmentCount }}</strong> files</div>
                        <div class="muted">{{ $supportingCount }} supporting</div>
                        @if($folder?->cu_stamped_at)
                            <div class="muted" style="color: #0f766e; font-weight: bold;">CU Stamped</div>
                        @endif
                    </td>
                    <td class="text-right font-bold font-mono">
                        ₱{{ number_format($itemTotal, 2) }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center" style="padding: 16px;">No documents listed on this transmittal.</td>
                </tr>
            @endforelse
            <tr class="total-row">
                <td colspan="5" class="text-right">
                    TOTAL ({{ $transmittal->items->count() }} {{ \Illuminate\Support\Str::plural('DOCUMENT', $transmittal->items->count()) }}):
                </td>
                <td class="text-right font-mono">₱{{ number_format($grandTotal, 2) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="notice-box">
        <strong>IMPORTANT — PRINT TWO (2) COPIES:</strong>
        Please print <strong>two (2) copies</strong> of this Transmittal Slip. Upon delivery of the physical documents, the person receiving the documents must write their name, sign <strong>both copies</strong>, and ensure the officer confirms receipt on the Transmittals page — <strong>Copy 1 for the Receiving Office/Officer</strong> (attached with the documents) and <strong>Copy 2 for the Forwarding Officer</strong>.
    </div>

    <table class="sig-table">
        <tr>
            <td>
                <div class="sig-heading">Forwarded By</div>
                <div class="sig-line"></div>
                <div class="sig-name">{{ $transmittal->forwardedBy?->fullname ?? 'Authorized Officer' }}</div>
                <div class="sig-sub">{{ $transmittal->forwardedBy?->designation ?? $transmittal->from_office }}</div>
                <div class="sig-meta">Date &amp; Time Forwarded: {{ $transmittal->forwarded_at?->format('M d, Y · h:i A') ?? '________________' }}</div>
            </td>
            <td>
                <div class="sig-heading">Received By</div>
                <div class="sig-line"></div>
                <div class="sig-sub" style="font-weight: bold; color: #111827;">Signature Over Printed Name</div>
                <div class="sig-meta">Date &amp; Time Received: __________________________</div>
            </td>
        </tr>
    </table>

    <div class="footer-fixed">
        PhilHealth AIM — Document Transmittal · {{ $transmittal->transmittal_number }} · Generated {{ now()->format('F d, Y h:i A') }}
    </div>
</body>

</html>
