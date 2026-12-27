@extends('layouts.app')
@section('title', 'UrbanBNB — holiday rentals with UrbanBNB Protection')

@section('content')
@unless (request()->hasAny(['city', 'category', 'guests', 'adults', 'check_in']))
    {{-- Hero: the banner carries the name and line, so no headline is layered on top --}}
    <section class="relative -mx-4 sm:-mx-6 -mt-6 pb-6 sm:-mt-8 md:overflow-hidden md:pb-0 lg:-mx-10">
        <picture>
            <source media="(max-width: 767px)" type="image/webp" srcset="{{ asset('hero-northeast-mobile.webp') }}">
            <source media="(max-width: 767px)" srcset="{{ asset('hero-northeast-mobile.jpg') }}">
            <source type="image/webp" srcset="{{ asset('hero-northeast.webp') }}">
            <img src="{{ asset('hero-northeast.jpg') }}"
                 alt="UrbanBNB — homestays across Shillong, Cherrapunji, Assam, Meghalaya, Manipur, Mizoram, Nagaland and Arunachal Pradesh."
                 width="1800" height="720" fetchpriority="high" decoding="async"
                 {{-- Phone: the square-ish mobile art at its own shape, so the logo is never cropped.
                      Tablet up: the wide banner. --}}
                 class="block aspect-[900/857] w-full object-cover object-top
                        md:aspect-auto md:h-[40vw] md:max-h-[460px] md:min-h-[300px] md:object-center">
        </picture>

        {{-- Scrim, so the search pill reads against whatever is behind it --}}
        <div class="pointer-events-none absolute inset-x-0 bottom-0 hidden h-32
                    bg-gradient-to-t from-black/40 to-transparent md:block"></div>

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
                           class="w-full border-0 bg-transparent p-0 text-sm text-ink placeholder:text-muted focus:outline-none">
                    <select name="city" class="w-full border-0 bg-transparent p-0 text-sm text-ink focus:outline-none">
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
                           class="num w-full min-w-0 border-0 bg-transparent p-0 text-sm text-ink focus:outline-none">
                </label>

                <label class="block rounded-xl bg-shell/60 px-4 py-2.5 md:rounded-none md:bg-transparent md:hover:bg-shell">
                    <span class="label">Check out</span>
                    <input type="date" name="check_out" value="{{ request('check_out') }}"
                           class="num w-full min-w-0 border-0 bg-transparent p-0 text-sm text-ink focus:outline-none">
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
        <div class="mx-auto grid max-w-5xl gap-5 sm:grid-cols-3">
            @foreach ([
                [\App\Support\PayoutTiming::hours().'h', 'to raise a problem after '.\App\Support\PayoutTiming::event(), 'Your money stays with us until then'],
                ['100%', 'back if you cancel before arrival', 'Including our fee'],
                ['Every', 'host verified before going live', 'ID, PAN and proof of the property'],
            ] as $fact)
                <div class="flex items-start gap-3">
                    <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-full bg-brand-wash">
                        <svg viewBox="0 0 24 24" class="h-4.5 w-4.5 text-brand-deep" fill="currentColor" aria-hidden="true">
                            <path d="M12 2 4 5v6c0 5 3.4 9.4 8 11 4.6-1.6 8-6 8-11V5l-8-3Zm-1.2 13.4-3.3-3.3 1.4-1.4 1.9 1.9 4.4-4.4 1.4 1.4-5.8 5.8Z"/>
                        </svg>
                    </span>
                    <p class="text-sm leading-snug">
                        <span class="num font-bold text-ink">{{ $fact[0] }}</span>
                        <span class="font-semibold text-ink">{{ $fact[1] }}</span><br>
                        <span class="text-muted">{{ $fact[2] }}</span>
                    </p>
                </div>
            @endforeach
        </div>
    </section>
@endunless

@include('partials.category-strip')

@php
    $nights = ($filters['check_in'] ?? null) && ($filters['check_out'] ?? null)
        ? \Carbon\Carbon::parse($filters['check_in'])->diffInDays($filters['check_out'])
        : null;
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
        <h1 class="mt-1.5 text-[26px] font-bold leading-tight text-ink">
            @if ($filters['city'] ?? null)
                Places in {{ $filters['city'] }}
            @elseif ($filters['category'] ?? null)
                {{ \App\Enums\ListingCategory::fromLegacy($filters['category'])?->label() ?? 'All stays' }}
            @else
                Stay somewhere worth coming back to
            @endif
        </h1>
        @if ($nights)
            <p class="num mt-1 text-sm text-muted">
                {{ $nights }} {{ Str::plural('night', $nights) }}, prices shown for the whole stay
            </p>
        @endif
    </div>

    <div class="flex flex-wrap items-center gap-3">
        @if (request()->hasAny(['city', 'category', 'guests', 'adults', 'check_in']))
            <a href="{{ route('home') }}" class="rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold shadow-pill hover:border-ink">
                Clear filters
            </a>
        @endif
        @include('partials.filters')
    </div>
