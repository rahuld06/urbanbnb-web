@extends('layouts.app')
@section('title', 'Booking confirmed')

@section('content')
@php
    $listing = $booking->listing;
    $escrow = $booking->escrowTransaction;
    $awaitingHost = $booking->status->value === 'requested';
    $paid = $booking->isPaid();
@endphp

@if (! $paid)
<div class="mx-auto max-w-2xl text-center">
    <h1 class="mt-5 text-[26px] font-bold text-ink">Payment not completed</h1>
    <p class="mx-auto mt-2 max-w-[48ch]">
        We have not received a payment for {{ $booking->reference }} ({{ $booking->paymentStatusLabel() }}).
        Nothing was charged.
    </p>
    <div class="mt-7 flex flex-wrap justify-center gap-3">
        @if ($booking->status->value === 'pending_payment')
            <a href="{{ route('checkout.show', $booking) }}" class="btn btn-primary">Finish paying</a>
        @endif
        <a href="{{ route('trips') }}" class="btn btn-outline">Go to my trips</a>
    </div>
</div>
@else
{{-- Pops up once, right after a verified payment. --}}
<div x-data="{ open: true }" x-show="open" x-cloak
     class="fixed inset-0 z-50 grid place-items-center bg-black/50 px-4" role="dialog" aria-modal="true" aria-labelledby="paid-title">
    <div class="w-full max-w-md rounded-2xl bg-white p-6 text-ink shadow-xl dark:bg-[#1c1c1c]" @click.outside="open = false">
        <div class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-brand-wash">
            <svg viewBox="0 0 24 24" class="h-7 w-7 text-brand-deep" fill="currentColor" aria-hidden="true"><path d="M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2Z"/></svg>
        </div>
        <h2 id="paid-title" class="mt-4 text-center text-xl font-bold">Payment successful</h2>
        <dl class="mt-5 space-y-2 text-sm">
            <div class="flex justify-between gap-4"><dt class="text-muted">Booking ID</dt><dd class="num font-semibold">{{ $booking->reference }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-muted">Payment ID</dt><dd class="num font-semibold">{{ $escrow?->gateway_payment_id ?? '—' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-muted">Amount paid</dt><dd class="num font-semibold">₹{{ number_format($booking->total_price_minor / 100, 2) }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-muted">Stay</dt><dd class="text-right font-semibold">{{ $listing->title }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-muted">Dates</dt>
                <dd class="num text-right font-semibold">{{ $booking->check_in_date->format('j M') }} – {{ $booking->check_out_date->format('j M Y') }}</dd></div>
        </dl>
        <p class="mt-4 text-center text-sm text-muted">
            {{ $awaitingHost ? 'The host has '.\App\Support\Settings::get('host_response_window_hours').' hours to accept. If they do not, you get it all back.' : 'Your stay is confirmed.' }}
        </p>
        <div class="mt-5 grid gap-2">
            <a href="{{ route('trips') }}" class="btn btn-primary">View booking</a>
            <button type="button" class="btn btn-outline" @click="open = false">Close</button>
        </div>
    </div>
</div>

<div class="mx-auto max-w-2xl">
    <div class="text-center">
        <div class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-brand-wash">
            <svg viewBox="0 0 24 24" class="h-8 w-8 text-brand-deep" fill="currentColor" aria-hidden="true">
                <path d="M9 16.2 4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2Z"/>
            </svg>
        </div>
        <h1 class="mt-5 text-[26px] font-bold text-ink">
            {{ $awaitingHost ? 'Payment secured' : 'Your stay is confirmed' }}
        </h1>
        <p class="mx-auto mt-2 max-w-[48ch]">
            @if ($awaitingHost)
                We are holding your money. {{ $listing->host->name ?? 'The host' }} has {{ \App\Support\Settings::get('host_response_window_hours') }} hours to accept.
                If they decline or do not answer, you get every rupee back automatically.
            @else
                {{ $listing->host->name ?? 'Your host' }} has accepted. We hold your payment until
                {{ \App\Support\PayoutTiming::after() }}.
            @endif
        </p>
    </div>

    <div class="glass mt-8 overflow-hidden rounded-xl">
        <div class="flex gap-4 border-b border-line p-5">
            <div class="card-img relative h-20 w-24 shrink-0">
                @include('partials.photo', ['sizes' => '96px'])
            </div>
            <div class="min-w-0">
                <p class="font-bold text-ink">{{ $listing->title }}</p>
                <p class="text-sm text-muted">{{ $listing->area }}</p>
                <p class="num mt-1 text-sm text-muted">{{ $booking->reference }}</p>
            </div>
        </div>

        <dl class="grid grid-cols-2 gap-x-6 gap-y-4 p-5 text-sm">
            <div>
                <dt class="text-muted">Check in</dt>
                <dd class="num font-semibold text-ink">{{ $booking->check_in_date->format('D, j M Y') }}</dd>
            </div>
            <div>
                <dt class="text-muted">Check out</dt>
                <dd class="num font-semibold text-ink">{{ $booking->check_out_date->format('D, j M Y') }}</dd>
            </div>
            <div>
                <dt class="text-muted">Guests</dt>
                <dd class="num font-semibold text-ink">{{ $booking->guests_count }}</dd>
            </div>
            <div>
                <dt class="text-muted">Nights</dt>
                <dd class="num font-semibold text-ink">{{ $booking->nights }}</dd>
            </div>
            <div class="col-span-2 border-t border-line pt-4">
                <dt class="text-muted">Total paid</dt>
                <dd class="num text-lg font-bold text-ink">₹{{ number_format($booking->total_price_minor / 100, 2) }}</dd>
            </div>
        </dl>
    </div>

    <div class="mt-6 rounded-xl bg-vault-wash px-5 py-4 text-sm text-vault">
        <p class="font-semibold">What happens next</p>
        <ol class="mt-2 list-decimal space-y-1 pl-5">
            @if ($awaitingHost)
                <li>The host accepts within {{ \App\Support\Settings::get('host_response_window_hours') }} hours, or you are refunded in full.</li>
            @endif
            <li>The exact address appears on your trips page once the booking is confirmed.</li>
            <li>Show your check-in code to the host when you arrive.</li>
            <li>If anything is wrong, tell us within {{ \App\Support\Settings::get('problem_report_hours') }} hours of arriving and we hold the payout.</li>
        </ol>
    </div>

    <div class="mt-7 flex flex-wrap gap-3">
        <a href="{{ route('trips') }}" class="btn btn-primary">View your trip</a>
        <a href="{{ $booking->googleCalendarUrl() }}" target="_blank" rel="noopener" class="btn btn-outline">
            Add to Google Calendar
        </a>
        @foreach ($booking->invoices as $invoice)
            <a href="{{ route('invoices.show', $invoice) }}" target="_blank" class="btn btn-outline">
                {{ $invoice->type->label() }}
            </a>
        @endforeach
        <a href="{{ route('home') }}" class="btn btn-outline">Keep browsing</a>
    </div>

    <div class="mt-6">
        @include('partials.contact-buttons', [
            'reference' => $booking->reference, 'topic' => 'my booking', 'compact' => true,
        ])
        @include('partials.support-email', ['audience' => 'guest'])
    </div>
</div>
@endif
@endsection
