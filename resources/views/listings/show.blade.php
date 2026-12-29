@extends('layouts.app', ['structuredData' => \App\Support\Seo::breadcrumb($listing->title, route('stays.show', $listing))])
@section('title', \App\Support\Seo::stayTitle($listing))
@section('description', \App\Support\Seo::stayDescription($listing))
@if ($listing->photos->isNotEmpty())
    @section('share_image', \Illuminate\Support\Facades\Storage::disk('public')->url($listing->photos->first()->path))
@endif

@section('content')
@if ($isPreview ?? false)
    <div class="mb-6 rounded-xl border border-vault/40 bg-vault-wash px-4 py-3 text-sm text-vault">
        <span class="font-semibold">Preview.</span>
        This place is {{ str_replace('_', ' ', $listing->status->value) }} and is not visible to guests yet.
    </div>
@endif

<h1 class="text-[26px] font-bold leading-tight text-ink">{{ $listing->title }}</h1>

@if($listing->requiresIlp())
<div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 flex items-start gap-3 mb-4">
    <svg class="w-5 h-5 text-amber-500 mt-0.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M12 2a10 10 0 100 20A10 10 0 0012 2z"/></svg>
    <div>
        <p class="font-semibold text-amber-800 text-sm">Inner Line Permit (ILP) Required</p>
        <p class="text-amber-700 text-sm mt-0.5">
            {{ ucfirst($listing->state) }} requires an Inner Line Permit for visitors from outside the state.
            @php $ilpUrl = \App\Models\PlatformSetting::find('ilp_apply_url_' . strtolower($listing->state))?->value['v'] ?? 'https://www.manipurilp.com'; @endphp
            <a href="{{ $ilpUrl }}" target="_blank" rel="noopener" class="underline font-medium">Apply for ILP →</a>
        </p>
    </div>
</div>
@endif

<p class="num mt-1.5 flex flex-wrap items-center gap-x-2 text-sm text-ink">
    @if ($listing->rating_count)
        <span>★ {{ number_format((float) $listing->rating_avg, 2) }}</span>
        <span class="text-muted">·</span>
        <span class="underline">{{ $listing->rating_count }} {{ \Illuminate\Support\Str::plural('review', $listing->rating_count) }}</span>
        <span class="text-muted">·</span>
    @endif
    <span class="underline">{{ $listing->locality ? $listing->locality.', ' : '' }}{{ $listing->city }}, {{ $listing->state }}</span>
</p>

<div class="relative">
    @include('partials.gallery')
    @include('partials.wishlist-button')
</div>

