{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('emails.layouts.master')

@php
    $trade = $brandName ?? (\App\Support\BrandingConfig::site()['trade_name'] ?? \App\Support\SiteUrl::host());
    $primaryHex = \App\Support\BrandingConfig::email()['primary_color'] ?: '#0b1325';
@endphp

@section('email_title', "Your {$trade} Password Was Updated")
@section('email_banner', 'Password Updated Successfully')

@section('email_body')
    <h2 style="margin:0 0 14px 0; font-size:20px; font-weight:800; color:#0b1325;">
        Hello {{ $user->name ?? 'there' }},
    </h2>

    <p style="margin:0 0 14px 0; font-size:14px; line-height:1.7; color:#334155;">
        This is a confirmation that the password for your <strong>{{ $trade }}</strong> account (<strong>{{ $user->email }}</strong>) was changed successfully.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:18px 0; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px;">
        <tr>
            <td style="padding:12px 16px; font-size:12.5px; line-height:1.65; color:#14532d;">
                <strong>Time:</strong> {{ $changedAt ?? now()->format('d M Y, H:i T') }}<br>
                @if(!empty($ipAddress))
                    <strong>IP Address:</strong> {{ $ipAddress }}<br>
                @endif
                <strong>Account:</strong> {{ $user->email }}
            </td>
        </tr>
    </table>

    @if(!empty($loginUrl))
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0;">
            <tr>
                <td style="border-radius:10px; background-color:{{ $primaryHex }};">
                    <a href="{{ $loginUrl }}" style="display:inline-block; padding:13px 26px; font-size:13.5px; font-weight:800; color:#ffffff; text-decoration:none; border-radius:10px;">
                        Sign In to Your Account →
                    </a>
                </td>
            </tr>
        </table>
    @endif

    <p style="margin:14px 0 0 0; font-size:12px; line-height:1.6; color:#64748b;">
        If you did <strong>not</strong> make this change, please contact support immediately and reset your password.
    </p>
@endsection
