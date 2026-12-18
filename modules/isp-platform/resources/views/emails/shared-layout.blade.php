<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="x-apple-disable-message-reformatting"><title>{{ $brand['name'] }}</title></head>
<body style="margin:0;padding:0;background:#eef2f8;color:#24334d;font-family:Arial,Helvetica,sans-serif;-webkit-text-size-adjust:100%;-ms-text-size-adjust:100%">
  <div data-remitova-email-layout="1" style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent">{{ $brand['name'] }} — updates and account information.</div>
  <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;background:#eef2f8;border-collapse:collapse">
    <tr><td align="center" style="padding:24px 12px">
      <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="620" style="width:100%;max-width:620px;border-collapse:separate;border-spacing:0;background:#fff;border-radius:12px;overflow:hidden">
        <tr><td style="padding:24px 28px 20px;background:#071b57;color:#fff">
          <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border-collapse:collapse">
            <tr>
              <td width="68" valign="middle" style="width:68px;padding:0 14px 0 0"><a href="{{ $websiteUrl }}" style="color:#fff;text-decoration:none"><img src="{{ $logoUrl }}" alt="{{ $brand['name'] }}" width="54" height="54" style="display:block;width:54px;height:54px;object-fit:contain;border:0;border-radius:8px"></a></td>
              <td valign="middle" style="font-family:Arial,Helvetica,sans-serif">
                <a href="{{ $websiteUrl }}" style="color:#fff;text-decoration:none;font-size:23px;line-height:1.2;font-weight:700">{{ $brand['name'] }}</a>
                @if(!empty($brand['tagline']))<div style="padding-top:5px;color:#cbd6ef;font-size:13px;line-height:1.4">{{ $brand['tagline'] }}</div>@endif
              </td>
            </tr>
          </table>
          <div style="height:1px;background:#ffffff2b;margin:18px 0 0"></div>
        </td></tr>
        <tr><td style="padding:30px 30px 34px;background:#fff;color:#24334d;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.65">
          <!-- data-remitova-email-layout="1" -->
          {!! $content !!}
        </td></tr>
        <tr><td style="padding:22px 28px 24px;background:#071b57;color:#dbe4f6;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.6">
          @if($footerNote !== '')<p style="margin:0 0 12px;color:#fff;font-size:14px;font-weight:700">{{ $footerNote }}</p>@elseif(!empty($brand['footer_tagline']))<p style="margin:0 0 12px;color:#fff;font-size:14px;font-weight:700">{{ $brand['footer_tagline'] }}</p>@endif
          <p style="margin:0 0 14px">{{ $brand['legal_name'] ?: $brand['name'] }}</p>
          <table role="presentation" data-remitova-footer-contact="stacked" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:collapse;table-layout:auto">
            @foreach($contacts as $item)
            <tr><td style="padding:3px 0;color:#dbe4f6;font-size:13px;line-height:1.55;white-space:normal;word-break:normal;overflow-wrap:anywhere"><strong style="color:{{ $accentColor }}">{{ $item['label'] }}:</strong> @if($item['label'] === 'Support')<a href="mailto:{{ $item['value'] }}" style="color:#fff;text-decoration:underline">{{ $item['value'] }}</a>@else{{ $item['value'] }}@endif</td></tr>
            @endforeach
            <tr><td style="padding:3px 0;color:#dbe4f6;font-size:13px;line-height:1.55;white-space:normal;word-break:normal;overflow-wrap:anywhere"><strong style="color:{{ $accentColor }}">Website:</strong> <a href="{{ $websiteUrl }}" style="color:#fff;text-decoration:underline">{{ $websiteUrl }}</a></td></tr>
          </table>
          @if(count($footerLinks))<p style="margin:14px 0 0;color:#bdc9e2;font-size:12px;line-height:1.8"><strong style="color:{{ $accentColor }}">Links:</strong> @foreach($footerLinks as $index => $link)@if($index > 0)<span>&nbsp;·&nbsp;</span>@endif<a href="{{ $link['url'] }}" style="color:#fff;text-decoration:underline">{{ $link['label'] }}</a>@endforeach</p>@endif
          @if($unsubscribeUrl)<p style="margin:0;font-size:12px;color:#bdc9e2">You received this message from {{ $brand['name'] }}. <a href="{{ $unsubscribeUrl }}" style="color:#fff;text-decoration:underline">{{ $unsubscribeLabel }}</a></p>@endif
        </td></tr>
      </table>
    </td></tr>
  </table>
</body>
</html>
