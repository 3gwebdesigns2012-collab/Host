{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@php
    $pb = $brand ?? \App\Support\BrandingConfig::pdf();
    $order = $pb['header_order'] ?? ['contacts', 'logo', 'location'];
    $primary = $pb['primary_color'] ?: '#0b1325';
    $accent = $pb['accent_color'] ?: '#dc2626';
@endphp
<table width="100%" cellpadding="0" cellspacing="0" style="width:100%; border-collapse:collapse; margin-bottom:2px;">
    <tr>
        <td width="30%" style="height:4px; background:#000000; border:none; padding:0;"></td>
        <td width="3%" style="height:4px; background:#ffffff; border:none; padding:0;"></td>
        <td width="34%" style="height:4px; background:#bb0000; border:none; padding:0;"></td>
        <td width="3%" style="height:4px; background:#ffffff; border:none; padding:0;"></td>
        <td width="30%" style="height:4px; background:#006600; border:none; padding:0;"></td>
    </tr>
</table>
<table width="100%" cellpadding="0" cellspacing="0" style="width:100%; border-collapse:collapse; background:{{ $primary }}; color:#ffffff; border-bottom:3px solid {{ $accent }}; margin-bottom:12px;">
    <tr>
        @foreach($order as $idx => $slot)
            @php
                $align = $idx === 0 ? 'left' : ($idx === 1 ? 'center' : 'right');
                $w = $slot === 'logo' ? '38%' : '31%';
            @endphp
            <td width="{{ $w }}" style="border:none; padding:12px 14px; vertical-align:middle; text-align:{{ $align }}; font-size:7.6pt; line-height:1.42; color:#cbd5e1;">
                @if($slot === 'contacts')
                    <div style="font-size:6.8pt; font-weight:bold; text-transform:uppercase; color:#ffffff; letter-spacing:0.5px; margin-bottom:2px;">{{ $pb['contacts_title'] }}</div>
                    @if($pb['phone'])<div>Tel: {{ $pb['phone'] }}</div>@endif
                    @if($pb['whatsapp'])<div>WhatsApp: {{ $pb['whatsapp'] }}</div>@endif
                    @if($pb['email'])<div>{{ $pb['email'] }}</div>@endif
                    @if($pb['website'])<div style="font-size:6.9pt;">{{ preg_replace('#^https?://#', '', $pb['website']) }}</div>@endif
                @elseif($slot === 'logo')
                    @if(!empty($pb['logo_data_uri']))
                        <img src="{{ $pb['logo_data_uri'] }}" alt="{{ $pb['company_name'] }}" style="max-height:46px; max-width:150px; display:inline-block; margin-bottom:3px;"><br>
                    @endif
                    <div style="font-size:12.5pt; font-weight:bold; color:#ffffff; letter-spacing:0.2px;">{{ strtoupper($pb['company_name']) }}</div>
                    @if($pb['tagline'])<div style="font-size:6.8pt; color:#cbd5e1; margin-top:1px;">{{ $pb['tagline'] }}</div>@endif
                    <div style="font-size:6.5pt; color:#94a3b8; margin-top:2px;">Reg: {{ $pb['reg_no'] }} &bull; KRA PIN: {{ $pb['kra_pin'] }}</div>
                @elseif($slot === 'location')
                    <div style="font-size:6.8pt; font-weight:bold; text-transform:uppercase; color:#ffffff; letter-spacing:0.5px; margin-bottom:2px;">{{ $pb['location_title'] }}</div>
                    @if($pb['office_address'])<div>{{ $pb['office_address'] }}</div>@endif
                    @if($pb['office_city'])<div>{{ $pb['office_city'] }}</div>@endif
                    @if(!empty($documentSubtitle))<div style="font-size:6.8pt; color:#fca5a5; font-weight:bold; margin-top:2px;">{{ $documentSubtitle }}</div>@endif
                @endif
            </td>
        @endforeach
    </tr>
</table>
