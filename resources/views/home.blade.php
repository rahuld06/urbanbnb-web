@extends('layouts.app', ['structuredData' => \App\Support\Seo::organization()])
@section('title', 'Homestays and Holiday Rentals in Shillong | UrbanBNB')
@section('description', 'Book homestays and holiday rentals in Shillong. We hold your payment and pay the host '.\App\Support\PayoutTiming::afterShort().', and every host is verified before going live.')

@section('content')
@unless (request()->hasAny(['city', 'category', 'guests', 'adults', 'check_in']))
    {{-- Hero: a family arriving at a homestay. One clip for both themes: in the dark one a night
         tint is laid over it, with the porch and windows left lit. The clip has its own headline
         burnt in at the top, so the top fades into the sky and the page writes the headline. --}}
    <style>
        .home-scene { container-type:size; background:linear-gradient(#DFE3DE, #F5E6CB 45%); color:#0E3626; }
        .home-film { --h:max(100cqh, 56.25cqw); height:var(--h); width:calc(var(--h) * 16 / 9); left:calc((100cqw - var(--h) * 16 / 9) * .57);
                     -webkit-mask-image:linear-gradient(transparent 20%, #000 34%); mask-image:linear-gradient(transparent 20%, #000 34%); }
        @media (min-width:768px) { .home-film { --h:max(118cqh, 56.25cqw); } }
        html.dark .home-scene { color:#fff; background:
            radial-gradient(1.5px 1.5px at 12% 22%, #fff, transparent), radial-gradient(1px 1px at 22% 9%, #fff, transparent),
            radial-gradient(1.5px 1.5px at 83% 12%, #fff, transparent), radial-gradient(1px 1px at 91% 27%, #fff, transparent),
            radial-gradient(1px 1px at 70% 5%, #fff, transparent), radial-gradient(1px 1px at 6% 8%, #fff, transparent),
            linear-gradient(#0D1F2B, #1D3A49 45%); }
        html.dark .home-film video { filter:saturate(.8) brightness(.92); }
        html.dark .home-film::after { content:""; position:absolute; inset:0; mix-blend-mode:multiply;
            background:linear-gradient(#274A63, #3A6478 42%, #4B7478 62%, #38595A);
            --lit:radial-gradient(13% 24% at 56% 71%, transparent 10%, #000), radial-gradient(15% 17% at 70.5% 65.5%, transparent 15%, #000);
            -webkit-mask-image:var(--lit); -webkit-mask-composite:source-in; mask-image:var(--lit); mask-composite:intersect; }
    </style>
    <section class="relative -mx-4 sm:-mx-6 -mt-6 pb-6 sm:-mt-8 md:overflow-hidden md:pb-0 lg:-mx-10">
        <div class="home-scene relative isolate h-[400px] overflow-hidden text-center md:h-[44vw] md:max-h-[720px] md:min-h-[520px]">
            <div class="home-film absolute bottom-0 -z-10">
                <video id="home-film" src="{{ asset('home-arrival.mp4') }}?v=2" poster="{{ asset('home-arrival.webp') }}?v=2"
                       width="1024" height="576" muted loop playsinline preload="none" aria-hidden="true" tabindex="-1"
                       class="block h-full w-full object-cover"></video>
            </div>
            <h1 class="mx-auto max-w-[19ch] pt-7 text-balance text-[1.75rem] font-extrabold leading-[1.1] tracking-[-0.03em] md:text-4xl lg:max-w-none lg:text-5xl">
                Stay somewhere worth coming back to.
            </h1>
            <button id="home-film-pause" type="button" hidden aria-label="Pause the banner video"
                    class="absolute right-1 top-1 p-2.5 opacity-70 hover:opacity-100">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>
            </button>
        </div>
        {{-- The clip's end dissolves into its start, so it repeats without a jump. It waits for the page,
             and stays a picture for people who ask for less motion or less data. --}}
        <script>
            window.addEventListener('load', () => {
                if (matchMedia('(prefers-reduced-motion: reduce)').matches || navigator.connection?.saveData) return;
                const film = document.getElementById('home-film'), button = document.getElementById('home-film-pause');
                film.onplay = film.onpause = () => {
                    button.hidden = false;
                    button.setAttribute('aria-label', film.paused ? 'Play the banner video' : 'Pause the banner video');
                    button.querySelector('path').setAttribute('d', film.paused ? 'M8 5v14l11-7z' : 'M7 5h4v14H7zM13 5h4v14h-4z');
                };
                button.onclick = () => film.paused ? film.play().catch(() => {}) : film.pause();
                film.play().catch(() => {});
            });
        </script>

        {{-- Phone: one compact pill. Tapping it opens the full search, so the
             hero stays visible until someone actually wants to search. --}}
        <div id="search-pill" class="relative -mt-7 mx-4 md:hidden">
            <button type="button" id="search-open" aria-controls="hero-search" aria-expanded="false"
                    class="flex w-full items-center gap-3 rounded-full border border-line bg-white py-2.5 pl-2.5 pr-5 text-left shadow-panel">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand text-brand-on">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3">
                        <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/>
                    </svg>
                </span>
                <span class="min-w-0">
                    <span class="block text-sm font-bold text-ink">Where to?</span>
                    <span class="block truncate text-xs text-muted">Anywhere · Any week · Add guests</span>
                </span>
            </button>
        </div>

        {{-- Full search. Hidden on a phone until the pill is tapped; one row
             floating over the image from tablet width (and "desktop site" on a phone) up. --}}
        <form method="GET" action="{{ route('home') }}" id="hero-search"
              class="relative -mt-7 mx-3 hidden rounded-2xl bg-white p-2 shadow-panel sm:mx-4
                     md:absolute md:inset-x-4 md:bottom-6 md:mx-auto md:mt-0 md:block md:max-w-4xl md:rounded-full">
            <div class="flex items-center justify-between px-3 pb-1 pt-2 md:hidden">
                <span class="text-sm font-bold text-ink">Find a stay</span>
                <button type="button" id="search-close" class="grid h-8 w-8 place-items-center rounded-full hover:bg-shell" aria-label="Close search">
                    <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                </button>
            </div>

            <div class="grid grid-cols-2 gap-1.5 md:grid-cols-[1.3fr_1fr_1fr_0.8fr_auto] md:items-center md:gap-0 md:divide-x md:divide-line">
                <label class="col-span-2 block rounded-xl bg-shell/60 px-4 py-2.5 md:col-span-1 md:rounded-full md:bg-transparent md:hover:bg-shell">
                    <span class="label">Where</span>
                    <input type="search" name="q" value="{{ request('q') }}" maxlength="120" placeholder="Place, area or stay name"
                           class="w-full rounded border-0 bg-transparent p-0 text-sm text-ink placeholder:text-muted">
                    <select name="city" aria-label="City" class="w-full rounded border-0 bg-transparent p-0 text-sm text-ink">
                        <option value="">Anywhere in India</option>
                        @foreach ($cities as $city)
                            <option value="{{ $city }}" @selected(request('city') === $city)>{{ $city }}</option>
                        @endforeach
                    </select>
                    @include('partials.nearby-input')
                </label>

                <label class="block rounded-xl bg-shell/60 px-4 py-2.5 md:rounded-none md:bg-transparent md:hover:bg-shell">
                    <span class="label">Check in</span>
                    <input type="date" name="check_in" value="{{ request('check_in') }}"
                           class="num w-full min-w-0 rounded border-0 bg-transparent p-0 text-sm text-ink">
                </label>

                <label class="block rounded-xl bg-shell/60 px-4 py-2.5 md:rounded-none md:bg-transparent md:hover:bg-shell">
                    <span class="label">Check out</span>
                    <input type="date" name="check_out" value="{{ request('check_out') }}"
                           class="num w-full min-w-0 rounded border-0 bg-transparent p-0 text-sm text-ink">
                </label>

                <div class="col-span-2 block rounded-xl bg-shell/60 px-4 py-2.5 md:col-span-1 md:rounded-none md:bg-transparent md:hover:bg-shell">
                    <span class="label">Who</span>
                    @include('partials.guest-picker')
                    {{-- legacy guests param kept for back-compat --}}
                    <input type="hidden" name="guests" x-bind:value="$el.closest('form').querySelector('[name=adults]')?.value || 1"
                           class="num w-full border-0 bg-transparent p-0 text-sm text-ink focus:outline-none">
                </div>

                <div class="col-span-2 pt-1 md:col-span-1 md:border-0 md:pl-2 md:pt-0">
                    <button class="btn btn-primary w-full justify-center gap-2 md:h-12 md:w-12 md:rounded-full md:p-0" aria-label="Search">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="3">
                            <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/>
                        </svg>
                        <span class="md:hidden">Search</span>
                    </button>
                </div>
            </div>
        </form>
    </section>

    @push('scripts')
    <script>
      (() => {
        const pill = document.getElementById('search-pill');
        const form = document.getElementById('hero-search');
        const open = document.getElementById('search-open');
        const close = document.getElementById('search-close');
        if (!pill || !form || !open) return;
        open.addEventListener('click', () => {
          pill.classList.add('hidden');
          form.classList.remove('hidden');
          open.setAttribute('aria-expanded', 'true');
          form.querySelector('select')?.focus();
        });
        close?.addEventListener('click', () => {
          form.classList.add('hidden');
          pill.classList.remove('hidden');
          open.setAttribute('aria-expanded', 'false');
          open.focus();
        });
      })();
    </script>
    @endpush

    {{-- Trust strip, directly under the hero --}}
    <section class="-mx-4 sm:-mx-6 border-b border-line bg-white px-4 py-5 sm:px-6 lg:-mx-10 lg:px-10">
        <ul class="mx-auto max-w-5xl divide-y divide-line sm:grid sm:grid-cols-3 sm:divide-x sm:divide-y-0">
            @foreach ([
                [\App\Support\Settings::get('problem_report_hours').'h', 'to raise a problem after check-in', 'We hold the host\'s payout while we look into it'],
                ['100%', 'back if the host does not accept', 'Including our fee'],
                ['Every', 'host verified before going live', 'ID, PAN and proof of the property'],
            ] as $fact)
                <li class="grid grid-cols-[4.5rem_1fr] items-baseline gap-x-3 py-3 text-sm leading-snug first:pt-0 last:pb-0
                           sm:block sm:px-6 sm:py-0 sm:first:pl-0 sm:last:pr-0">
                    <span class="num block text-2xl font-extrabold leading-none text-brand-deep">{{ $fact[0] }}</span>
                    <span class="block sm:mt-2">
                        <span class="block font-semibold text-ink">{{ $fact[1] }}</span>
                        <span class="block text-muted">{{ $fact[2] }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </section>
@endunless

@if ($totalStays > 0)
    @include('partials.category-strip')
@endif

@php
    $nights = ($filters['check_in'] ?? null) && ($filters['check_out'] ?? null)
        ? \Carbon\Carbon::parse($filters['check_in'])->diffInDays($filters['check_out'])
        : null;

    // With the banner showing, its headline is the page's h1
    $headingTag = request()->hasAny(['city', 'category', 'guests', 'adults', 'check_in']) ? 'h1' : 'h2';
@endphp

<div class="mt-8 flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="text-[11px] font-bold uppercase tracking-[0.14em] text-brand-deep">
            @if (request()->hasAny(['city', 'category', 'guests', 'adults', 'check_in']))
                Search results
            @else
                Protected stays
            @endif
        </p>
        <{{ $headingTag }} class="mt-1.5 text-[26px] font-bold leading-tight text-ink">
            @if ($filters['city'] ?? null)
                Places in {{ $filters['city'] }}
            @elseif ($filters['category'] ?? null)
                {{ \App\Enums\ListingCategory::fromLegacy($filters['category'])?->label() ?? 'All stays' }}
            @else
                Find a stay
            @endif
        </{{ $headingTag }}>
        @if ($nights)
            <p class="num mt-1 text-sm text-muted">
                {{ $nights }} {{ Str::plural('night', $nights) }}, prices shown for the whole stay
            </p>
        @endif
    </div>

    @if ($totalStays > 0)
    <div class="flex flex-wrap items-center gap-3">
        @if (request()->hasAny(['city', 'category', 'guests', 'adults', 'check_in']))
            <a href="{{ route('home') }}" class="rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold shadow-pill hover:border-ink">
                Clear filters
            </a>
        @endif
        @include('partials.filters')
    </div>
    @endif
</div>

{{-- With no stay live anywhere, there is nothing to count, filter or map --}}
@if ($totalStays > 0)
<p class="num mt-2 text-sm text-muted">
    @php
        // Built in PHP rather than inline directives: Blade will not compile an
        // @ that sits directly after a word character, which silently leaves the
        // conditional open.
        $scope = ! request()->hasAny(['city', 'category', 'guests', 'adults', 'check_in']) && $totalCities > 1
            ? ' across '.$totalCities.' cities'
            : '';
        if (request()->filled('lat') && request()->filled('lng')) {
            $scope .= ', within '.(int) request('radius_km', 50).' km of you';
        }
    @endphp
    Showing {{ $listings->count() }} of {{ $listings->total() }}
    {{ Str::plural('stay', $listings->total()) }}{{ $scope }}.
    Cancellation terms and any deposit are shown on each stay.
</p>

<div class="mt-3">
    <button type="button" id="map-toggle" class="btn btn-outline text-sm" aria-expanded="false" aria-controls="stay-map">Show map</button>
    <div id="stay-map" class="skeleton mt-3 hidden h-[26rem] overflow-hidden rounded-2xl border border-line" role="region" aria-label="Map of stays"></div>
    <p id="stay-map-note" class="mt-1 hidden text-xs text-muted">Pins show the general area, not the exact address. Move the map to search that area.</p>
</div>
@endif

<div class="mt-6 grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
    @forelse ($listings as $listing)
        @php $total = $nights ? \App\Services\Escrow\PricingService::estimateTotal($listing->nightly_price_minor, $nights, $listing->cleaning_fee_minor) : null; @endphp
        <a href="{{ route('stays.show', $listing) }}" class="stay-card group block">
            <div class="card-img relative aspect-square">
                {{-- Swipeable strip of this listing's real photos --}}
                @if ($listing->photos->count() > 1)
                    <div class="photo-rail h-full" data-rail>
                        @foreach ($listing->photos->take(5) as $photo)
                            <div class="relative h-full w-full shrink-0 snap-center">
                                @include('partials.photo', ['photo' => $photo, 'eager' => $loop->parent->first && $loop->first])
                            </div>
                        @endforeach
                    </div>

                    <div class="pointer-events-none absolute inset-x-0 bottom-3 flex justify-center gap-1.5">
                        @foreach ($listing->photos->take(5) as $dot)
                            <span class="h-1.5 w-1.5 rounded-full bg-white/70 shadow" data-dot="{{ $loop->index }}"></span>
                        @endforeach
                    </div>

                    <button type="button" data-rail-prev aria-label="Previous photo"
                            class="absolute left-2 top-1/2 hidden -translate-y-1/2 rounded-full bg-white/90 p-1.5 shadow-pill group-hover:block">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true">
                            <path d="M15.4 7.4 14 6l-6 6 6 6 1.4-1.4L10.8 12l4.6-4.6Z"/>
                        </svg>
                    </button>
                    <button type="button" data-rail-next aria-label="Next photo"
                            class="absolute right-2 top-1/2 hidden -translate-y-1/2 rounded-full bg-white/90 p-1.5 shadow-pill group-hover:block">
                        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true">
                            <path d="M8.6 7.4 10 6l6 6-6 6-1.4-1.4 4.6-4.6-4.6-4.6Z"/>
                        </svg>
                    </button>
                @else
                    @include('partials.photo', ['eager' => $loop->first])
                @endif

                @include('partials.wishlist-button')

                @if ($listing->rating_avg >= 4.8 && $listing->rating_count > 20)
                    <span class="absolute left-3 top-3 flex items-center gap-1.5 rounded-full bg-clay-dark px-3 py-1 text-xs font-bold text-white shadow-pill">
                        <svg viewBox="0 0 24 24" class="h-3 w-3" fill="currentColor" aria-hidden="true">
                            <path d="m12 2 3 6.6 7 .9-5.1 4.8 1.3 7L12 17.9 5.8 21.3l1.3-7L2 9.5l7-.9L12 2Z"/>
                        </svg>
                        Guest favourite
                    </span>
                @endif
                <span class="absolute bottom-3 left-3 rounded-full bg-brand px-2.5 py-1 text-[11px] font-bold text-brand-on">
                    UrbanBNB Protection
                </span>
            </div>

            <div class="mt-3">
                <div class="flex items-start gap-2">
                    <h2 class="flex-1 text-[15px] font-semibold leading-snug text-ink">
                        {{ ucfirst(str_replace('_', ' ', $listing->category->value)) }} in {{ $listing->locality ?: $listing->city }}
                    </h2>
                    @if ($listing->rating_count)
                        <span class="num flex shrink-0 items-center gap-1 text-sm font-semibold text-ink">
                            <svg viewBox="0 0 24 24" class="h-3.5 w-3.5 text-gold" fill="currentColor" aria-hidden="true">
                                <path d="m12 2 3 6.6 7 .9-5.1 4.8 1.3 7L12 17.9 5.8 21.3l1.3-7L2 9.5l7-.9L12 2Z"/>
                            </svg>
                            {{ number_format((float) $listing->rating_avg, 2) }}
                        </span>
                    @endif
                </div>
                <p class="mt-0.5 truncate text-sm text-muted">{{ $listing->title }}</p>
                <p class="mt-0.5 text-sm text-muted">Sleeps {{ $listing->max_guests }}</p>
                <p class="mt-1.5 text-[15px] text-ink">
                    @if ($total)
                        <span class="num font-semibold">₹{{ number_format($total / 100) }}</span>
                        <span class="text-muted">for {{ $nights }} {{ Str::plural('night', $nights) }}</span>
                    @else
                        <span class="num text-[15px] font-bold text-forest">₹{{ number_format($listing->nightly_price_minor / 100) }}</span>
                        <span class="text-muted">for 1 night</span>
                    @endif
                </p>
            </div>
        </a>
    @empty
        <div class="col-span-full py-16 text-center">
            <svg viewBox="0 0 120 96" class="mx-auto h-28 w-36" fill="none" aria-hidden="true">
                <ellipse cx="60" cy="86" rx="38" ry="5" fill="#EBEBEB"/>
                <path d="M26 54 60 28l34 26v28a4 4 0 0 1-4 4H30a4 4 0 0 1-4-4V54Z" fill="#F2F7F3" stroke="#C9D8CD" stroke-width="2"/>
                <path d="M20 56 60 24l40 32" stroke="#16C047" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                <rect x="52" y="64" width="16" height="22" rx="2" fill="#fff" stroke="#C9D8CD" stroke-width="2"/>
                <circle cx="84" cy="34" r="13" fill="#fff" stroke="#16C047" stroke-width="3"/>
                <path d="m93 43 9 9" stroke="#16C047" stroke-width="3" stroke-linecap="round"/>
            </svg>
            @if ($totalStays === 0)
                <p class="mt-6 text-lg font-bold text-ink">New stays in the Northeast are coming soon</p>
                <p class="mx-auto mt-1 max-w-[42ch] text-muted">
                    Have a spare room, a cottage or a homestay? List it for free.
                </p>
                <a href="{{ route('host.landing') }}" class="btn btn-primary mt-6">List your place</a>
            @else
                <p class="mt-6 text-lg font-bold text-ink">No stays match your search</p>
                <p class="mx-auto mt-1 max-w-[42ch] text-muted">
                    Try different dates, fewer guests, or clear the filters to see everywhere we have places.
                </p>
                <a href="{{ route('home') }}" class="btn btn-outline mt-6">Show all stays</a>
            @endif
        </div>
    @endforelse
</div>

<div class="mt-10">{{ $listings->links() }}</div>

<section class="-mx-4 sm:-mx-6 mt-16 bg-brand-wash px-4 py-12 sm:px-6 sm:py-14 lg:-mx-10 lg:px-10">
    <div class="mx-auto max-w-6xl">
        <div class="grid gap-x-12 gap-y-5 md:grid-cols-2 md:items-end">
            <div>
                <p class="inline-flex items-center gap-2 rounded-full bg-white px-3.5 py-1.5 text-xs font-bold text-brand-on">
                    <span class="h-1.5 w-1.5 rounded-full bg-brand"></span>
                    UrbanBNB Protection
                </p>

                <h2 class="mt-5 max-w-[16ch] text-[32px] font-extrabold leading-[1.1] tracking-[-0.02em] text-forest sm:text-[38px]">
                    Your money stays with us until after your stay.
                </h2>
            </div>

            <div>
                <p class="max-w-[50ch] text-[15px] leading-relaxed text-body">
                    Paying a stranger in advance for a place you have never seen is the weak point in every
                    rental site. We hold the payment instead, and release it {{ \App\Support\PayoutTiming::after() }}.
                    The host earns by delivering what they advertised.
                </p>

                {{-- Real figures, taken from the database --}}
                @if ($totalStays > 0)
                <dl class="mt-5 flex flex-wrap gap-x-10 gap-y-3">
                    <div>
                        <dt class="num text-2xl font-extrabold text-forest">{{ $totalStays }}</dt>
                        <dd class="text-sm text-body">
                            {{ Str::plural('place', $totalStays) }} live, each reviewed by a person
                        </dd>
                    </div>
                    <div>
                        <dt class="num text-2xl font-extrabold text-forest">{{ $totalCities }}</dt>
                        <dd class="text-sm text-body">
                            {{ Str::plural('city', $totalCities) }} across India
                        </dd>
                    </div>
                </dl>
                @endif
            </div>
        </div>

        {{-- The four steps on one line: down the page on a phone, across it from tablet width --}}
        <ol class="mt-10 md:mt-12 md:grid md:grid-cols-4 md:gap-6">
            @foreach ([
                ['You pay when you book', 'We hold the full amount. The host sees a confirmed booking, not your money.'],
                ['The host confirms', 'Within '.\App\Support\Settings::get('host_response_window_hours').' hours, or the request expires and you are refunded in full.'],
                [\App\Support\PayoutTiming::fromCheckOut() ? 'You stay' : 'You check in', 'If the place is not as described, tell us within '.\App\Support\Settings::get('problem_report_hours').' hours of check-in and we hold the payout.'],
                ['The host is paid', ucfirst(\App\Support\PayoutTiming::afterShort()).', straight to their verified bank account.'],
            ] as $step)
                <li class="relative flex gap-4 pb-8 last:pb-0 md:block md:pb-0">
                    @unless ($loop->last)
                        <span class="absolute bottom-0 left-[1.0625rem] top-9 w-0.5 bg-brand
                                     md:-right-6 md:bottom-auto md:left-9 md:top-[1.0625rem] md:h-0.5 md:w-auto" aria-hidden="true"></span>
                    @endunless
                    {{-- Not text-brand-on, which the dark theme lightens inside this band --}}
                    <span class="num grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brand text-sm font-bold text-[#04280F]">
                        {{ $loop->iteration }}
                    </span>
                    <div class="pt-1.5 md:pt-4">
                        <p class="font-bold text-ink">{{ $step[0] }}</p>
                        <p class="mt-1 max-w-[42ch] text-sm text-body">{{ $step[1] }}</p>
                    </div>
                </li>
            @endforeach
        </ol>

        <a href="{{ route('page', 'how-urbanbnb-protection-works') }}" class="btn btn-primary mt-10">
            How the protection works
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true">
                <path d="M8.6 7.4 10 6l6 6-6 6-1.4-1.4 4.6-4.6-4.6-4.6Z"/>
            </svg>
        </a>
    </div>
</section>
@endsection

@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">
<script>
  // Map view: loads pins for whatever area is on screen, using the same filters as the list.
  // Google Maps when a key is configured (config/maps.php), OpenStreetMap otherwise.
  (() => {
    const btn = document.getElementById('map-toggle');
    const box = document.getElementById('stay-map');
    const note = document.getElementById('stay-map-note');
    if (!btn || !box) return;
    const GOOGLE_KEY = @json(config('maps.google_key'));
    const MAP_ID = @json(config('maps.google_map_id'));
    const START = { lat: 25.5, lng: 91.9, zoom: 7 };   // north-east India
    let started = false, timer = null, draw = null, bounds = null, refresh = null;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const rupees = minor => '₹' + Math.round(minor / 100).toLocaleString('en-IN');
    const popup = pin => '<a href="/stays/' + encodeURIComponent(pin.id) + '" style="display:block;max-width:220px;color:inherit;text-decoration:none">'
      + (pin.photo ? '<img src="' + esc(pin.photo) + '" alt="" style="width:100%;height:110px;object-fit:cover;border-radius:8px;margin-bottom:6px">' : '')
      + '<strong>' + esc(pin.title) + '</strong><br><span style="color:#6A6A6A">' + esc(pin.area) + '</span><br>'
      + '<strong>' + rupees(pin.nightly_price_minor) + '</strong> a night</a>';

    // Every filter the list uses also narrows the map (the API accepts them all).
    const query = () => {
      const p = new URLSearchParams(location.search);
      const keep = new URLSearchParams();
      ['q','city','category','check_in','check_out','guests','adults','children','pets','price_min','price_max',
       'bedrooms','beds','bathrooms','instant_book','rating_min'].forEach(k => p.get(k) && keep.set(k, p.get(k)));
      p.getAll('amenities[]').forEach(a => keep.append('amenities[]', a));
      keep.set('bounds', bounds().map(n => n.toFixed(5)).join(','));
      return keep;
    };

    const load = async () => {
      box.classList.remove('skeleton');   // the map is on screen now
      try {
        const res = await fetch('/api/v1/listings/map?' + query(), {headers: {Accept: 'application/json'}});
        if (!res.ok) return;
        draw((await res.json()).pins);
      } catch (e) { /* the list still works without the map */ }
    };
    const later = () => { clearTimeout(timer); timer = setTimeout(load, 350); };
    const here = () => {
      const p = new URLSearchParams(location.search);
      const lat = parseFloat(p.get('lat')), lng = parseFloat(p.get('lng'));
      return isNaN(lat) || isNaN(lng) ? null : { lat, lng };
    };

    // ── Google Maps ──
    const startGoogle = async () => {
      const { Map, InfoWindow } = await google.maps.importLibrary('maps');
      const centre = here();
      const map = new Map(box, {
        center: centre || { lat: START.lat, lng: START.lng }, zoom: centre ? 11 : START.zoom,
        mapId: MAP_ID || undefined, clickableIcons: false, streetViewControl: false, mapTypeControl: false,
        gestureHandling: 'cooperative',   // one finger scrolls the page on phones; two move the map
      });
      const info = new InfoWindow();
      let markers = [];
      let Advanced = null;
      if (MAP_ID) {
        try { Advanced = (await google.maps.importLibrary('marker')).AdvancedMarkerElement; } catch (e) { Advanced = null; }
      }
      bounds = () => { const b = map.getBounds(); return [b.getSouthWest().lat(), b.getSouthWest().lng(), b.getNorthEast().lat(), b.getNorthEast().lng()]; };
      const open = (marker, pin) => { info.setContent(popup(pin)); info.open({ map, anchor: marker }); };
      draw = pins => {
        markers.forEach(m => (Advanced ? (m.map = null) : m.setMap(null)));
        markers = pins.map(pin => {
          const position = { lat: pin.lat, lng: pin.lng };
          let marker;
          if (Advanced) {
            const tag = document.createElement('div');
            tag.textContent = rupees(pin.nightly_price_minor);
            tag.style.cssText = 'background:#fff;color:#1A1A1A;font:700 12px Figtree,system-ui,sans-serif;padding:5px 9px;border-radius:999px;box-shadow:0 1px 4px rgba(0,0,0,.3)';
            marker = new Advanced({ map, position, content: tag, title: pin.title });
          } else {
            marker = new google.maps.Marker({ map, position, title: pin.title,
              label: { text: rupees(pin.nightly_price_minor), fontSize: '11px', fontWeight: '700' } });
          }
          marker.addListener('click', () => open(marker, pin));
          return marker;
        });
      };
      refresh = () => google.maps.event.trigger(map, 'resize');
      map.addListener('idle', later);
    };

    // ── OpenStreetMap (no key) ──
    const startLeaflet = () => {
      const map = L.map(box).setView([START.lat, START.lng], START.zoom);
      L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 18,
        attribution: '&copy; OpenStreetMap contributors'}).addTo(map);
      const layer = L.layerGroup().addTo(map);
      const centre = here();
      if (centre) map.setView([centre.lat, centre.lng], 10);
      bounds = () => { const b = map.getBounds(); return [b.getSouth(), b.getWest(), b.getNorth(), b.getEast()]; };
      draw = pins => { layer.clearLayers(); pins.forEach(pin => L.marker([pin.lat, pin.lng]).addTo(layer).bindPopup(popup(pin))); };
      refresh = () => map.invalidateSize();
      map.on('moveend', later);
      load();
    };

    const loadScript = (src, onload) => {
      const s = document.createElement('script');
      s.src = src; s.async = true; s.onload = onload;
      // If Google cannot load (bad key, blocked), fall back to OpenStreetMap.
      s.onerror = () => { if (src.includes('googleapis')) loadScript('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', startLeaflet); };
      document.head.appendChild(s);
    };

    btn.addEventListener('click', () => {
      const open = box.classList.toggle('hidden') === false;
      note.classList.toggle('hidden', !open);
      btn.textContent = open ? 'Hide map' : 'Show map';
      btn.setAttribute('aria-expanded', open);
      if (!open) return;
      if (started) { refresh && refresh(); return; }
      started = true;
      if (GOOGLE_KEY) {
        // Google calls this once the API is ready. The script's own load event fires
        // too early: importLibrary only exists after Google's follow-up files arrive.
        window.ubnbHomeMapsReady = () => startGoogle().catch(() => {
          box.innerHTML = ''; loadScript('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', startLeaflet);
        });
        loadScript('https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(GOOGLE_KEY)
          + '&v=weekly&loading=async&region=IN&language=en-IN&callback=ubnbHomeMapsReady', null);
      } else {
        loadScript('https://unpkg.com/leaflet@1.9.4/dist/leaflet.js', startLeaflet);
      }
    });
  })();
</script>

<script>
    // Photo rails on the cards: arrows, and dots that follow the scroll.
    document.querySelectorAll('[data-rail]').forEach((rail) => {
        const card = rail.closest('a');
        const dots = card.querySelectorAll('[data-dot]');

        const step = (direction) => rail.scrollBy({ left: direction * rail.clientWidth, behavior: 'smooth' });

        card.querySelector('[data-rail-prev]')?.addEventListener('click', (event) => {
            event.preventDefault();
            step(-1);
        });
        card.querySelector('[data-rail-next]')?.addEventListener('click', (event) => {
            event.preventDefault();
            step(1);
        });

        rail.addEventListener('scroll', () => {
            const index = Math.round(rail.scrollLeft / rail.clientWidth);
            dots.forEach((dot, i) => {
                dot.classList.toggle('bg-white', i === index);
                dot.classList.toggle('bg-white/70', i !== index);
            });
        }, { passive: true });
    });
</script>
@endpush
