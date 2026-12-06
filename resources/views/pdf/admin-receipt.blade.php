@php
    $currency = $receipt['currency'] ?? 'NGN';
    $money = fn ($amount) => \App\Filament\Pages\GenerateReceipt::formatMoney($amount, $currency, true);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Receipt {{ $receipt['receipt_number'] }}</title>
    <style>
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            color: #111827;
            font-size: 13px;
            line-height: 1.5;
            margin: 0;
            padding: 32px;
        }
        .header {
            border-bottom: 3px solid #ff6600;
            padding-bottom: 16px;
            margin-bottom: 24px;
        }
        .brand {
            font-size: 22px;
            font-weight: bold;
            color: #ff6600;
            margin: 0;
        }
        .muted {
            color: #6b7280;
            font-size: 12px;
        }
        .meta {
            width: 100%;
            margin-bottom: 24px;
        }
        .meta td {
            vertical-align: top;
            padding: 2px 0;
        }
        .section-title {
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #6b7280;
            margin: 0 0 6px;
        }
        .box {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 14px 16px;
            margin-bottom: 20px;
        }
        table.totals {
            width: 100%;
            border-collapse: collapse;
            margin-top: 8px;
        }
        table.totals th,
        table.totals td {
            padding: 10px 12px;
            border-bottom: 1px solid #f3f4f6;
            text-align: left;
        }
        table.totals th {
            width: 45%;
            color: #4b5563;
            font-weight: 600;
        }
        table.totals td {
            text-align: right;
            font-weight: 600;
        }
        table.totals tr.total th,
        table.totals tr.total td {
            border-top: 2px solid #ff6600;
            border-bottom: none;
            font-size: 15px;
            color: #111827;
        }
        .footer {
            margin-top: 36px;
            padding-top: 14px;
            border-top: 1px solid #e5e7eb;
            color: #6b7280;
            font-size: 11px;
            text-align: center;
        }
        .badge {
            display: inline-block;
            background: #fff7ed;
            color: #c2410c;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
        }
    </style>
</head>
<body>
    <div class="header">
        <p class="brand">{{ $receipt['company_name'] }}</p>
        <p class="muted" style="margin: 4px 0 0;">Official payment receipt · {{ $currency }}</p>
        @if (($receipt['status'] ?? 'issued') === 'voided')
            <p style="margin: 10px 0 0; color: #b91c1c; font-weight: bold; font-size: 16px;">VOIDED</p>
        @endif
    </div>

    <table class="meta">
        <tr>
            <td style="width: 55%;">
                <p class="section-title">Billed to</p>
                <strong>{{ $receipt['recipient_name'] }}</strong>
            </td>
            <td style="width: 45%; text-align: right;">
                <span class="badge">{{ $receipt['receipt_number'] }}</span>
                <p class="muted" style="margin: 8px 0 0;">{{ $receipt['issued_at'] }}</p>
                <p class="muted" style="margin: 2px 0 0;">Issued by {{ $receipt['issued_by'] }}</p>
            </td>
        </tr>
    </table>

    <div class="box">
        <p class="section-title">Service provided</p>
        <p style="margin: 0; white-space: pre-wrap;">{{ $receipt['service_provided'] }}</p>
        @if (! empty($receipt['notes']))
            <p class="muted" style="margin: 12px 0 0;"><strong>Notes:</strong> {{ $receipt['notes'] }}</p>
        @endif
    </div>

    <div class="box">
        <p class="section-title">Payment summary ({{ $currency }})</p>
        <table class="totals">
            <tr>
                <th>Amount (total)</th>
                <td>{{ $money($receipt['amount']) }}</td>
            </tr>
            <tr>
                <th>Discount</th>
                <td>{{ $money($receipt['discount']) }}</td>
            </tr>
            <tr>
                <th>Net amount</th>
                <td>{{ $money($receipt['net_amount']) }}</td>
            </tr>
            <tr>
                <th>Amount paid</th>
                <td>{{ $money($receipt['amount_paid']) }}</td>
            </tr>
            <tr class="total">
                <th>Balance</th>
                <td>{{ $money($receipt['balance']) }}</td>
            </tr>
        </table>
    </div>

    <div class="footer">
        Thank you for choosing {{ $receipt['company_name'] }}. This receipt was generated electronically.
    </div>
</body>
</html>
