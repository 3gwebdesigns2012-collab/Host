{{-- This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu, A Developer, Economist, Certified Fraud Examiner and Entrepreneur. Contact him on WhatsApp or call +254710496209. --}}
@extends('layouts.app')
@section('title', 'Hiring FAQ — '.$brand['trade_name'])

@section('content')
<section class="max-w-4xl mx-auto px-4 py-12 space-y-5">
    <h1 class="text-3xl font-black text-[#0b1325]">Hiring FAQ</h1>
    <p class="text-sm text-slate-600">Answers to common candidate questions about applying at {{ $brand['trade_name'] }}.</p>

    @foreach([
        ['Is there a fee to apply?', 'No. Employment applications, screening, and interviews are always free. Never pay anyone to apply for a Remitova role.'],
        ['Does applying guarantee a job offer?', 'No. All candidates are evaluated against the role requirements, relevant experience, skills, and screening responses.'],
        ['Do I get an official receipt?', 'There is no application payment and therefore no application-fee receipt. We will send an email confirming that we received your application.'],
        ['Can I save my draft and return later?', 'If draft saving is enabled for the role, use the Save Draft option in the application form and follow the instructions shown there.'],
        ['How do I access my account?', 'If an account is created for you as part of the application process, we will email login instructions.'],
        ['Are partner onboarding costs part of the hiring process?', 'No. Any optional referral-partner onboarding conditions are separate from employment applications and will be clearly disclosed before signup.'],
    ] as [$q, $a])
        <div class="bg-white rounded-2xl border border-slate-200 p-5">
            <h2 class="font-black text-slate-900 text-sm">{{ $q }}</h2>
            <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">{{ $a }}</p>
        </div>
    @endforeach

    <div class="text-xs text-slate-500">
        Need further help? Contact us at <strong>{{ $brand['email_support'] ?: 'our Contact page' }}</strong>.
    </div>
</section>
@endsection
