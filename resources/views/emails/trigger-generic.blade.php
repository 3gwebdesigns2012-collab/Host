{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('emails.layouts.master')

@php
    $brandSite = \App\Support\BrandingConfig::site();
    $resolvedTitle = trim((string) ($title ?? 'Notification'));
    $resolvedBanner = trim((string) ($banner ?? ($eventBanner ?? 'Account Notification')));
    $resolvedBody = trim((string) ($bodyText ?? ''));
    $resolvedCta = trim((string) ($actionLabel ?? 'View Details →'));
    $safeUrl = trim((string) ($actionUrl ?? ''));
    $accentHex = \App\Support\BrandingConfig::email()['accent_color'] ?: '#dc2626';

    // Convert plain text paragraphs safely into HTML while auto-linking http(s) URLs cleanly
    $paragraphs = $resolvedBody !== ''
        ? preg_split('/\R{2,}/', $resolvedBody) ?: [$resolvedBody]
        : ['Thank you for using '.($brandSite['trade_name'] ?? 'our platform').'. Open your dashboard below to review the latest updates on your account.'];
@endphp

@section('email_title', $resolvedTitle)
@section('email_banner', $resolvedBanner)

@section('email_body')
    <h2 style="margin:0 0 16px 0; font-size:20px; line-height:1.3; font-weight:800; color:#0b1325; letter-spacing:-0.2px;">
        {{ $resolvedTitle }}
    </h2>

    @foreach($paragraphs as $para)
        @php
            $escaped = e(trim($para));
            $linked = preg_replace(
                '#(https?://[^\s<]+)#i',
                '<a href="$1" style="color:#b91c1c; text-decoration:underline; word-break:break-all;">$1</a>',
                $escaped
            );
            $htmlPara = nl2br($linked ?? $escaped, false);
        @endphp
        @if(trim($para) !== '')
            <p style="margin:0 0 14px 0; font-size:14px; line-height:1.7; color:#334155;">
                {!! $htmlPara !!}
            </p>
        @endif
    @endforeach

    @if(! empty($highlights) && is_array($highlights))
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:18px 0; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px;">
            @foreach($highlights as $hLabel => $hValue)
                @if($hValue !== null && $hValue !== '')
                    <tr>
                        <td style="padding:9px 14px; font-size:12.5px; color:#64748b; font-weight:600; border-bottom:1px solid #e2e8f0; width:40%;">
                            {{ $hLabel }}
                        </td>
                        <td style="padding:9px 14px; font-size:12.5px; color:#0f172a; font-weight:700; border-bottom:1px solid #e2e8f0;">
                            {{ $hValue }}
                        </td>
                    </tr>
                @endif
            @endforeach
        </table>
    @endif

    @if($safeUrl !== '')
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0 8px 0;">
            <tr>
                <td style="border-radius:10px; background-color:{{ $accentHex }};">
                    <a href="{{ $safeUrl }}" style="display:inline-block; padding:13px 26px; font-size:13.5px; font-weight:800; color:#ffffff; text-decoration:none; letter-spacing:0.2px; border-radius:10px;">
                        {{ $resolvedCta }}
                    </a>
                </td>
            </tr>
        </table>
        <p style="margin:10px 0 0 0; font-size:11px; color:#64748b; word-break:break-all;">
            Or open this link in your browser: <a href="{{ $safeUrl }}" style="color:#0b1325; text-decoration:underline;">{{ $safeUrl }}</a>
        </p>
    @endif
@endsection
