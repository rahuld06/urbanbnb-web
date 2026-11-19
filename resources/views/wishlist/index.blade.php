@extends('layouts.app')
@section('title', 'Saved places')

@section('content')
<div class="mx-auto max-w-[1280px]">
    <h1 class="text-[26px] font-bold text-ink">Saved places</h1>

    @if ($listings->isEmpty())
        <div class="py-16 text-center">
            <svg viewBox="0 0 120 96" class="mx-auto h-28 w-36" fill="none" aria-hidden="true">
                <ellipse cx="60" cy="86" rx="32" ry="5" fill="#EBEBEB"/>
                <path d="M60 78 36 55a12 12 0 0 1 17-17l7 7 7-7a12 12 0 0 1 17 17L60 78Z"
                      fill="#FDE8EC" stroke="#F3B7C4" stroke-width="2"/>
                <path d="M46 44a7 7 0 0 1 10-3" stroke="#fff" stroke-width="3" stroke-linecap="round"/>
            </svg>
            <p class="mt-6 text-lg font-bold text-ink">Nothing saved yet</p>
            <p class="mx-auto mt-1 max-w-[42ch] text-muted">
                Tap the heart on any place and it waits for you here.
            </p>
            <a href="{{ route('home') }}" class="btn btn-primary mt-6">Browse stays</a>
        </div>
    @else
        <p class="mt-1 text-muted">{{ $listings->count() }} {{ Str::plural('place', $listings->count()) }}</p>

        <div class="mt-7 grid gap-x-6 gap-y-9 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($listings as $listing)
                <a href="{{ route('stays.show', $listing) }}" class="stay-card group block">
                    <div class="card-img relative aspect-square">
                        @include('partials.photo', ['eager' => $loop->first])
                        @include('partials.wishlist-button', ['saved' => $listings->pluck('id')->all()])
                        <span class="absolute bottom-3 left-3 rounded-full bg-brand px-2.5 py-1 text-[11px] font-bold text-brand-on">
                            UrbanBNB Protection
                        </span>
                    </div>

                    <div class="mt-3">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-semibold text-ink">{{ $listing->title }}</p>
                            @if ($listing->rating_count > 0)
                                <span class="num flex shrink-0 items-center gap-1 text-sm font-semibold text-ink">
                                    <span class="text-gold">★</span>
                                    {{ number_format((float) $listing->rating_avg, 2) }}
                                </span>
                            @endif
                        </div>
                        <p class="text-sm text-muted">{{ $listing->area }}</p>
                        <p class="num mt-1">
                            <span class="font-bold text-forest">₹{{ number_format($listing->nightly_price_minor / 100) }}</span>
                            <span class="text-muted">for 1 night</span>
                        </p>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</div>
@endsection
