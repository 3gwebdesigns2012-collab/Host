{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Payment Receipt — {{ $tx->reference }}</title>
    <style>
        @page { margin: 14mm 14mm 14mm 14mm; }
        body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 9pt; color: #0f172a; line-height: 1.5; margin: 0; }
        .badge { display: inline-block; padding: 4px 12px; font-size: 8pt; font-weight: bold; text-transform: uppercase; border-radius: 4px; }
        .badge-paid { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
        .badge-pending { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
        .badge-refunded { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
        table.details { width: 100%; border-collapse: collapse; margin: 12px 0; font-size: 8.6pt; }
        table.details th, table.details td { border: 1px solid #cbd5e1; padding: 7px 10px; text-align: left; }
        table.details th { background: #f1f5f9; width: 32%; font-weight: bold; color: #0b1325; }
        .total-box { background: #0b1325; color: #ffffff; padding: 12px 16px; margin: 14px 0; font-size: 11pt; }
    </style>
</head>
<body>
<div class="kad-pdf-brand-logo" style="margin-bottom:8px;padding-bottom:6px;border-bottom:3px solid {{ \App\Support\BrandingConfig::site()['accent_color'] ?? '#dc2626' }};font-family:DejaVu Sans,Arial,sans-serif;"><span style="font-size:17px;font-weight:900;color:{{ \App\Support\BrandingConfig::site()['primary_color'] ?? '#0b1325' }};">{{ \App\Support\BrandingConfig::site()['trade_name'] }}</span> <span style="font-size:9px;font-style:italic;color:#64748b;margin-left:6px;">{{ \App\Support\BrandingConfig::site()['tagline'] ?? 'Innovate. Develop. Dominate.' }}</span></div>

    @php($dl = $docLabels ?? \App\Services\DocumentTranslationService::labels('en'))
    @include('pdf._branded-header', ['brand' => $brand, 'documentSubtitle' => $dl['official_receipt']])

    <table width="100%" style="border-collapse:collapse; margin-bottom:10px;">
        <tr>
            <td style="border:none; padding:0;">
                <h1 style="margin:0; font-size:15pt; color:#0b1325;">{{ $dl['official_receipt'] }}</h1>
                <div style="font-size:8pt; color:#475569; margin-top:2px;">
                    {{ $dl['reference'] }}: <strong>{{ $tx->reference }}</strong>
                    @if($tx->etims_invoice_no) &bull; KRA eTIMS: <strong>{{ $tx->etims_invoice_no }}</strong>@endif
                </div>
            </td>
            <td style="border:none; padding:0; text-align:right;">
                @if($tx->status === 'success')
                    <span class="badge badge-paid">PAID &amp; VERIFIED</span>
                @elseif(in_array($tx->status, ['refunded', 'partially_refunded'], true))
                    <span class="badge badge-refunded">{{ strtoupper(str_replace('_', ' ', $tx->status)) }}</span>
                @else
                    <span class="badge badge-pending">{{ strtoupper($tx->status) }}</span>
                @endif
            </td>
        </tr>
    </table>

    <table class="details">
        <tr><th>Payer Name</th><td>{{ $tx->payer_name ?: ($tx->user?->name ?? 'Valued Customer') }}</td></tr>
        <tr><th>Payer Contact</th><td>{{ $tx->payer_email ?: ($tx->user?->email ?? 'N/A') }} @if($tx->payer_phone || $tx->user?->phone) &bull; {{ $tx->payer_phone ?: $tx->user?->phone }} @endif</td></tr>
        <tr><th>Payment Purpose</th><td>{{ ucwords(str_replace('_', ' ', $tx->purpose)) }}</td></tr>
        <tr><th>Payment Gateway</th><td>{{ strtoupper($tx->gateway) }} {{ $tx->is_manual ? '(Manual / Offline Bank Record)' : '' }}</td></tr>
        <tr><th>Gateway Receipt / Ref</th><td>{{ $tx->gateway_reference ?: '—' }}</td></tr>
        <tr><th>Payment Date</th><td>{{ ($tx->paid_at ?? $tx->created_at)?->format('d M Y, H:i') }} EAT</td></tr>
        <tr><th>Subtotal</th><td>{{ $tx->currency }} {{ number_format((float) $tx->amount, 2) }}</td></tr>
        <tr><th>Gateway Processing Fee</th><td>{{ $tx->currency }} {{ number_format((float) $tx->fee_amount, 2) }}</td></tr>
        @if((float) $tx->refunded_amount > 0)
            <tr><th>Refunded Amount</th><td style="color:#b91c1c; font-weight:bold;">-{{ $tx->currency }} {{ number_format((float) $tx->refunded_amount, 2) }}</td></tr>
        @endif
    </table>

    <div class="total-box">
        <table width="100%" style="border-collapse:collapse;">
            <tr>
                <td style="border:none; color:#cbd5e1; font-size:9pt;">NET AMOUNT PAID</td>
                <td style="border:none; text-align:right; font-size:14pt; font-weight:bold; color:#ffffff;">
                    {{ $tx->currency }} {{ number_format(max(0, (float) $tx->amount - (float) $tx->refunded_amount), 2) }}
                </td>
            </tr>
        </table>
    </div>

    <p style="font-size:7.6pt; color:#475569; margin:8px 0;">
        This electronic receipt is computer-generated and cryptographically registered on our public authenticity database.
        Scan the QR code or barcode below to confirm this receipt originated from <strong>{{ $brand['company_name'] }}</strong>.
    </p>

    @include('pdf._branded-footer', ['brand' => $brand, 'seal' => $seal])
</body>
</html>
