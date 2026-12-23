@extends('layouts.app')
@section('title', 'Application received')

@section('content')
<div class="mx-auto max-w-xl text-center">
    <div class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-brand-wash text-3xl text-brand-deep" aria-hidden="true">✓</div>
    <h1 class="mt-4 font-display text-[1.75rem] font-extrabold leading-tight tracking-[-0.03em] text-ink">Application received</h1>
    <p class="mx-auto mt-3 max-w-[52ch] text-body">
        Thank you for applying to host on UrbanBNB! Our team is reviewing your property and KYC documents.
        For urgent assistance, message us on WhatsApp at
        <a href="https://wa.me/919856199162" class="font-semibold text-forest underline">+91 98561 99162</a>
        or email <a href="mailto:{{ \App\Support\Company::hostEmail() }}" class="font-semibold text-forest underline">{{ \App\Support\Company::hostEmail() }}</a>.
    </p>
</div>

<div class="card mx-auto mt-8 max-w-xl p-6">
    <h2 class="text-base font-bold text-ink">What happens next</h2>
    <ol class="mt-4 space-y-4 text-sm">
        <li class="flex gap-3">
            <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-brand-wash text-xs font-bold text-brand-deep">1</span>
            <span><strong class="text-ink">We check your ID and property documents</strong>, usually within a day.
                <a href="{{ route('host.verification') }}" class="text-forest underline">See their status</a>.</span>
        </li>
        <li class="flex gap-3">
            <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full text-xs font-bold {{ ($summary['payout_ok'] ?? true) ? 'bg-brand-wash text-brand-deep' : 'bg-red-50 text-red-700' }}">2</span>
            <span>
                <strong class="text-ink">Payout account:</strong> {{ $summary['payout_message'] ?? 'Saved.' }}
                @unless ($summary['payout_ok'] ?? true)
                    <a href="{{ route('host.payout-account') }}" class="block font-semibold text-red-700 underline">Fix your payout account</a>
                @endunless
            </span>
        </li>
        <li class="flex gap-3">
            <span class="grid h-6 w-6 shrink-0 place-items-center rounded-full bg-brand-wash text-xs font-bold text-brand-deep">3</span>
            <span>
                <strong class="text-ink">{{ $summary['listing_title'] ?? 'Your listing' }}</strong>
                @if ($summary['listing_submitted'] ?? false)
                    is in the review queue.
                @else
                    is saved as a draft. Once you are approved and your payout account is verified, open
                    <a href="{{ route('host.listings') }}" class="text-forest underline">Listings</a> and press <em>Send for review</em>.
                    @if (($summary['photos_needed'] ?? 0) > 0)
                        Add {{ $summary['photos_needed'] }} more {{ \Illuminate\Support\Str::plural('photo', $summary['photos_needed']) }} first — places with more photos get more bookings.
                    @endif
                @endif
                @if ($summary['location_approximate'] ?? false)
                    <span class="mt-1 block text-muted">We placed the map pin near {{ $summary['listing_title'] ?? 'your area' }} approximately; our team will confirm the exact spot with you.</span>
                @endif
            </span>
        </li>
    </ol>

    <a href="{{ route('host.pending') }}" class="btn btn-primary mt-6 w-full">Go to my host page</a>
</div>
@endsection
