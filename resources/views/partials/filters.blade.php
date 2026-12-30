@php
    // Which filters are actually on, so the button can say so
    $active = collect($filters ?? [])
        ->only(['price_min', 'price_max', 'bedrooms', 'beds', 'bathrooms', 'instant_book', 'rating_min'])
        ->filter()
        ->count() + count($filters['amenities'] ?? []);

    // The search itself, which filtering or clearing filters must not lose
    $search = collect($filters ?? [])
        ->only(['q', 'city', 'category', 'guests', 'adults', 'children', 'infants', 'pets',
                'check_in', 'check_out', 'lat', 'lng', 'radius_km', 'bounds'])
        ->filter(fn ($value) => filled($value))
        ->all();
@endphp

<div class="flex items-center gap-2">
    <button type="button" id="filters-open"
            class="flex items-center gap-2 rounded-xl border border-line bg-white px-4 py-2.5 text-sm font-semibold text-ink shadow-pill hover:border-ink">
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true">
            <path d="M3 5h18v2H3V5Zm3 6h12v2H6v-2Zm4 6h4v2h-4v-2Z"/>
        </svg>
        Filters
        @if ($active)
            <span class="num grid h-5 min-w-5 place-items-center rounded-full bg-brand px-1.5 text-xs font-bold text-brand-on">
                {{ $active }}
            </span>
        @endif
    </button>

    <form method="GET" action="{{ route('home') }}" id="sort-form" class="hidden sm:block">
        @foreach (request()->except(['sort', 'page']) as $key => $value)
            @if (is_array($value))
                @foreach ($value as $item)
                    <input type="hidden" name="{{ $key }}[]" value="{{ $item }}">
                @endforeach
            @else
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endif
        @endforeach
        <select name="sort" aria-label="Sort stays" onchange="document.getElementById('sort-form').submit()"
                class="rounded-xl border border-line bg-white px-3 py-2.5 text-sm font-semibold text-ink shadow-pill">
            @foreach ([
                'recommended' => 'Recommended',
                'price_low' => 'Price: low to high',
                'price_high' => 'Price: high to low',
                'rating' => 'Best rated',
                'newest' => 'Newest',
            ] as $value => $label)
                <option value="{{ $value }}" @selected(($filters['sort'] ?? 'recommended') === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </form>
</div>

<dialog id="filters" class="w-full max-w-lg rounded-2xl bg-white p-0 backdrop:bg-black/50">
    <form method="GET" action="{{ route('home') }}">
        @foreach ($search + array_filter(['sort' => $filters['sort'] ?? null]) as $key => $value)
            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
        @endforeach

        <div class="flex items-center justify-between border-b border-line px-5 py-4">
            <h2 class="text-lg font-bold text-ink">Filters</h2>
            <button type="button" id="filters-close" class="rounded-full p-2 hover:bg-shell" aria-label="Close">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor" aria-hidden="true">
                    <path d="M19 6.4 17.6 5 12 10.6 6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12 19 6.4Z"/>
                </svg>
            </button>
        </div>

        <div class="max-h-[65vh] space-y-6 overflow-y-auto px-5 py-5">
            <fieldset>
                <legend class="font-semibold text-ink">Price per night</legend>
                <div class="mt-3 grid grid-cols-2 gap-3">
                    <label class="block">
                        <span class="label mb-1">Minimum</span>
                        <input type="number" name="price_min" min="0" step="100" class="field num"
                               placeholder="₹{{ number_format($priceBounds['min']) }}"
                               value="{{ $filters['price_min'] ?? '' }}">
                    </label>
                    <label class="block">
                        <span class="label mb-1">Maximum</span>
                        <input type="number" name="price_max" min="0" step="100" class="field num"
                               placeholder="₹{{ number_format($priceBounds['max']) }}"
                               value="{{ $filters['price_max'] ?? '' }}">
                    </label>
                </div>
            </fieldset>

            <fieldset>
                <legend class="font-semibold text-ink">Rooms and beds</legend>
                <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
                    @foreach (['bedrooms' => 'Bedrooms', 'beds' => 'Beds', 'bathrooms' => 'Bathrooms'] as $name => $label)
                        <label class="block">
                            <span class="label mb-1">{{ $label }}</span>
                            <select name="{{ $name }}" class="field">
                                <option value="">Any</option>
                                @for ($i = 1; $i <= 6; $i++)
                                    <option value="{{ $i }}" @selected(($filters[$name] ?? null) == $i)>
                                        {{ $i }}+
                                    </option>
                                @endfor
                            </select>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset>
                <legend class="font-semibold text-ink">Amenities</legend>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    @foreach ($amenityOptions as $value => $label)
                        <label class="flex items-center gap-2.5 rounded-lg border border-line px-3 py-2.5 text-sm hover:bg-shell">
                            <input type="checkbox" name="amenities[]" value="{{ $value }}"
                                   @checked(in_array($value, $filters['amenities'] ?? [], true))
                                   class="rounded border-line text-brand focus:ring-brand">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset>
                <legend class="font-semibold text-ink">More</legend>
                <div class="mt-3 space-y-2">
                    <label class="flex items-center gap-3 rounded-lg border border-line px-3 py-2.5 text-sm">
                        <input type="hidden" name="instant_book" value="">
                        <input type="checkbox" name="instant_book" value="1"
                               @checked($filters['instant_book'] ?? false)
                               class="rounded border-line text-brand focus:ring-brand">
                        <span><span class="font-semibold text-ink">Books instantly</span> —
                            no waiting for the host to accept</span>
                    </label>
                    <label class="flex items-center gap-3 rounded-lg border border-line px-3 py-2.5 text-sm">
                        <input type="hidden" name="rating_min" value="">
                        <input type="checkbox" name="rating_min" value="4.5"
                               @checked(($filters['rating_min'] ?? null) == 4.5)
                               class="rounded border-line text-brand focus:ring-brand">
                        <span><span class="font-semibold text-ink">Rated 4.5 and above</span> —
                            places with real reviews only</span>
                    </label>
                </div>
            </fieldset>
        </div>

        <div class="flex items-center justify-between border-t border-line px-5 py-4">
            <a href="{{ route('home', $search) }}"
               class="text-sm font-semibold underline">Clear filters</a>
            <button class="btn btn-primary">Show places</button>
        </div>
    </form>
</dialog>

@push('scripts')
<script>
    (() => {
        const dialog = document.getElementById('filters');
        if (!dialog) return;

        document.getElementById('filters-open').addEventListener('click', () => dialog.showModal());
        document.getElementById('filters-close').addEventListener('click', () => dialog.close());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
    })();
</script>
@endpush
