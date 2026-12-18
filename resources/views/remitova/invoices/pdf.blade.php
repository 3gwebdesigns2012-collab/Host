<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        @page { margin: 34px 40px; }
        body { color: #172033; font-family: DejaVu Sans, sans-serif; font-size: 11px; line-height: 1.45; }
        .top { border-bottom: 3px solid #0b1325; padding-bottom: 18px; }
        .brand { color: #0b1325; font-size: 18px; font-weight: bold; }
        .muted { color: #64748b; }
        .title { color: #0b1325; font-size: 24px; font-weight: bold; text-align: right; }
        table { border-collapse: collapse; width: 100%; }
        .layout td { vertical-align: top; width: 50%; }
        .details { margin-top: 24px; }
        .details td { padding: 3px 0; }
        .lines { margin-top: 24px; }
        .lines th { background: #f1f5f9; color: #334155; font-size: 9px; padding: 9px 7px; text-align: left; text-transform: uppercase; }
        .lines td { border-bottom: 1px solid #e2e8f0; padding: 9px 7px; }
        .right { text-align: right !important; }
        .totals { margin: 18px 0 0 auto; width: 46%; }
        .totals td { padding: 4px 2px; }
        .total-row { border-top: 2px solid #0b1325; font-size: 14px; font-weight: bold; }
        .balance { color: #047857; font-size: 13px; font-weight: bold; }
        .footer { border-top: 1px solid #e2e8f0; color: #64748b; font-size: 9px; margin-top: 38px; padding-top: 10px; }
    </style>
</head>
<body>
    <div class="top">
        <table class="layout"><tr>
            <td><div class="brand">{{ $issuerName }}</div><div class="muted">Digital services and technology</div></td>
            <td><div class="title">INVOICE</div><div class="right muted">{{ $invoice->number }}</div></td>
        </tr></table>
    </div>

    <table class="layout details"><tr>
        <td>
            <strong>Bill to</strong><br>
            {{ $invoice->client_name }}<br>
            <span class="muted">{{ $invoice->client_email }}</span>
        </td>
        <td class="right">
            <strong>Status:</strong> {{ \Illuminate\Support\Str::headline($invoice->status) }}<br>
            <strong>Issued:</strong> {{ $invoice->issued_at ?: 'Not issued' }}<br>
            <strong>Due:</strong> {{ $invoice->due_at ?: 'Not set' }}
        </td>
    </tr></table>

    <table class="lines">
        <thead><tr><th>Description</th><th class="right">Qty</th><th class="right">Unit price</th><th class="right">Amount</th></tr></thead>
        <tbody>
        @forelse($invoice->lines as $line)
            @php($line = is_array($line) ? $line : [])
            <tr>
                <td>{{ $line['description'] ?? 'Invoice item' }}</td>
                <td class="right">{{ number_format((float) ($line['quantity'] ?? 1), 2) }}</td>
                <td class="right">{{ $invoice->currency }} {{ number_format((float) ($line['unit_price'] ?? $line['amount'] ?? 0), 2) }}</td>
                <td class="right">{{ $invoice->currency }} {{ number_format((float) ($line['amount'] ?? $line['unit_price'] ?? 0), 2) }}</td>
            </tr>
        @empty
            <tr><td colspan="4" class="muted">Invoice line details were not recorded.</td></tr>
        @endforelse
        </tbody>
    </table>

    <table class="totals">
        <tr><td>Subtotal</td><td class="right">{{ $invoice->currency }} {{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
        <tr><td>Tax</td><td class="right">{{ $invoice->currency }} {{ number_format((float) $invoice->tax_total, 2) }}</td></tr>
        <tr class="total-row"><td>Total</td><td class="right">{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</td></tr>
        <tr><td>Paid</td><td class="right">{{ $invoice->currency }} {{ number_format((float) $invoice->amount_paid, 2) }}</td></tr>
        <tr class="balance"><td>Balance due</td><td class="right">{{ $invoice->currency }} {{ number_format(max(0, (float) $invoice->total - (float) $invoice->amount_paid), 2) }}</td></tr>
    </table>

    <div class="footer">This document reflects the invoice record at the time it was downloaded. Payment is confirmed only when recorded against this invoice by Remitova.</div>
</body>
</html>
