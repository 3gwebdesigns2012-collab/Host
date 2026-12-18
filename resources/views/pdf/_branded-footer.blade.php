{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@php
    $pb = $brand ?? \App\Support\BrandingConfig::pdf();
    $fOrder = $pb['footer_order'] ?? ['about', 'links', 'verification', 'copyright'];
    $accent = $pb['accent_color'] ?: '#dc2626';
    $sealData = $seal ?? null;
    $qrUri = $sealData['qr_uri'] ?? ($qrDataUri ?? null);
    $barcodeUri = $sealData['barcode_uri'] ?? null;
    $verifyCode = $sealData['code'] ?? ($verificationCode ?? null);
    $verifyUrl = $sealData['url'] ?? ($verifyCode ? url('/verify-document/'.urlencode($verifyCode)) : url('/verify-document'));
    $sha = $sealData['sha256'] ?? null;
@endphp

{{-- Authorized Digital Signature & Official Company Stamp Block --}}
<table width="100%" cellpadding="0" cellspacing="0" style="width:100%; border-collapse:collapse; margin-top:14px; page-break-inside:avoid; border:1px solid #cbd5e1; background:#f8fafc;">
    <tr>
        <td width="46%" style="border:none; border-right:1px solid #cbd5e1; padding:10px 12px; vertical-align:middle;">
            <div style="font-size:6.8pt; font-weight:bold; text-transform:uppercase; color:#475569; letter-spacing:0.5px;">Authorized Company Signature</div>
            @if(!empty($pb['signature_data_uri']))
                <img src="{{ $pb['signature_data_uri'] }}" alt="Digital Signature" style="max-height:52px; max-width:190px; display:block; margin:5px 0 3px; border-bottom:1px solid #94a3b8; padding-bottom:2px;">
            @else
                <div style="height:36px; border-bottom:1px dashed #94a3b8; margin:6px 0 4px; font-style:italic; font-size:11pt; color:#0b1325; line-height:36px;">
                    {{ $pb['signatory_name'] }} (Digital Seal)
                </div>
            @endif
            <div style="font-size:8pt; font-weight:bold; color:#0b1325;">{{ $pb['signatory_name'] }}</div>
            <div style="font-size:7pt; color:#475569;">{{ $pb['signatory_title'] }}</div>
            @if(!empty($pb['stamp_data_uri']))
                <img src="{{ $pb['stamp_data_uri'] }}" alt="Official Stamp" style="max-height:46px; max-width:110px; margin-top:4px;">
            @endif
        </td>
        <td width="54%" style="border:none; padding:10px 12px; vertical-align:middle; text-align:right;">
            <table width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;">
                <tr>
                    <td style="border:none; padding:0 8px 0 0; text-align:right; vertical-align:middle; font-size:7pt; color:#334155;">
                        <div style="font-weight:bold; color:#15803d; font-size:7.6pt; text-transform:uppercase;">Official Authenticity Seal</div>
                        @if($verifyCode)
                            <div>Code: <strong style="font-family:'DejaVu Sans Mono', monospace;">{{ $verifyCode }}</strong></div>
                        @endif
                        <div>Verify at: <span style="color:#0f172a; font-weight:bold;">{{ preg_replace('#^https?://#', '', $verifyUrl) }}</span></div>
                        @if($sha)
                            <div style="font-size:6pt; color:#64748b; font-family:'DejaVu Sans Mono', monospace; margin-top:2px;">SHA-256: {{ substr($sha, 0, 28) }}…</div>
                        @endif
                        @if(($pb['show_barcode'] ?? true) && $barcodeUri)
                            <div style="margin-top:5px;">
                                <img src="{{ $barcodeUri }}" alt="Verification Barcode" style="max-width:210px; height:36px; border:1px solid #e2e8f0; background:#ffffff; padding:2px;">
                            </div>
                        @endif
                    </td>
                    @if(($pb['show_qr_code'] ?? true) && $qrUri)
                    <td width="82" style="border:none; padding:0; text-align:right; vertical-align:middle;">
                        <img src="{{ $qrUri }}" alt="Verification QR Code" width="76" height="76" style="border:1px solid #cbd5e1; padding:2px; background:#ffffff;"><br>
                        <span style="font-size:5.8pt; color:#475569; display:block; text-align:center;">Scan to Verify</span>
                    </td>
                    @endif
                </tr>
            </table>
        </td>
    </tr>
</table>

{{-- Admin-Ordered Professional PDF Footer --}}
<div style="margin-top:10px; border-top:2px solid {{ $accent }}; background:#0f172a; color:#cbd5e1; padding:9px 14px; font-size:6.9pt; text-align:center; line-height:1.45; page-break-inside:avoid;">
    @foreach($fOrder as $sec)
        @if($sec === 'about' && !empty($pb['footer_sentences']))
            <div style="margin-bottom:5px; color:#cbd5e1;">{{ $pb['footer_sentences'] }}</div>
        @elseif($sec === 'links' && !empty($pb['footer_links']))
            <div style="margin-bottom:5px; padding:3px 0; border-top:1px solid #1e293b; border-bottom:1px solid #1e293b; color:#f8fafc; font-weight:bold;">
                @foreach($pb['footer_links'] as $li => $lnk)
                    @if($li > 0) &bull; @endif
                    {{ $lnk['label'] }} ({{ preg_replace('#^https?://#', '', $lnk['url']) }})
                @endforeach
            </div>
        @elseif($sec === 'verification' && $verifyCode)
            <div style="margin-bottom:4px; color:#86efac; font-size:6.5pt;">
                Document Verified &amp; Logged on {{ $pb['company_name'] }} Registry &bull; Code: {{ $verifyCode }} &bull; Scan QR or Barcode above to confirm authenticity.
            </div>
        @elseif($sec === 'copyright')
            <div style="color:#94a3b8; font-size:6.5pt;">{{ $pb['copyright_text'] }}</div>
        @endif
    @endforeach
</div>
