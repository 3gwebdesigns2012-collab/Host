<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Invoice {{ $invoice['number'] }} · {{ $seller['name'] ?? $settings['business_name'] ?? '' }}</title>
<style>
  :root{--ink:#141a22;--muted:#5d6672;--line:#d9dee5;--accent:#1f6f5b}
  *{box-sizing:border-box}
  body{margin:0;background:#f3f5f8;color:var(--ink);font:14px/1.45 -apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif}
  .sheet{max-width:820px;margin:24px auto;background:#fff;padding:36px 40px;border:1px solid var(--line);border-radius:8px}
  header{display:flex;justify-content:space-between;gap:24px;align-items:flex-start;border-bottom:2px solid var(--accent);padding-bottom:16px}
  h1{font-size:22px;margin:0 0 4px;letter-spacing:.02em}
  .muted{color:var(--muted)}
  .title{text-align:right}
  .title strong{display:block;font-size:20px;letter-spacing:.08em}
  .status{display:inline-block;margin-top:8px;padding:3px 10px;border-radius:999px;border:1px solid var(--line);font-size:12px;text-transform:uppercase;letter-spacing:.06em}
  .status.paid{border-color:var(--accent);color:var(--accent)}
  .status.void{border-color:#b42318;color:#b42318}
  .meta{display:grid;grid-template-columns:1fr 1fr;gap:20px;margin:22px 0 10px}
  .meta h2{font-size:12px;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin:0 0 6px}
  .meta div p{margin:2px 0}
  table{width:100%;border-collapse:collapse;margin-top:18px}
  th,td{padding:9px 8px;border-bottom:1px solid var(--line);vertical-align:top}
  th{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);text-align:left}
  .num{text-align:right;white-space:nowrap}
  tfoot td{font-weight:600}
  .totals{display:grid;grid-template-columns:1fr 220px;gap:20px;margin-top:12px}
  .totals dl{margin:0;border-top:2px solid var(--accent);padding-top:10px}
  .totals dl div{display:flex;justify-content:space-between;padding:3px 0}
  .totals dt{color:var(--muted)}
  .totals dd{margin:0;font-variant-numeric:tabular-nums}
  .totals .grand dt,.totals .grand dd{font-weight:700;font-size:16px}
  .notes{margin-top:26px;color:var(--muted);font-size:12.5px;white-space:pre-line}
  .qr{font:12px/1.3 ui-monospace,SFMono-Regular,Menlo,monospace;word-break:break-all;margin:4px 0}
  footer{margin-top:28px;padding-top:12px;border-top:1px solid var(--line);font-size:12px;color:var(--muted);display:flex;justify-content:space-between}
  @media print{body{background:#fff}.sheet{border:0;margin:0;max-width:none;padding:0}@page{size:A4;margin:14mm}}
</style>
</head>
<body>
<main class="sheet">
  <header>
    <div>
      <h1>{{ $seller['name'] ?? $settings['business_name'] ?? '' }}</h1>
      @isset($seller['address'])<p class="muted">{{ $seller['address'] }}@isset($seller['postal_code']), {{ $seller['postal_code'] }}@endisset @isset($seller['town'])· {{ $seller['town'] }}@endisset</p>@endisset
      <p class="muted">PIN: {{ $seller['vat_number'] ?? ($settings['vat_number'] ?? 'not VAT registered') }}</p>
    </div>
    <div class="title">
      <strong>TAX INVOICE</strong>
      <div>{{ $invoice['number'] }}</div>
      <div class="muted">Issued {{ $dates['issued'] }}</div>
      <span class="status {{ $invoice['status'] }}">{{ $invoice['status'] }}</span>
    </div>
  </header>

  <section class="meta">
    <div>
      <h2>Billed to</h2>
      <p><strong>{{ $buyer['name'] ?? 'Customer' }}</strong></p>
      @isset($buyer['phone'])<p>Tel {{ $buyer['phone'] }}</p>@endisset
      @isset($buyer['email'])<p>{{ $buyer['email'] }}</p>@endisset
    </div>
    <div>
      <h2>Payment</h2>
      <p>Due: <strong>{{ $dates['due'] }}</strong></p>
      @if(!empty($invoice['paid_at']))<p>Paid: <strong>{{ $dates['paid'] }}</strong>@isset($invoice['paid_reference']) · ref {{ $invoice['paid_reference'] }}@endisset</p>@endif
      <p>Currency: {{ $invoice['currency'] }} · Prices are {{ $invoice['tax_inclusive'] ? 'VAT-inclusive' : 'plus VAT' }}</p>
      @isset($bank)
      <p>Bank transfer: <strong>{{ $bank['name'] }}</strong>@isset($bank['paybill']) · Lipa na M-Pesa Paybill <strong>{{ $bank['paybill'] }}</strong>@endisset @isset($bank['account_number']) · Account <strong>{{ $bank['account_number'] }}</strong>@endisset</p>
      <p class="muted">{{ $bank['account_rule'] }}@isset($bank['instructions']) · {{ $bank['instructions'] }}@endisset</p>
      @endisset
      @if(($invoice['etims_status'] ?? 'pending') === 'submitted')
      <p>KRA eTIMS receipt: <strong>{{ $invoice['etims_receipt_no'] }}</strong>@isset($invoice['etims_submitted_at']) · {{ \Illuminate\Support\Carbon::parse($invoice['etims_submitted_at'])->format('j M Y H:i') }}@endisset</p>
      @isset($invoice['etims_qr'])<p class="qr">{{ $invoice['etims_qr'] }}</p>@endisset
      @elseif(($invoice['etims_status'] ?? 'pending') === 'failed')
      <p class="muted">eTIMS submission failed: {{ $invoice['etims_error'] }}</p>
      @endif
    </div>
  </section>

  <table>
    <thead><tr><th>Description</th><th class="num">Qty</th><th class="num">Unit</th><th class="num">{{ $vatLabel }}</th><th class="num">Amount</th></tr></thead>
    <tbody>
    @foreach($lines as $line)
      <tr>
        <td>{{ $line['description'] }}</td>
        <td class="num">{{ $line['quantity'] }}</td>
        <td class="num">{{ $line['unit'] }}</td>
        <td class="num">{{ $line['vat'] }}</td>
        <td class="num">{{ $line['total'] }}</td>
      </tr>
    @endforeach
    </tbody>
    <tfoot><tr><td colspan="4">Totals ({{ $invoice['currency'] }})</td><td class="num">{{ $totals['total'] }}</td></tr></tfoot>
  </table>

  <div class="totals">
    <div class="muted">@isset($invoice['notes'])<p>{{ $invoice['notes'] }}</p>@endisset</div>
    <dl>
      <div><dt>Subtotal</dt><dd>{{ $totals['subtotal'] }}</dd></div>
      <div><dt>{{ $vatLabel }}</dt><dd>{{ $totals['vat'] }}</dd></div>
      <div class="grand"><dt>Total</dt><dd>{{ $totals['total'] }}</dd></div>
    </dl>
  </div>

  <p class="notes">Thank you for your business. This invoice was generated by {{ $settings['business_name'] ?? '' }}'s RemitOva billing system; keep it for your records{{ !empty($settings['vat_number']) ? ' and VAT claims' : '' }}.</p>
  <footer><span>Invoice {{ $invoice['number'] }}</span><span>Printed {{ \Illuminate\Support\Carbon::now()->format('j M Y H:i') }}</span></footer>
</main>
</body>
</html>
