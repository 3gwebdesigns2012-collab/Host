{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@php
    $eb = \App\Support\BrandingConfig::email();
    $logoUrl = \App\Support\BrandingConfig::publicAssetUrl($eb['logo_path']);
    $primary = $eb['primary_color'] ?: '#0b1325';
    $headerNavy = in_array(strtolower(trim($primary)), ['', '#0b1325'], true) ? '#041c49' : $primary;
    $accent = $eb['accent_color'] ?: '#dc2626';
    $headerOrder = $eb['header_order'] ?? ['contacts', 'logo', 'location'];
    $footerOrder = $eb['footer_order'] ?? ['about', 'links', 'unsubscribe', 'copyright'];
    $locationPos = array_search('location', $headerOrder, true);
    $contactsPos = array_search('contacts', $headerOrder, true);
    $locationFirst = $locationPos !== false && $contactsPos !== false && $locationPos < $contactsPos;
    $waveUrl = \App\Support\BrandingConfig::publicAssetUrl('/images/email/header-wave.png');
    $iconPhoneUrl = \App\Support\BrandingConfig::publicAssetUrl('/images/email/icon-phone.png');
    $iconWhatsappUrl = \App\Support\BrandingConfig::publicAssetUrl('/images/email/icon-whatsapp.png');
    $iconSupportUrl = \App\Support\BrandingConfig::publicAssetUrl('/images/email/icon-support.png');
    $iconPinUrl = \App\Support\BrandingConfig::publicAssetUrl('/images/email/icon-pin.png');
    $iconMailUrl = \App\Support\BrandingConfig::publicAssetUrl('/images/email/icon-mail.png');
    $iconClockUrl = \App\Support\BrandingConfig::publicAssetUrl('/images/email/icon-clock.png');
    $displayEmail = trim((string) ($eb['email'] ?? ''));
    $displayEmailLabel = $displayEmail !== '' ? strtolower($displayEmail) : '';
    $whatsappDigits = preg_replace('/\D+/', '', (string) ($eb['whatsapp'] ?? ''));
    $resolvedUser = $user ?? ($recipientUser ?? null);
    $unsubToken = $unsubscribeToken
        ?? ($resolvedUser && !empty($resolvedUser->unsubscribe_token) ? $resolvedUser->unsubscribe_token : null)
        ?? (!empty($recipientEmail) ? rtrim(strtr(base64_encode(strtolower((string) $recipientEmail)), '+/', '-_'), '=') : null)
        ?? ($resolvedUser && !empty($resolvedUser->email) ? rtrim(strtr(base64_encode(strtolower((string) $resolvedUser->email)), '+/', '-_'), '=') : 'preview');
    $baseSiteUrl = \App\Support\SiteUrl::baseUrl();
    $unsubUrl = rtrim($baseSiteUrl, '/').'/emails/unsubscribe/'.urlencode($unsubToken);
    $cleanWebsiteLabel = preg_replace('#^https?://#i', '', (string) ($eb['website'] ?: $baseSiteUrl));
    // Insert zero-width non-joiner inside bare domain occurrences in footer copy so Gmail doesn't tint them dark blue on dark navy
    $footerAboutHtml = e((string) ($eb['footer_sentences'] ?? ''));
    $footerAboutHtml = preg_replace(
        '/\b([a-z0-9-]+)\.([a-z]{2,}(?:\.[a-z]{2})?)\b/i',
        '<span style="color:#f8fafc; font-weight:700;">$1&#8203;.$2</span>',
        $footerAboutHtml
    ) ?? $footerAboutHtml;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>@yield('email_title', $eb['company_name'])</title>
    <style>
        a[x-apple-data-detectors], .unstyle-auto-links a {
            color: inherit !important;
            text-decoration: none !important;
        }
        @media only screen and (max-width: 600px) {
            .email-outer-pad {
                padding: 12px 6px !important;
            }
            .email-header-pad {
                padding: 14px 12px 12px !important;
            }
            .email-topbar-pad {
                padding: 10px 8px 6px !important;
            }
            .email-logo-img {
                max-height: 30px !important;
            }
            .email-contact-cell {
                padding: 0 4px !important;
            }
            .email-contact-icon {
                width: 13px !important;
                height: 13px !important;
            }
            .email-contact-label {
                font-size: 7.5px !important;
            }
            .email-contact-val {
                font-size: 7.2px !important;
                letter-spacing: -0.15px !important;
            }
            .email-contact-email {
                font-size: 6.7px !important;
                letter-spacing: -0.15px !important;
            }
            .email-company-title {
                font-size: 13.5px !important;
                padding: 0 10px !important;
            }
            .email-company-tagline {
                font-size: 12.5px !important;
            }
            .email-office-heading {
                font-size: 12px !important;
            }
            .email-office-line {
                font-size: 11px !important;
            }
            .email-banner-pill {
                font-size: 11.5px !important;
                padding: 10px 14px !important;
            }
            .email-body-pad {
                padding: 22px 18px !important;
            }
        }
    </style>
</head>
<body style="margin:0; padding:0; background-color:#f1f5f9; font-family:'Segoe UI', Roboto, Arial, sans-serif; color:#0f172a; -webkit-text-size-adjust:100%;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="email-outer-pad" style="background-color:#f1f5f9; padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="660" cellpadding="0" cellspacing="0" border="0" style="width:100%; max-width:660px; background:#ffffff; border-radius:16px; overflow:hidden; border:1px solid #cbd5e1; box-shadow:0 6px 24px rgba(15,23,42,0.08);">

                    {{-- Uniform Crisp White Letterhead Header (brand card + navy/red wave + flanked company & head office + rounded pill banner) --}}
                    <tr>
                        <td class="email-header-pad" style="background-color:#ffffff; padding:22px 24px 18px; color:#0f172a;">

                            @foreach(($locationFirst ? ['office', 'card'] : ['card', 'office']) as $headerBlock)
                                @if($headerBlock === 'card')
                                    {{-- Top Rounded White Brand & Contacts Card with Sweeping Navy + Crimson Wave --}}
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate; border-spacing:0; background-color:#ffffff; border:1px solid #e2e8f0; border-radius:15px; overflow:hidden; box-shadow:0 4px 16px rgba(4,28,73,0.07);">
                                        <tr>
                                            <td class="email-topbar-pad" style="padding:14px 12px 8px; background-color:#ffffff; border-radius:15px 15px 0 0;">
                                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                    <tr>
                                                        {{-- Brand Logo (Left) --}}
                                                        <td width="34%" valign="middle" align="left" class="email-contact-cell" style="padding:0 10px 0 2px; border-right:1px solid #94a3b8;">
                                                            @if($logoUrl)
                                                                <a href="{{ $eb['website'] }}" style="text-decoration:none; display:block;">
                                                                    <img src="{{ $logoUrl }}" alt="{{ $eb['company_name'] }}" class="email-logo-img" style="max-height:46px; max-width:100%; width:auto; height:auto; display:block; border:0; background-color:#ffffff;">
                                                                </a>
                                                            @else
                                                                <a href="{{ $eb['website'] }}" style="text-decoration:none; color:{{ $headerNavy }}; font-size:15px; font-weight:900; letter-spacing:-0.2px;">{{ $cleanWebsiteLabel }}</a>
                                                            @endif
                                                        </td>

                                                        {{-- Telephone --}}
                                                        @if(!empty($eb['phone']))
                                                        <td width="21%" valign="middle" align="left" class="email-contact-cell unstyle-auto-links" style="padding:0 6px 0 10px;">
                                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                                                <tr>
                                                                    <td valign="middle" style="padding-right:4px; line-height:0;">
                                                                        <img src="{{ $iconPhoneUrl }}" alt="Tel" width="18" height="18" class="email-contact-icon" style="display:block; width:18px; height:18px; border:0;">
                                                                    </td>
                                                                    <td valign="middle" class="email-contact-label" style="font-size:10px; font-weight:600; color:#1e293b; line-height:1.1; white-space:nowrap;">Tel:</td>
                                                                </tr>
                                                            </table>
                                                            <div class="email-contact-val" style="margin-top:4px; font-size:10.5px; font-weight:800; color:{{ $headerNavy }}; line-height:1.2; white-space:nowrap;">
                                                                <a href="tel:{{ preg_replace('/\s+/', '', $eb['phone']) }}" style="color:{{ $headerNavy }}; text-decoration:none; font-weight:800;">{{ $eb['phone'] }}</a>
                                                            </div>
                                                        </td>
                                                        @endif

                                                        {{-- WhatsApp --}}
                                                        @if(!empty($eb['whatsapp']))
                                                        <td width="21%" valign="middle" align="left" class="email-contact-cell unstyle-auto-links" style="padding:0 10px 0 6px;">
                                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                                                <tr>
                                                                    <td valign="middle" style="padding-right:4px; line-height:0;">
                                                                        <img src="{{ $iconWhatsappUrl }}" alt="WhatsApp" width="18" height="18" class="email-contact-icon" style="display:block; width:18px; height:18px; border:0;">
                                                                    </td>
                                                                    <td valign="middle" class="email-contact-label" style="font-size:10px; font-weight:600; color:#1e293b; line-height:1.1; white-space:nowrap;">WhatsApp:</td>
                                                                </tr>
                                                            </table>
                                                            <div class="email-contact-val" style="margin-top:4px; font-size:10.5px; font-weight:800; color:{{ $headerNavy }}; line-height:1.2; white-space:nowrap;">
                                                                @if($whatsappDigits !== '')
                                                                    <a href="https://wa.me/{{ $whatsappDigits }}" style="color:{{ $headerNavy }}; text-decoration:none; font-weight:800;">{{ $eb['whatsapp'] }}</a>
                                                                @else
                                                                    <span style="color:{{ $headerNavy }}; font-weight:800;">{{ $eb['whatsapp'] }}</span>
                                                                @endif
                                                            </div>
                                                        </td>
                                                        @endif

                                                        {{-- Support Email --}}
                                                        @if($displayEmailLabel !== '')
                                                        <td width="24%" valign="middle" align="left" class="email-contact-cell unstyle-auto-links" style="padding:0 2px 0 10px;{{ (!empty($eb['phone']) || !empty($eb['whatsapp'])) ? ' border-left:1px solid #94a3b8;' : '' }}">
                                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                                                <tr>
                                                                    <td valign="middle" style="padding-right:4px; line-height:0;">
                                                                        <img src="{{ $iconSupportUrl }}" alt="Support" width="18" height="18" class="email-contact-icon" style="display:block; width:18px; height:18px; border:0;">
                                                                    </td>
                                                                    <td valign="middle" class="email-contact-label" style="font-size:10px; font-weight:600; color:#1e293b; line-height:1.1; white-space:nowrap;">Support:</td>
                                                                </tr>
                                                            </table>
                                                            <div class="email-contact-email" style="margin-top:4px; font-size:9.8px; font-weight:800; color:{{ $headerNavy }}; line-height:1.2; white-space:nowrap;">
                                                                <a href="mailto:{{ $displayEmail }}" style="color:{{ $headerNavy }}; text-decoration:none; font-weight:800;">{{ $displayEmailLabel }}</a>
                                                            </div>
                                                        </td>
                                                        @endif
                                                    </tr>
                                                </table>
                                            </td>
                                        </tr>
                                        <tr>
                                            <td style="padding:0; line-height:0; font-size:0; background-color:#ffffff; border-radius:0 0 15px 15px;">
                                                <img src="{{ $waveUrl }}" alt="" width="612" style="display:block; width:100%; height:auto; border:0; border-radius:0 0 14px 14px;">
                                            </td>
                                        </tr>
                                    </table>
                                @else
                                    {{-- Centered Company Name flanked by Symmetrical Crimson Rules, Italic Tagline & Head Office with Icons --}}
                                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:{{ $locationFirst ? '0 0 18px 0' : '20px 0 0 0' }};">
                                        <tr>
                                            <td align="center">
                                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                                    <tr>
                                                        <td width="35%" valign="middle" style="padding:0;">
                                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="height:2px; line-height:2px; font-size:0; background-color:{{ $accent }};">&nbsp;</td></tr></table>
                                                        </td>
                                                        <td class="email-company-title" valign="middle" align="center" style="white-space:nowrap; padding:0 16px; font-size:17px; font-weight:900; letter-spacing:0.6px; color:{{ $headerNavy }}; text-transform:uppercase;">
                                                            {{ strtoupper($eb['company_name']) }}
                                                        </td>
                                                        <td width="35%" valign="middle" style="padding:0;">
                                                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td style="height:2px; line-height:2px; font-size:0; background-color:{{ $accent }};">&nbsp;</td></tr></table>
                                                        </td>
                                                    </tr>
                                                </table>
                                                @if(!empty($eb['tagline']))
                                                    <div class="email-company-tagline" style="margin:5px 0 14px; font-size:14.5px; font-style:italic; font-weight:500; color:{{ $headerNavy }};">{{ $eb['tagline'] }}</div>
                                                @endif
                                                @if(!empty($eb['office_address']) || !empty($eb['office_city']) || !empty($eb['office_hours']))
                                                    <div class="email-office-heading" style="margin:0 0 8px; font-size:13px; font-weight:900; letter-spacing:0.7px; color:{{ $headerNavy }}; text-transform:uppercase;">{{ strtoupper($eb['location_title']) }}</div>
                                                    @if(!empty($eb['office_address']))
                                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 4px;">
                                                            <tr>
                                                                <td valign="middle" style="padding-right:6px; line-height:0;"><img src="{{ $iconPinUrl }}" alt="" width="14" height="14" style="display:block; width:14px; height:14px; border:0;"></td>
                                                                <td class="email-office-line unstyle-auto-links" valign="middle" style="font-size:12.5px; line-height:1.45; color:#0f172a;">{{ $eb['office_address'] }}</td>
                                                            </tr>
                                                        </table>
                                                    @endif
                                                    @if(!empty($eb['office_city']))
                                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto 4px;">
                                                            <tr>
                                                                <td valign="middle" style="padding-right:6px; line-height:0;"><img src="{{ $iconMailUrl }}" alt="" width="14" height="14" style="display:block; width:14px; height:14px; border:0;"></td>
                                                                <td class="email-office-line unstyle-auto-links" valign="middle" style="font-size:12.5px; line-height:1.45; color:#0f172a;">{{ $eb['office_city'] }}</td>
                                                            </tr>
                                                        </table>
                                                    @endif
                                                    @if(!empty($eb['office_hours']))
                                                        <table role="presentation" cellpadding="0" cellspacing="0" border="0" align="center" style="margin:0 auto;">
                                                            <tr>
                                                                <td valign="middle" style="padding-right:6px; line-height:0;"><img src="{{ $iconClockUrl }}" alt="" width="14" height="14" style="display:block; width:14px; height:14px; border:0;"></td>
                                                                <td class="email-office-line unstyle-auto-links" valign="middle" style="font-size:12.5px; line-height:1.45; color:#0f172a;">{{ $eb['office_hours'] }}</td>
                                                            </tr>
                                                        </table>
                                                    @endif
                                                @endif
                                            </td>
                                        </tr>
                                    </table>
                                @endif
                            @endforeach

                            {{-- Rounded Navy Subject Pill Banner with Crimson Bottom Accent --}}
                            @hasSection('email_banner')
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate; border-spacing:0; margin:18px 0 0 0;">
                                <tr>
                                    <td class="email-banner-pill" align="center" style="background-color:{{ $headerNavy }}; border-bottom:5px solid {{ $accent }}; border-radius:22px; padding:12px 24px; color:#ffffff; font-size:13.5px; font-weight:900; letter-spacing:0.8px; text-transform:uppercase; text-align:center;">
                                        @yield('email_banner')
                                    </td>
                                </tr>
                            </table>
                            @else
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:16px 0 0 0;">
                                <tr>
                                    <td style="height:4px; background-color:{{ $accent }}; border-radius:4px; font-size:0; line-height:0;">&nbsp;</td>
                                </tr>
                            </table>
                            @endif

                        </td>
                    </tr>

                    {{-- Email Main Content (supports both @section('email_body') and fallback @section('content')) --}}
                    <tr>
                        <td class="email-body-pad" style="padding:30px 28px; font-size:14px; line-height:1.68; color:#1e293b; background-color:#ffffff;">
                            @hasSection('email_body')
                                @yield('email_body')
                            @else
                                @yield('content')
                            @endif
                        </td>
                    </tr>

                    {{-- Admin-Ordered Professional Footer --}}
                    <tr>
                        <td style="background-color:{{ $primary }}; padding:22px 28px; border-top:3px solid {{ $accent }}; color:#cbd5e1; font-size:11px; line-height:1.6; text-align:center;">
                            @foreach($footerOrder as $section)
                                @if($section === 'about' && !empty($eb['footer_sentences']))
                                    <p style="margin:0 0 12px; color:#cbd5e1; font-size:11px; line-height:1.6;">
                                        {!! $footerAboutHtml !!}
                                    </p>
                                @elseif($section === 'links' && !empty($eb['footer_links']))
                                    <div style="margin:0 0 12px; padding:9px 0; border-top:1px solid rgba(255,255,255,0.12); border-bottom:1px solid rgba(255,255,255,0.12);">
                                        @foreach($eb['footer_links'] as $li => $lnk)
                                            @if($li > 0)<span style="color:#64748b; margin:0 6px;">&bull;</span>@endif
                                            <a href="{{ $lnk['url'] }}" style="color:#f8fafc; text-decoration:none; font-weight:600; font-size:11px;">{{ $lnk['label'] }}</a>
                                        @endforeach
                                    </div>
                                @elseif($section === 'unsubscribe' && $eb['show_unsubscribe'])
                                    <p style="margin:0 0 10px; font-size:10.5px; color:#cbd5e1;">
                                        {{ $eb['unsubscribe_text'] }}
                                        <a href="{{ $unsubUrl }}" style="color:#fca5a5; text-decoration:underline; font-weight:700; margin-left:4px;">Unsubscribe</a>
                                    </p>
                                @elseif($section === 'copyright')
                                    <p style="margin:0; font-size:10px; color:#94a3b8;">
                                        {{ $eb['copyright_text'] }}
                                    </p>
                                @endif
                            @endforeach
                        </td>
                    </tr>
                    @if(!empty($trackingPixelUrl))
                    <tr>
                        <td style="padding:0;margin:0;height:1px;line-height:1px;font-size:1px;">
                            <img src="{{ $trackingPixelUrl }}" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;outline:none;opacity:0;">
                        </td>
                    </tr>
                    @endif

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
