{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('emails.layouts.master')

@php
    $resolvedTitle = trim((string) ($title ?? 'Notification'));
    $resolvedBanner = trim((string) ($banner ?? 'Official Notice'));
    $accentHex = \App\Support\BrandingConfig::email()['accent_color'] ?: '#dc2626';
@endphp

@section('email_title', $resolvedTitle)
@section('email_banner', $resolvedBanner)

@section('email_body')
    @if(! empty($showHeading) && $resolvedTitle !== '')
        <h2 style="margin:0 0 16px 0; font-size:20px; line-height:1.3; font-weight:800; color:#0b1325;">
            {{ $resolvedTitle }}
        </h2>
    @endif

    <div style="font-size:14px; line-height:1.7; color:#334155;">
        {!! $htmlBody ?? '' !!}
    </div>

    @if(! empty($actionUrl))
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:24px 0 8px 0;">
            <tr>
                <td style="border-radius:10px; background-color:{{ $accentHex }};">
                    <a href="{{ $actionUrl }}" style="display:inline-block; padding:13px 26px; font-size:13.5px; font-weight:800; color:#ffffff; text-decoration:none; border-radius:10px;">
                        {{ $actionLabel ?? 'Open Dashboard →' }}
                    </a>
                </td>
            </tr>
        </table>
    @endif
@endsection
