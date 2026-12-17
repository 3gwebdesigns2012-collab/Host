<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>WHT Commission Payout Receipt — {{ $payout->reference }}</title>
    <style>
        body { font-family: Inter, Arial, sans-serif; color: #0f172a; margin: 32px; background: #f8fafc; }
        .card { max-width: 680px; margin: 0 auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 16px; padding: 32px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 13px; }
        th, td { border-bottom: 1px solid #e2e8f0; padding: 10px 8px; text-align: left; }
        .right { text-align: right; }
        .badge { display: inline-block; padding: 4px 10px; border-radius: 999px; background: #dcfce7; color: #166534; font-weight: 800; font-size: 11px; text-transform: uppercase; }
        @media print { body { background: #fff; margin: 0; } .no-print { display: none; } .card { border: none; } }
    </style>
</head>
<body>
<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:start;">
        <div>
            <div style="margin-bottom:6px;">@include('partials.logo', ['variant' => 'light', 'compact' => true])</div>
            <h1 style="margin:0;font-size:20px;">{{ \App\Support\BrandingConfig::site()['trade_name'] }}</h1>
            <p style="margin:4px 0 0;font-size:12px;color:#475569;">Services Referral Earnings &amp; Tax Withholding Receipt</p>
        </div>
        <span class="badge">{{ $payout->status }}</span>
    </div>
    <hr style="border:none;border-top:1px solid #e2e8f0;margin:20px 0;">
    <table style="margin-top:0;">
        <tr><td><strong>Reference:</strong> {{ $payout->reference }}</td><td class="right"><strong>Batch:</strong> {{ $payout->batch_id }}</td></tr>
        <tr><td><strong>Agent:</strong> {{ $payout->agent?->user?->name }} ({{ $payout->agent?->agent_code }})</td><td class="right"><strong>KRA PIN:</strong> {{ $payout->agent?->kra_pin ?: 'Not provided' }}</td></tr>
        <tr><td><strong>Gateway:</strong> {{ strtoupper((string) $payout->gateway) }}</td><td class="right"><strong>Destination:</strong> {{ $payout->destination }}</td></tr>
        <tr><td><strong>Paid Date:</strong> {{ ($payout->paid_at ?? $payout->created_at)?->format('d M Y, H:i') }}</td><td class="right"><strong>WHT Rate:</strong> {{ $settings->withholding_tax_percent }}%</td></tr>
    </table>

    <table>
        <thead><tr><th>Description</th><th class="right">Amount (KES)</th></tr></thead>
        <tbody>
            <tr><td>Gross Approved Referral Commissions</td><td class="right">{{ number_format((float) $payout->gross_amount, 2) }}</td></tr>
            <tr><td>Less: Kenya Statutory Withholding Tax ({{ $settings->withholding_tax_percent }}%)</td><td class="right" style="color:#b91c1c;">-{{ number_format((float) $payout->wht_amount, 2) }}</td></tr>
            <tr><td>Disbursement Fee</td><td class="right">-{{ number_format((float) $payout->fee_amount, 2) }}</td></tr>
            <tr style="font-size:15px;font-weight:900;background:#f0fdf4;"><td>Net Amount Disbursed</td><td class="right" style="color:#166534;">KES {{ number_format((float) $payout->amount, 2) }}</td></tr>
        </tbody>
    </table>

    <p style="font-size:11px;color:#64748b;margin-top:24px;">System-generated statement for tax and reconciliation records. Retain alongside your official KRA iTax Withholding Tax certificate.</p>
    <div class="no-print" style="margin-top:20px;text-align:right;">
        <button onclick="window.print()" style="background:#0b1325;color:#fff;border:none;padding:10px 18px;border-radius:10px;font-weight:700;cursor:pointer;">🖨️ Print / Save PDF</button>
    </div>
</div>
</body>
</html>
