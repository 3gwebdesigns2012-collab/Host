{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
<!DOCTYPE html>
<html lang="{{ $docLang ?? 'en' }}">
<head>
    <meta charset="UTF-8">
    <title>{{ ($docLang ?? 'en') === 'sw' ? 'ANKARA YA KODI KRA eTIMS' : 'KRA eTIMS TAX INVOICE' }} — {{ $invoice->invoice_no }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #0f172a; margin: 20px; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { border: 1px solid #cbd5e1; padding: 7px; font-size: 9pt; }
        th { background: #0b1325; color: #fff; text-align: left; }
        .right { text-align: right; }
        .badge { display: inline-block; padding: 3px 10px; border-radius: 12px; font-size: 8pt; font-weight: bold; background: #dcfce7; color: #166534; }
    </style>
</head>
<body>
<div class="kad-pdf-brand-logo" style="margin-bottom:8px;padding-bottom:6px;border-bottom:3px solid {{ \App\Support\BrandingConfig::site()['accent_color'] ?? '#dc2626' }};font-family:DejaVu Sans,Arial,sans-serif;"><span style="font-size:17px;font-weight:900;color:{{ \App\Support\BrandingConfig::site()['primary_color'] ?? '#0b1325' }};">{{ \App\Support\BrandingConfig::site()['trade_name'] }}</span> <span style="font-size:9px;font-style:italic;color:#64748b;margin-left:6px;">{{ \App\Support\BrandingConfig::site()['tagline'] ?? 'Innovate. Develop. Dominate.' }}</span></div>

    @php($isSw = ($docLang ?? 'en') === 'sw')
    @include('pdf._branded-header', ['brand' => $brand, 'documentSubtitle' => $isSw ? 'ANKARA RASMI YA KODI — KRA eTIMS' : 'OFFICIAL KRA eTIMS TAX INVOICE'])

    <h1 style="margin:8px 0 4px; font-size:15pt;">{{ $isSw ? 'ANKARA YA KODI (KRA eTIMS)' : 'KRA eTIMS TAX INVOICE' }}</h1>
    <div style="font-size:8.5pt; color:#475569;">
        <strong>{{ $isSw ? 'Nambari ya Ankara' : 'Invoice No' }}:</strong> {{ $invoice->invoice_no }} &bull;
        <strong>{{ $isSw ? 'Hali' : 'Status' }}:</strong> <span class="badge">{{ strtoupper($invoice->status) }}</span>
        @if($invoice->cu_invoice_no) &bull; <strong>CU No:</strong> {{ $invoice->cu_invoice_no }} @endif
        @if($invoice->scu_receipt_no) &bull; <strong>SCU:</strong> {{ $invoice->scu_receipt_no }} @endif
    </div>

    <table>
        <tr>
            <td style="width:50%; vertical-align:top;">
                <strong>{{ $isSw ? 'MTOA HUDUMA (SERVICE PROVIDER)' : 'SUPPLIER / TAXPAYER' }}</strong><br>
                {{ $config?->taxpayer_name ?: $brand['company_name'] }}<br>
                KRA PIN: <strong>{{ $config?->kra_pin ?: ($brand['kra_pin'] ?: 'N/A') }}</strong><br>
                Branch ID: {{ $config?->branch_id ?: '00' }}
            </td>
            <td style="width:50%; vertical-align:top;">
                <strong>{{ $isSw ? 'MTEJA (CLIENT)' : 'BILL TO / CUSTOMER' }}</strong><br>
                {{ $invoice->customer_name }}<br>
                @if($invoice->customer_pin)KRA PIN: <strong>{{ $invoice->customer_pin }}</strong><br>@endif
                @if($invoice->customer_email){{ $invoice->customer_email }}<br>@endif
                {{ $isSw ? 'Tarehe' : 'Date' }}: {{ $invoice->created_at?->format('d M Y H:i') }}
            </td>
        </tr>
    </table>

    <table>
        <thead>
            <tr>
                <th>{{ $isSw ? 'Maelezo' : 'Description' }}</th>
                <th class="right">{{ $isSw ? 'Idadi' : 'Qty' }}</th>
                <th class="right">{{ $isSw ? 'Bei (KES)' : 'Unit Price (KES)' }}</th>
                <th class="right">{{ $isSw ? 'Jumla (KES)' : 'Line Total (KES)' }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach((array) $invoice->items_json as $it)
                @php($lt = ((float) ($it['qty'] ?? 1)) * ((float) ($it['unit_price_kes'] ?? 0)))
                <tr>
                    <td>{{ $it['name'] ?? 'Item' }}</td>
                    <td class="right">{{ $it['qty'] ?? 1 }}</td>
                    <td class="right">{{ number_format((float) ($it['unit_price_kes'] ?? 0), 2) }}</td>
                    <td class="right">{{ number_format($lt, 2) }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="3" class="right"><strong>{{ $isSw ? 'Jumla Ndogo (Kabla ya VAT)' : 'Subtotal (Excl. VAT)' }}</strong></td>
                <td class="right">{{ number_format($invoice->subtotal_kes, 2) }}</td>
            </tr>
            <tr>
                <td colspan="3" class="right"><strong>VAT ({{ $invoice->tax_code }})</strong></td>
                <td class="right">{{ number_format($invoice->vat_kes, 2) }}</td>
            </tr>
            <tr>
                <td colspan="3" class="right"><strong>{{ $isSw ? 'JUMLA KUU (KES)' : 'GRAND TOTAL (KES)' }}</strong></td>
                <td class="right"><strong>KES {{ number_format($invoice->total_kes, 2) }}</strong></td>
            </tr>
        </tbody>
    </table>

    @if($invoice->qr_payload)
        <div style="margin-top:14px; padding:10px; background:#f8fafc; border:1px solid #cbd5e1; font-size:8pt;">
            <strong>{{ $isSw ? 'Uthibitisho wa KRA eTIMS' : 'KRA eTIMS Verification' }}:</strong> {{ $invoice->qr_payload }}
            @if($invoice->internal_data_sig)<br><strong>Signature:</strong> {{ $invoice->internal_data_sig }}@endif
        </div>
    @endif
</body>
</html>