<div class="mt-8 grid gap-12 lg:grid-cols-[1.4fr_0.6fr]">
    <div>
        <div class="flex flex-wrap items-start gap-4 border-b border-line pb-6">
            <div>
                <h2 class="text-xl font-bold text-ink">
                    {{ ucfirst(str_replace('_', ' ', $listing->category->value)) }} hosted by
                    {{ $listing->host->hostProfile->display_name ?? $listing->host->name }}
                </h2>
                <p class="num mt-1 text-sm text-muted">
                    {{ $listing->max_guests }} guests · {{ $listing->bedrooms }} bedrooms ·
                    {{ $listing->beds }} beds · {{ (float) $listing->bathrooms }} bathrooms
                </p>
            </div>
            <span class="ml-auto grid h-12 w-12 place-items-center rounded-full bg-ink text-lg font-bold text-white">
                {{ Str::upper(Str::substr($listing->host->hostProfile->display_name ?? $listing->host->name, 0, 1)) }}
            </span>
        </div>

        <div class="border-b border-line py-6">
            <div class="flex gap-4">
                <svg viewBox="0 0 24 24" class="mt-0.5 h-6 w-6 shrink-0 text-brand" fill="currentColor" aria-hidden="true">
                    <path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5l-8-3Zm-1 14-4-4 1.4-1.4L11 13.2l4.6-4.6L17 10l-6 6Z"/>
                </svg>
                <div>
                    <p class="font-semibold text-ink">Covered by UrbanBNB Protection</p>
                    <p class="mt-1 text-sm">
                        We keep the money until {{ \App\Support\PayoutTiming::after() }}. If you cancel, this stay's
                        policy decides your refund: {{ \App\Services\Cancellation\CancellationTiers::find($listing->cancellation_policy)['summary'] }}
                    </p>
                </div>
            </div>
        </div>

        <div class="border-b border-line py-6">
            <p class="max-w-[68ch] leading-relaxed">{{ $listing->description }}</p>
        </div>

        @if ($listing->amenities)
            <div class="border-b border-line py-6">
                <h2 class="text-xl font-bold text-ink">What this place offers</h2>
                <ul class="mt-5 grid gap-4 sm:grid-cols-2">
                    @foreach ($listing->amenities as $amenity)
                        <li>@include('partials.amenity', ['amenity' => $amenity])</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @include('partials.availability-calendar')

        @include('partials.reviews')

        {{-- Host card --}}
        <div class="border-t border-line py-8">
            <div class="rounded-2xl bg-white p-6 shadow-pill">
                <div class="flex flex-wrap items-start gap-5">
                    <span class="grid h-14 w-14 shrink-0 place-items-center rounded-full bg-brand-wash text-xl font-bold text-brand-on">
                        {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($listing->host->name ?? 'H', 0, 1)) }}
                    </span>

                    <div class="min-w-[14rem] flex-1">
                        <h2 class="text-lg font-bold text-ink">
                            Hosted by {{ $listing->host->hostProfile->display_name ?? $listing->host->name }}
                        </h2>
                        <p class="num mt-1 text-sm text-muted">
                            @if ($listing->rating_count > 0)
                                {{ $listing->rating_count }} {{ \Illuminate\Support\Str::plural('review', $listing->rating_count) }} ·
                            @endif
                            Joined {{ $listing->host->created_at->format('F Y') }}
                        </p>

                        <div class="mt-3 flex flex-wrap gap-2">
                            @if ($listing->host->is_identity_verified)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-wash px-3 py-1 text-xs font-semibold text-brand-on">
                                    <svg viewBox="0 0 24 24" class="h-3.5 w-3.5" fill="currentColor" aria-hidden="true">
                                        <path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5l-8-3Zm-1.2 13.4-3.3-3.3 1.4-1.4 1.9 1.9 4.4-4.4 1.4 1.4-5.8 5.8Z"/>
                                    </svg>
                                    Identity verified
                                </span>
                            @endif
                            @if ($listing->host->hostProfile?->is_bank_mandate_verified)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-shell px-3 py-1 text-xs font-semibold text-ink">
                                    Payout account verified
                                </span>
                            @endif
                            @if ($listing->instant_book)
                                <span class="inline-flex items-center gap-1.5 rounded-full bg-shell px-3 py-1 text-xs font-semibold text-ink">
                                    Books instantly
                                </span>
                            @endif
                        </div>

                        @if ($listing->host->hostProfile?->bio)
                            <p class="mt-4 text-[15px] leading-relaxed">{{ $listing->host->hostProfile->bio }}</p>
                        @endif
                    </div>

                    <div class="w-full sm:w-auto">
                        @include('partials.contact-buttons', ['topic' => 'this listing', 'compact' => true])
                        <p class="mt-2 max-w-[22ch] text-xs text-muted">
                            Messages go through us, so neither of you shares a phone number.
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <div class="py-6">
            <h2 class="text-xl font-bold text-ink">Where you will be</h2>
            <p class="mt-1 mb-4">
                {{ $listing->locality ? $listing->locality.', ' : '' }}{{ $listing->city }}, {{ $listing->state }}
            </p>
            @if ($showExactLocation)
                <p class="mb-4 rounded-lg bg-brand-wash px-4 py-3 text-sm text-brand-on">
                    Your booking is confirmed, so here is the full address: {{ $listing->fullAddress() }}
                </p>
            @endif
            @include('partials.map', ['listing' => $listing, 'exact' => $showExactLocation])
            @if ($guide = \App\Support\ArrivalGuide::cityGuide($listing))
                <p class="mt-4 text-sm"><a href="{{ route('page', $guide) }}" class="font-semibold underline">{{ $guide->title }}</a></p>
            @endif
        </div>
    </div>

    {{-- Reserve card --}}
    <aside id="reserve" class="scroll-mt-28 lg:sticky lg:top-28 lg:h-fit">
        <div class="rounded-xl border border-line p-6 shadow-panel">
            <p class="flex items-baseline gap-1.5">
                <span class="num text-[22px] font-semibold text-ink">₹{{ number_format($listing->nightly_price_minor / 100) }}</span>
                <span class="text-muted">night</span>
            </p>

            <form method="GET" action="{{ route('stays.show', $listing) }}" class="mt-4">
                <div class="overflow-hidden rounded-lg border border-line">
                    <div class="grid grid-cols-2 divide-x divide-line border-b border-line">
                        <label class="px-3 py-2.5">
                            <span class="label">Check in</span>
                            <input type="date" name="check_in" id="check-in" required value="{{ $dates['check_in'] ?? '' }}"
                                   min="{{ now()->toDateString() }}" class="num w-full border-0 p-0 text-sm focus:outline-none">
                        </label>
                        <label class="px-3 py-2.5">
                            <span class="label">Check out</span>
                            <input type="date" name="check_out" id="check-out" required value="{{ $dates['check_out'] ?? '' }}"
                                   min="{{ now()->addDay()->toDateString() }}" class="num w-full border-0 p-0 text-sm focus:outline-none">
                        </label>
                    </div>
                    @if ($units->count() > 1)
                        <label class="block border-b border-line px-3 py-2.5">
                            <span class="label">Room</span>
                            <select name="unit_id" required class="w-full border-0 bg-transparent p-0 text-sm focus:outline-none">
                                <option value="" @selected(! $selectedUnit)>Choose a room</option>
                                @foreach ($units as $u)
                                    <option value="{{ $u->id }}" @selected($selectedUnit?->id === $u->id)>
                                        {{ $u->name }} · up to {{ $u->max_guests }} · ₹{{ number_format($u->priceMinor($listing) / 100) }}/night
                                    </option>
                                @endforeach
                            </select>
                        </label>
                    @elseif ($units->count() === 1)
                        <input type="hidden" name="unit_id" value="{{ $units->first()->id }}">
                    @endif
                    <label class="block px-3 py-2.5">
                        <span class="label">Guests</span>
                        <input type="number" name="guests" min="1" max="{{ $listing->max_guests }}"
                               value="{{ max(1, (int) ($dates['guests'] ?? 1)) }}" class="num w-full border-0 p-0 text-sm focus:outline-none">
                    </label>
                </div>
                <button class="btn btn-outline mt-3 w-full">Check availability</button>
            </form>

            @if ($quote)
                @if ($isPreview ?? false)
                    <p class="mt-4 rounded-lg bg-vault-wash px-4 py-3 text-sm text-vault">
                        Not bookable until it is approved.
                    </p>
                @elseif (! $available)
                    <p class="mt-4 rounded-lg bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]">
                        These dates are booked. Try different dates.
                    </p>
                @elseif (auth()->check() && auth()->id() === $listing->host_id)
                    <p class="mt-4 rounded-lg bg-shell px-4 py-3 text-sm text-muted">This is your own listing.</p>
                @elseif (auth()->guest())
                    <a href="{{ route('login') }}" class="btn btn-primary mt-4 w-full">Log in to reserve</a>
                @else
                    <form method="POST" action="{{ route('bookings.store', $listing) }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="check_in" value="{{ $dates['check_in'] }}">
                        <input type="hidden" name="check_out" value="{{ $dates['check_out'] }}">
                        <input type="hidden" name="guests" value="{{ max(1, (int) ($dates['guests'] ?? 1)) }}">
                        @if ($selectedUnit)
                            <input type="hidden" name="unit_id" value="{{ $selectedUnit->id }}">
                        @endif
                        <button class="btn btn-primary w-full">Reserve</button>
                    </form>
                @endif

                <p class="mt-3 text-center text-sm text-muted">The host is not paid until {{ \App\Support\PayoutTiming::after() }}</p>

                <div class="mt-5 space-y-3 text-[15px]">
                    <div class="flex justify-between">
                        <span class="underline">₹{{ number_format($quote->nightlyRateMinor / 100) }} × {{ $quote->nights }} nights</span>
                        <span class="num">₹{{ number_format($quote->subtotalMinor / 100) }}</span>
                    </div>

                    @foreach ($quote->adjustments as $adjustment)
                        <div class="flex justify-between text-sm text-muted">
                            <span>{{ $adjustment['label'] }}</span>
                            <span class="num">{{ $adjustment['change'] }} per night</span>
                        </div>
                    @endforeach
                    @if ($quote->extraGuestFeeMinor > 0)
                        <div class="flex justify-between">
                            <span class="underline">{{ $quote->extraGuests }} extra {{ \Illuminate\Support\Str::plural('guest', $quote->extraGuests) }}</span>
                            <span class="num">₹{{ number_format($quote->extraGuestFeeMinor / 100) }}</span>
                        </div>
                    @endif
                    <div class="flex justify-between">
                        <span class="underline">Cleaning fee</span>
                        <span class="num">₹{{ number_format($quote->cleaningFeeMinor / 100) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="underline">UrbanBNB Protection fee</span>
                        <span class="num">₹{{ number_format($quote->guestServiceFeeMinor / 100) }}</span>
                    </div>
                    @if ($quote->securityDepositMinor > 0)
                        <div class="flex justify-between">
                            <span class="underline">Refundable security deposit</span>
                            <span class="num">₹{{ number_format($quote->securityDepositMinor / 100) }}</span>
                        </div>
                    @endif
                </div>
                @if ($quote->securityDepositMinor > 0)
                    <p class="mt-2 text-xs text-muted">The deposit is returned after check-out unless the host reports damage.</p>
                @endif
                <div class="mt-4 flex justify-between border-t border-line pt-4 font-semibold text-ink">
                    <span>Total</span>
                    <span class="num">₹{{ number_format($quote->totalMinor / 100) }}</span>
                </div>
            @else
                <p class="mt-4 text-center text-sm text-muted">Add dates to see the full price</p>
            @endif
        </div>

        @include('listings.partials.policies', ['listing' => $listing])

        <ol class="thread mt-6 text-sm">
            <li data-state="done"><p class="font-semibold text-ink">We hold your payment</p></li>
            <li><p class="font-semibold text-ink">{{ \App\Support\PayoutTiming::fromCheckOut() ? 'You stay' : 'You check in' }}</p><p class="text-muted">Tell us about any problem within {{ \App\Support\Settings::get('problem_report_hours') }} hours of check-in</p></li>
            <li><p class="font-semibold text-ink">The host is paid</p></li>
        </ol>
    </aside>
</div>
{{-- Phones: price and CTA pinned to the bottom, like every travel app --}}
@if (! ($isPreview ?? false))
    <div class="glass fixed inset-x-0 bottom-0 z-40 border-x-0 border-b-0 px-5 py-3 lg:hidden">
        <div class="flex items-center gap-4">
            <div class="min-w-0 flex-1">
                <p class="num text-[17px] font-bold text-ink">
                    @if ($quote)
                        ₹{{ number_format($quote->totalMinor / 100) }}
                        <span class="text-sm font-normal text-muted">total</span>
                    @else
                        ₹{{ number_format($listing->nightly_price_minor / 100) }}
                        <span class="text-sm font-normal text-muted">night</span>
                    @endif
                </p>
                @if ($listing->rating_count)
                    <p class="num text-xs text-muted">★ {{ number_format((float) $listing->rating_avg, 2) }}</p>
                @endif
            </div>
            <a href="#reserve" class="btn btn-primary">{{ $quote ? 'Reserve' : 'Check dates' }}</a>
        </div>
    </div>
    {{-- Clearance so the bar never covers the footer --}}
    <div class="h-20 lg:hidden"></div>
@endif

@endsection
