@extends('layouts.app')
@section('title', 'Your numbers')

@section('content')
@php($peak = max(1, $months->max('minor')))

<div class="mx-auto max-w-5xl">
    <h1 class="text-[26px] font-bold text-ink">Your numbers</h1>
    <p class="mt-2 text-[15px]">The last twelve months. Revenue is what reached you, after our commission.</p>

    {{-- Headline figures --}}
    <div class="mt-7 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([
            ['Revenue', '₹'.number_format($revenueMinor / 100), 'paid to you after commission'],
            ['Occupancy', $occupancy.'%', $nightsSold.' of '.$nightsAvailable.' nights sold'],
            ['ADR', '₹'.number_format($adrMinor / 100), 'average per night sold'],
            ['RevPAR', '₹'.number_format($revparMinor / 100), 'average per night available'],
        ] as $card)
            <div class="card p-5">
                <p class="text-xs font-bold uppercase tracking-wide text-muted">{{ $card[0] }}</p>
                <p class="num mt-2 text-2xl font-extrabold text-ink">{{ $card[1] }}</p>
                <p class="mt-1 text-xs text-muted">{{ $card[2] }}</p>
            </div>
        @endforeach
    </div>

    <p class="mt-3 text-xs text-muted">
        ADR counts only the nights you sold. RevPAR spreads the same revenue across every night the place
        was available, which is the number that shows whether the calendar is working.
    </p>

    {{-- Revenue by month --}}
    <section class="card mt-7 p-6">
        <h2 class="font-bold text-ink">Revenue by month</h2>

        <div class="mt-6 flex items-end gap-2" style="height:180px">
            @foreach ($months as $month)
                <div class="flex flex-1 flex-col items-center justify-end gap-2" style="height:100%">
                    <span class="num text-[10px] text-muted">
                        @if ($month['minor'] > 0) ₹{{ number_format($month['minor'] / 100000, 1) }}L @endif
                    </span>
                    <div class="w-full rounded-t bg-brand transition-all"
                         style="height: {{ max(2, round($month['minor'] / $peak * 130)) }}px"
                         title="{{ $month['full'] }}: ₹{{ number_format($month['minor'] / 100, 2) }}"></div>
                    <span class="text-[10px] text-muted">{{ $month['label'] }}</span>
                </div>
            @endforeach
        </div>
    </section>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        {{-- By listing --}}
        <section class="card p-6">
            <h2 class="font-bold text-ink">By place</h2>
            @forelse ($byListing as $row)
                <div class="mt-4 flex items-center justify-between gap-4 border-b border-line pb-3 last:border-0">
                    <div class="min-w-0">
                        <p class="truncate font-semibold text-ink">{{ $row['title'] }}</p>
                        <p class="num text-xs text-muted">{{ $row['bookings'] }} {{ Str::plural('booking', $row['bookings']) }}</p>
                    </div>
                    <p class="num shrink-0 font-bold text-ink">₹{{ number_format($row['minor'] / 100) }}</p>
                </div>
            @empty
                <p class="mt-3 text-sm text-muted">No places yet.</p>
            @endforelse
        </section>

        {{-- How you are doing --}}
        <section class="card p-6">
            <h2 class="font-bold text-ink">How you are doing</h2>
            <dl class="mt-4 space-y-3 text-sm">
                <div class="flex items-center justify-between">
                    <dt>Bookings</dt>
                    <dd class="num font-semibold text-ink">{{ $bookingCount }}</dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt>Rating</dt>
                    <dd class="num font-semibold text-ink">
                        @if ($reviewCount > 0)
                            <span class="text-gold">★</span> {{ number_format((float) $rating, 2) }}
                            <span class="text-muted">({{ $reviewCount }})</span>
                        @else
                            <span class="text-muted">No reviews yet</span>
                        @endif
                    </dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt>Requests answered in time</dt>
                    <dd class="num font-semibold {{ ($responseRate ?? 100) < 90 ? 'text-[#B3261E]' : 'text-ink' }}">
                        {{ $responseRate !== null ? $responseRate.'%' : '—' }}
                    </dd>
                </div>
                <div class="flex items-center justify-between">
                    <dt>Cancelled or declined</dt>
                    <dd class="num font-semibold text-ink">{{ $cancellationRate }}%</dd>
                </div>
            </dl>

            @if (($responseRate ?? 100) < 90)
                <p class="mt-4 rounded-xl bg-vault-wash px-4 py-3 text-sm text-vault">
                    Requests you do not answer within {{ \App\Support\Settings::get('host_response_window_hours') }} hours expire and the guest is refunded. Turning on
                    instant booking, or just answering faster, is the single biggest thing you can change.
                </p>
            @endif
        </section>
    </div>
</div>
@endsection
