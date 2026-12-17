{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('emails.layouts.master')
@section('email_title', 'Live Email Template Preview')
@section('email_banner', 'Sample Notification — Live Admin Preview')

@section('email_body')
    <p style="margin:0 0 12px;">Hello <strong>{{ $user?->name ?? 'Valued Customer' }}</strong>,</p>
    <p style="margin:0 0 16px; color:#334155;">
        This live preview shows how <strong>every outbound email</strong> from your platform looks using your saved header order, logo, contacts, office location, footer links, company bio sentences, and unsubscribe link.
    </p>
    <div style="background:#f8fafc; border:2px dashed #dc2626; border-radius:12px; padding:18px; text-align:center; margin:18px 0;">
        <div style="font-size:10px; text-transform:uppercase; color:#64748b; font-weight:700;">Sample 6-Digit OTP</div>
        <span style="font-size:32px; font-weight:900; letter-spacing:8px; color:#0b1325;">{{ $code ?? '482917' }}</span>
    </div>
    <p style="margin:0; font-size:12px; color:#64748b;">Code valid for {{ $expiresMinutes ?? 15 }} minutes.</p>
@endsection
