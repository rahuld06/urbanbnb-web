@extends('layouts.app')
@section('title', 'Your hosting application')

@section('content')
@php
    $copy = match ($profile->status->value) {
        'rejected' => ['We could not approve this application', 'Read the note below, fix what it mentions, then reply to our email.'],
        'suspended' => ['Hosting is paused on your account', 'Write to support and we will look into it with you.'],
        default => ['We are checking your details', 'Someone here is reviewing your identity and property documents. This usually takes a day.'],
    };
@endphp
<div class="mx-auto max-w-lg">
    <h1 class="font-display text-[2rem] font-extrabold leading-tight tracking-[-0.03em] text-ink">{{ $copy[0] }}</h1>
    <p class="mt-3">{{ $copy[1] }}</p>

    @if ($profile->rejection_reason)
        <p class="mt-4 rounded-xl border border-[#F0D2CE] bg-[#FDF3F1] px-4 py-3 text-sm text-[#9F2C1E]">{{ $profile->rejection_reason }}</p>
    @endif

    @include('host.partials.phone-missing')

    <div class="card mt-7 p-6">
        <h2 class="font-bold text-ink">What we need from you</h2>
        <p class="mt-1.5 text-sm">Add your tax and legal details, send your documents and a live photo, and add a payout account. We cannot approve the account until these are in.</p>
        <div class="mt-5 flex flex-wrap gap-3">
            <a href="{{ route('host.legal-details') }}" class="btn btn-primary">Tax and legal details</a>
            <a href="{{ route('host.verification') }}" class="btn btn-outline">Send documents</a>
            <a href="{{ route('host.payout-account') }}" class="btn btn-outline">Add payout account</a>
        </div>
    </div>
    @include('partials.support-email', ['audience' => 'host'])
</div>
@endsection
