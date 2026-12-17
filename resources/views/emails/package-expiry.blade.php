{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('emails.layouts.master')

@php
    $user = $recipient ?? ($user ?? null);
    $recipientEmail = $recipient?->email ?? ($recipientEmail ?? null);
    $accentHex = \App\Support\BrandingConfig::email()['accent_color'] ?: '#dc2626';
@endphp

@section('email_title', $subjectLine)
@section('email_banner', $isExpired ? 'Subscription Expired Notice' : 'Subscription Renewal Reminder')

@section('email_body')
    <h2 style="margin:0 0 14px 0; font-size:20px; line-height:1.3; font-weight:800; color:#0b1325;">
        {{ $headline }}
    </h2>

    <p style="margin:0 0 14px; font-size:14px; line-height:1.7; color:#334155;">
        Hello <strong>{{ $recipient->name }}</strong>,
    </p>
    <p style="margin:0 0 16px; font-size:14px; line-height:1.7; color:#334155;">
        {{ $bodyText }}
    </p>

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"
           style="background:{{ $isExpired ? '#fef2f2' : '#fffbeb' }}; border:1px solid {{ $isExpired ? '#fecaca' : '#fde68a' }}; border-left:4px solid {{ $isExpired ? '#dc2626' : '#f59e0b' }}; border-radius:10px; margin:18px 0;">
        <tr>
            <td style="padding:14px 16px; font-size:13px; line-height:1.65; color:#0f172a;">
                <div style="margin-bottom:6px;"><strong>Package:</strong> {{ $packageName }}</div>
                <div style="margin-bottom:6px;"><strong>{{ $isExpired ? 'Expired On:' : 'Expires On:' }}</strong> {{ $expiryDateLabel }}</div>
                @if($affectedCount > 0)
                    <div><strong>{{ $isExpired ? 'Services paused:' : 'Services affected:' }}</strong> {{ $affectedCount }} service(s)</div>
                @endif
            </td>
        </tr>
    </table>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0;">
        <tr>
            <td style="border-radius:10px; background-color:{{ $accentHex }};">
                <a href="{{ $actionUrl }}" style="display:inline-block; padding:13px 26px; font-size:14px; font-weight:800; color:#ffffff; text-decoration:none; border-radius:10px;">
                    {{ $actionLabel }} →
                </a>
            </td>
        </tr>
    </table>

    <p style="margin:14px 0 0; font-size:12px; line-height:1.6; color:#64748b;">
        @if($isExpired)
            Review your account or contact Remitova to discuss service continuity and renewal options.
        @else
            Review renewal options before expiry to avoid interruption to any services covered by this plan.
        @endif
    </p>
@endsection
