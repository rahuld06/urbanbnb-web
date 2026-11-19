@extends('layouts.app')
@section('title', 'Booking requests')

@section('content')
<h1 class="font-display text-[2rem] font-extrabold tracking-[-0.03em] text-ink">Booking requests</h1>
<p class="mt-2 max-w-[60ch]">Accepting moves the guest's money into safekeeping. You are paid 24 hours after they check in.</p>

<div class="mt-7 space-y-5">
    @forelse ($requests as $booking)
        <article class="card p-6">
            <div class="flex flex-wrap gap-6">
                <div class="min-w-[16rem] flex-1">
                    <h2 class="font-display text-[1.0625rem] font-bold text-ink">
                        {{ $booking->customer->name }}
                        @if ($booking->customer->is_identity_verified)
                            <span class="ml-2 rounded-full bg-brand-wash px-2 py-0.5 text-xs font-semibold text-brand-on">ID verified</span>
                        @endif
                    </h2>
                    <p class="mt-1 text-sm text-muted">{{ $booking->listing->title }}</p>
                    <p class="num mt-3">
                        {{ $booking->check_in_date->format('j M') }} to {{ $booking->check_out_date->format('j M Y') }},
                        {{ $booking->nights }} nights, {{ $booking->guests_count }} guests
                    </p>
                    <div class="mt-3">
                        @include('partials.contact-buttons', [
                            'reference' => $booking->reference, 'topic' => 'this booking request', 'compact' => true,
                        ])
                    </div>

                    @if ($booking->host_response_due_at)
                        <p class="num mt-1.5 text-sm text-vault">
                            Reply by {{ $booking->host_response_due_at->format('j M, H:i') }}
                        </p>
                    @endif
                </div>

                <div class="w-full sm:w-auto sm:text-right">
                    <p class="text-sm text-muted">You receive</p>
                    <p class="num font-display text-xl font-extrabold text-ink">
                        ₹{{ number_format(($booking->escrowTransaction->host_payout_minor ?? 0) / 100, 2) }}
                    </p>
                    @if ($booking->escrowTransaction)
                        <div class="mt-2">@include('partials.escrow-badge', ['status' => $booking->escrowTransaction->status->value])</div>
                    @endif
                    <div class="mt-4 flex flex-wrap gap-2 sm:justify-end">
                        <form method="POST" action="{{ route('host.requests.decline', $booking) }}">@csrf
                            <button class="btn btn-danger">Decline</button>
                        </form>
                        <form method="POST" action="{{ route('host.requests.approve', $booking) }}">@csrf
                            <button class="btn btn-primary">Accept booking</button>
                        </form>
                    </div>
                </div>
            </div>
        </article>
    @empty
        <div class="card p-12 text-center">
            <p class="font-display text-lg font-bold text-ink">Nothing waiting on you</p>
            <p class="mt-1 text-muted">New requests appear here, with 24 hours to accept or decline.</p>
        </div>
    @endforelse
</div>

<h2 class="mt-12 font-display text-xl font-bold text-ink">Arrivals</h2>
<p class="mt-1.5 max-w-[60ch] text-sm text-muted">Enter the guest's code when they arrive. That starts the 24-hour clock on your payout.</p>

<div class="mt-4 space-y-4">
    @forelse ($arrivals as $booking)
        <article class="card p-5 sm:p-6">
            <div class="flex flex-wrap items-center gap-5">
                <div class="min-w-[14rem] flex-1">
                    <p class="font-display font-bold text-ink">{{ $booking->customer->name }}</p>
                    <p class="num mt-1 text-sm text-muted">
                        {{ $booking->listing->title }}, arrives {{ $booking->check_in_date->format('j M Y') }}
                    </p>
                </div>
                <form method="POST" action="{{ route('host.bookings.check-in', $booking) }}" class="flex flex-1 gap-2 sm:flex-none">
                    @csrf
                    <input name="code" required placeholder="Guest code" class="field num flex-1 sm:w-48">
                    <button class="btn btn-primary">Check in</button>
                </form>
            </div>
        </article>
    @empty
        <div class="card p-10 text-center">
            <p class="text-muted">No confirmed arrivals yet.</p>
        </div>
    @endforelse
</div>
@endsection
