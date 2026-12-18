{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('emails.layouts.master')

@php
    $trade = $brandName ?? (\App\Support\BrandingConfig::site()['trade_name'] ?? \App\Support\SiteUrl::host());
    $expiry = (int) ($expiresMinutes ?? 60);
    $accentHex = \App\Support\BrandingConfig::email()['accent_color'] ?: '#dc2626';
@endphp

@section('email_title', "Reset Your {$trade} Password")
@section('email_banner', 'Password Reset Request')

@section('email_body')
    <h2 style="margin:0 0 14px 0; font-size:20px; font-weight:800; color:#0b1325;">
        Hello {{ $user->name ?? 'there' }},
    </h2>

    <p style="margin:0 0 14px 0; font-size:14px; line-height:1.7; color:#334155;">
        We received a request to reset the password for your <strong>{{ $trade }}</strong> account (<strong>{{ $user->email }}</strong>). Click the button below to choose a new password:
    </p>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0;">
        <tr>
            <td style="border-radius:10px; background-color:{{ $accentHex }};">
                <a href="{{ $resetUrl }}" style="display:inline-block; padding:14px 28px; font-size:14px; font-weight:800; color:#ffffff; text-decoration:none; letter-spacing:0.2px; border-radius:10px;">
                    Reset Password →
                </a>
            </td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:18px 0; background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px;">
        <tr>
            <td style="padding:12px 16px; font-size:12.5px; line-height:1.6; color:#475569;">
                <strong style="color:#0b1325;">Security Notice:</strong><br>
                &bull; This password reset link expires in <strong>{{ $expiry }} minutes</strong> and can only be used once.<br>
                &bull; If you did not request a password reset, you can safely ignore this email — your password will remain unchanged.
            </td>
        </tr>
    </table>

    <p style="margin:16px 0 4px 0; font-size:11.5px; color:#64748b;">
        If the button above doesn't work, copy and paste this link into your browser:
    </p>
    <p style="margin:0; font-size:11px; color:#0b1325; word-break:break-all;">
        <a href="{{ $resetUrl }}" style="color:#0b1325; text-decoration:underline;">{{ $resetUrl }}</a>
    </p>
@endsection
