{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Verified Professional CV — {{ $profile->full_name }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9pt; color: #0f172a; margin: 18px; }
        h1 { font-size: 16pt; margin: 0 0 2px; color: #0b1325; }
        h2 { font-size: 10pt; text-transform: uppercase; letter-spacing: 0.5px; color: #dc2626; border-bottom: 1.5px solid #e2e8f0; padding-bottom: 3px; margin: 14px 0 6px; }
        .pill { display: inline-block; padding: 2px 7px; border-radius: 4px; background: #f1f5f9; font-size: 8pt; margin: 2px 3px 2px 0; }
        .meta { font-size: 8.3pt; color: #475569; margin-bottom: 6px; }
        table.clean { width: 100%; border-collapse: collapse; }
        table.clean td, table.clean th { padding: 4px 6px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 8.4pt; }
    </style>
</head>
<body>
<div class="kad-pdf-brand-logo" style="margin-bottom:8px;padding-bottom:6px;border-bottom:3px solid {{ \App\Support\BrandingConfig::site()['accent_color'] ?? '#dc2626' }};font-family:DejaVu Sans,Arial,sans-serif;"><span style="font-size:17px;font-weight:900;color:{{ \App\Support\BrandingConfig::site()['primary_color'] ?? '#0b1325' }};">{{ \App\Support\BrandingConfig::site()['trade_name'] }}</span> <span style="font-size:9px;font-style:italic;color:#64748b;margin-left:6px;">{{ \App\Support\BrandingConfig::site()['tagline'] ?? 'Digital services built for what’s next' }}</span></div>

    @php($dl = $docLabels ?? \App\Services\DocumentTranslationService::labels('en'))
    @include('pdf._branded-header', ['documentSubtitle' => $dl['professional_cv'].' · '.$seal['code']])

    <table style="width:100%; margin:10px 0 8px;">
        <tr>
            <td style="vertical-align:top;">
                <h1>{{ $profile->full_name }}</h1>
                <div style="font-size:10pt; font-weight:bold; color:#1e293b;">{{ $profile->headline ?: $profile->portalType?->name }}</div>
                <div class="meta">
                    Portal: <strong>{{ $profile->portalType?->name }}</strong>
                    @if($profile->organization_name) &bull; {{ $profile->organization_name }} @endif
                    &bull; Location: {{ $profile->town ? $profile->town.', ' : '' }}{{ $profile->county }}, {{ \App\Support\BrandingConfig::site()['country_name'] }}<br>
                    Tel: {{ $profile->phone ?: 'N/A' }} &bull; Email: {{ $profile->email ?: 'N/A' }} &bull; Experience: {{ $profile->years_experience }} year(s)
                </div>
            </td>
            <td style="width:180px; text-align:right; vertical-align:top;">
                <div style="font-size:8pt; font-weight:bold; color:#047857;">KYC STATUS: {{ strtoupper($profile->kyc_status) }}</div>
                <div style="font-size:8pt; color:#0b1325;">TRUST POINTS: <strong>{{ number_format($profile->points) }}</strong></div>
                @if($badge)<div style="font-size:8pt; font-weight:bold; color:{{ $badge->color_hex }};">TIER: {{ strtoupper($badge->name) }}</div>@endif
            </td>
        </tr>
    </table>

    @if($profile->summary)
        <h2>Professional Summary</h2>
        <p style="line-height:1.45;">{{ $profile->summary }}</p>
    @endif

    @if(!empty($profile->skills_json))
        <h2>Core Skills &amp; Specializations</h2>
        <div>@foreach($profile->skills_json as $sk)<span class="pill">{{ $sk }}</span>@endforeach</div>
    @endif

    @if(!empty($profile->experience_json))
        <h2>Work Experience</h2>
        @foreach($profile->experience_json as $exp)
            <div style="margin-bottom:6px;">
                <strong>{{ $exp['role'] ?? '' }}</strong> — {{ $exp['company'] ?? '' }}
                @if(!empty($exp['period']))<span style="color:#64748b;">({{ $exp['period'] }})</span>@endif
                @if(!empty($exp['details']))<div style="font-size:8.3pt; color:#334155;">{{ $exp['details'] }}</div>@endif
            </div>
        @endforeach
    @endif

    @if(!empty($profile->education_json))
        <h2>Education &amp; Training</h2>
        <table class="clean">
            @foreach($profile->education_json as $ed)
                <tr><td><strong>{{ $ed['qualification'] ?? '' }}</strong></td><td>{{ $ed['institution'] ?? '' }}</td><td style="text-align:right;">{{ $ed['year'] ?? '' }}</td></tr>
            @endforeach
        </table>
    @endif

    @if(!empty($profile->certifications_json))
        <h2>Licenses &amp; Certifications</h2>
        <table class="clean">
            @foreach($profile->certifications_json as $c)
                <tr><td><strong>{{ $c['title'] ?? '' }}</strong></td><td>{{ $c['issuer'] ?? '' }}</td><td>{{ $c['license_no'] ?? '' }}</td><td style="text-align:right;">{{ $c['year'] ?? '' }}</td></tr>
            @endforeach
        </table>
    @endif

    @if(!empty($profile->services_json))
        <h2>Services &amp; Indicative Rates</h2>
        <table class="clean">
            @foreach($profile->services_json as $s)
                <tr><td>{{ $s['service'] ?? '' }}</td><td>{{ $s['duration'] ?? '' }}</td><td style="text-align:right; font-weight:bold;">{{ isset($s['price_usd']) && is_numeric($s['price_usd']) && (float) $s['price_usd'] > 0 ? tenant_money((float) $s['price_usd'], 'USD') : 'Request a quote' }}</td></tr>
            @endforeach
        </table>
    @endif

    @include('pdf._branded-footer', ['seal' => $seal])
</body>
</html>