</div>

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
                    <span class="absolute left-3 top-3 flex items-center gap-1.5 rounded-full bg-clay px-3 py-1 text-xs font-bold text-white shadow-pill">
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
            <p class="mt-6 text-lg font-bold text-ink">No stays match your search</p>
            <p class="mx-auto mt-1 max-w-[42ch] text-muted">
                Try different dates, fewer guests, or clear the filters to see everywhere we have places.
            </p>
            <a href="{{ route('home') }}" class="btn btn-outline mt-6">Show all stays</a>
        </div>
    @endforelse
</div>

<div class="mt-10">{{ $listings->links() }}</div>

<section class="-mx-4 sm:-mx-6 mt-16 bg-[#00C7E2] px-4 py-12 sm:px-6 sm:py-14 lg:-mx-10 lg:px-10">
    <div class="mx-auto grid max-w-6xl gap-10 lg:grid-cols-[1fr_1.1fr] lg:items-center">
        <div>
            <p class="inline-flex items-center gap-2 rounded-full bg-white px-3.5 py-1.5 text-xs font-bold text-[#00323F] shadow-pill">
                <span class="h-1.5 w-1.5 rounded-full bg-brand"></span>
                UrbanBNB Protection
            </p>

            <h2 class="mt-5 max-w-[16ch] text-[32px] font-extrabold leading-[1.1] tracking-[-0.02em] text-[#00323F] sm:text-[38px]">
                Your money stays with us until you arrive.
            </h2>

            <p class="mt-4 max-w-[50ch] text-[15px] leading-relaxed text-[#00323F]/85">
                Paying a stranger in advance for a place you have never seen is the weak point in every
                rental site. We hold the payment instead, and release it {{ \App\Support\PayoutTiming::after() }}.
                The host earns by delivering what they advertised.
            </p>

            {{-- Real figures, taken from the database --}}
            <dl class="mt-8 grid max-w-md grid-cols-2 gap-4">
                <div class="rounded-2xl bg-white p-5 shadow-pill">
                    <dt class="num text-3xl font-extrabold text-[#00323F]">{{ $totalStays }}</dt>
                    <dd class="mt-1 text-sm text-muted">
                        {{ Str::plural('place', $totalStays) }} live, each reviewed by a person
                    </dd>
                </div>
                <div class="rounded-2xl bg-white p-5 shadow-pill">
                    <dt class="num text-3xl font-extrabold text-[#00323F]">{{ $totalCities }}</dt>
                    <dd class="mt-1 text-sm text-muted">
                        {{ Str::plural('city', $totalCities) }} across India
                    </dd>
                </div>
            </dl>

            <a href="{{ route('page', 'how-urbanbnb-protection-works') }}" class="btn btn-primary mt-7">
                How the protection works
                <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true">
                    <path d="M8.6 7.4 10 6l6 6-6 6-1.4-1.4 4.6-4.6-4.6-4.6Z"/>
                </svg>
            </a>
        </div>

        {{-- The three steps, as cards --}}
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ([
                ['You pay when you book', 'We hold the full amount. The host sees a confirmed booking, not your money.', 'wallet'],
                ['The host confirms', 'Within 24 hours, or the request expires and you are refunded in full.', 'clock'],
                [\App\Support\PayoutTiming::fromCheckOut() ? 'You stay' : 'You check in', 'If the place is not as described, tell us within '.\App\Support\PayoutTiming::hours().' hours of '.\App\Support\PayoutTiming::event().' and we hold the payout.', 'key'],
                ['The host is paid', ucfirst(\App\Support\PayoutTiming::afterShort()).', straight to their verified bank account.', 'bank'],
            ] as $index => $step)
                <div class="rounded-2xl bg-white p-5 shadow-pill {{ $index === 1 ? 'sm:translate-y-5' : '' }}">
                    <span class="num grid h-9 w-9 place-items-center rounded-full bg-[#00323F] text-sm font-bold text-white">
                        {{ $index + 1 }}
                    </span>
                    <p class="mt-4 font-bold text-ink">{{ $step[0] }}</p>
                    <p class="mt-1.5 text-sm text-body">{{ $step[1] }}</p>
                </div>
            @endforeach
        </div>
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
    // Wishlist hearts
    document.querySelectorAll('.wishlist').forEach((button) => {
        button.addEventListener('click', async (event) => {
            event.preventDefault();
            event.stopPropagation();

            try {
                const response = await fetch(button.dataset.url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                });

                if (!response.ok) return;

                const { saved } = await response.json();
                const icon = button.querySelector('svg');
                icon.setAttribute('fill', saved ? 'currentColor' : 'none');
                icon.classList.toggle('text-[#E11D48]', saved);
                icon.classList.toggle('text-ink', !saved);
                button.setAttribute('aria-pressed', saved ? 'true' : 'false');
            } catch (error) {
                // Offline: leave the heart as it was.
            }
        });
    });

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
