<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Email preferences · {{ $brand['name'] }}</title><link rel="stylesheet" href="/isp/assets/experience.css"></head>
<body style="margin:0;background:#eef2f8;color:#24334d;font:16px/1.6 Arial,Helvetica,sans-serif"><main style="max-width:620px;margin:48px auto;padding:28px;background:#fff;border-radius:12px;box-shadow:0 8px 30px #10204016">
  <a href="/isp/" style="display:inline-flex;align-items:center;gap:12px;color:#071b57;text-decoration:none;font-size:22px;font-weight:700"><img src="{{ $brand['logo_url'] }}" alt="" width="44" height="44" style="object-fit:contain">{{ $brand['name'] }}</a>
  @if($done)<h1 style="margin:28px 0 12px">Preference saved</h1><p>This address has been unsubscribed from messages using this preference link.</p>@else<h1 style="margin:28px 0 12px">Unsubscribe from email</h1><p>Confirm that you want to unsubscribe this address from messages using this preference link.</p><form method="post" action="{{ request()->fullUrl() }}">@csrf<button type="submit" style="background:{{ $accentColor }};border:0;border-radius:6px;color:#102044;cursor:pointer;font:700 16px Arial,sans-serif;padding:13px 20px">Confirm unsubscribe</button></form>@endif
  <p style="margin-top:24px;color:#697994;font-size:13px">Essential account, security and password-reset messages may still be sent when required to protect your account.</p>
  <p><a href="/isp/" style="color:#0754e8">Visit {{ $brand['name'] }}</a></p>
</main></body></html>
