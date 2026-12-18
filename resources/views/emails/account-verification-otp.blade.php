{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('emails.layouts.master')
@section('email_title', 'Your Verification Code — '.\App\Support\BrandingConfig::site()['trade_name'])
@section('email_banner', 'Account Verification One-Time Passcode (OTP)')

@section('email_body')
    <p style="margin:0 0 14px; font-size:15px;">Hello <strong>{{ $user->name }}</strong>,</p>
    <p style="margin:0 0 18px; color:#334155;">
        Enter the 6-digit verification code below to confirm and activate your <strong>{{ \App\Support\BrandingConfig::site()['trade_name'] }}</strong> account.
    </p>

    <div style="background:#f8fafc; border:2px dashed #dc2626; border-radius:12px; padding:22px; text-align:center; margin:22px 0;">
        <div style="font-size:10px; text-transform:uppercase; letter-spacing:1.2px; color:#64748b; font-weight:700; margin-bottom:6px;">Your 6-Digit Verification Code</div>
        <span style="font-size:36px; font-weight:900; letter-spacing:10px; color:#0b1325;">{{ $code }}</span>
    </div>

    <p style="margin:0 0 10px; font-size:13px; color:#475569;">
        This code expires in <strong>{{ $expiresMinutes }} minutes</strong>. Never share your verification code with anyone — our staff will never ask for it by phone or WhatsApp.
    </p>
    <p style="margin:0; font-size:12px; color:#64748b;">
        If you did not create an account, you may safely ignore this email.
    </p>
@endsection
