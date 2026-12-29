@php
    $officer = collect(['name', 'designation', 'email', 'phone'])
        ->mapWithKeys(fn ($k) => [$k => \App\Support\Settings::text('grievance_'.$k)])->all();
    $issuer = \App\Support\Company::issuer();
    $appointed = filled($officer['name']) && filled($officer['email']);
@endphp
@extends('layouts.app')
@section('title', 'Grievance Officer | UrbanBNB')
@section('description', 'How to contact the UrbanBNB grievance officer, and what happens after you complain.')

@section('content')
<article class="mx-auto max-w-2xl">
    <p class="mb-6 rounded-xl border border-[#F0D2CE] bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]">
        <span class="font-semibold">Not legal advice, and not yet reviewed by a lawyer.</span>
        Have this page checked before relying on it.
    </p>

    <h1 class="text-[26px] font-bold leading-tight text-ink">Grievance officer</h1>
    <p class="mt-2 text-[1.0625rem]">
        If our help centre has not sorted out a complaint about a booking, a payment, a listing or your data,
        write to our grievance officer.
    </p>

    <dl class="mt-8 space-y-3 rounded-xl border border-line p-5 text-[15px]">
        @if ($appointed)
            <div><dt class="label">Name</dt><dd class="font-semibold text-ink">{{ $officer['name'] }}</dd></div>
            <div><dt class="label">Designation</dt><dd>{{ $officer['designation'] }}</dd></div>
            <div><dt class="label">Email</dt><dd><a href="mailto:{{ $officer['email'] }}" class="font-semibold underline">{{ $officer['email'] }}</a></dd></div>
            @if (filled($officer['phone']))
                <div><dt class="label">Phone</dt><dd class="num">{{ $officer['phone'] }}</dd></div>
            @endif
        @else
            <div><dd>A grievance officer has not been named yet. Until then, write to
                <a href="mailto:{{ $issuer['support_email'] }}" class="font-semibold underline">{{ $issuer['support_email'] }}</a>.</dd></div>
        @endif
        <div><dt class="label">Operated by</dt><dd>{{ $issuer['legal_name'] }}</dd></div>
        <div><dt class="label">Registered office</dt><dd>{{ $issuer['address'] }}</dd></div>
    </dl>

    <h2 class="mt-8 text-[19px] font-bold text-ink">What happens next</h2>
    <ul class="mt-2 list-disc space-y-2 pl-6">
        <li>We acknowledge your complaint within 24 hours.</li>
        <li>We resolve it within 15 days of receiving it.</li>
        <li>Include your booking reference (it starts with UB-) so we can find it quickly.</li>
    </ul>
</article>
@endsection
