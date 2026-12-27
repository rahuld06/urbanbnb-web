@php
    /**
     * Props: $listing, $exact (bool)
     * Before a booking is confirmed we show a ~1km area, not the address.
     */
    $exact = $exact ?? false;
    [$lat, $lng] = $exact ? $listing->exactCoordinates() : $listing->approximateCoordinates();
    $key = config('maps.google_key');
    $zoom = $exact ? config('maps.exact_zoom') : config('maps.approx_zoom');

    if ($key) {
        $src = 'https://www.google.com/maps/embed/v1/place?key='.urlencode($key)
            .'&q='.$lat.','.$lng.'&zoom='.$zoom;
    } else {
        // OpenStreetMap needs no key. Box size follows the zoom level.
        $span = $exact ? 0.006 : 0.05;
        $bbox = implode(',', [$lng - $span, $lat - $span * 0.6, $lng + $span, $lat + $span * 0.6]);
        $src = 'https://www.openstreetmap.org/export/embed.html?bbox='.$bbox.'&layer=mapnik'
            .($exact ? '&marker='.$lat.','.$lng : '');
    }
@endphp

<div class="skeleton overflow-hidden rounded-xl border border-line">
    <iframe
        src="{{ $src }}"
        title="Map of {{ $exact ? $listing->title : $listing->locality.', '.$listing->city }}"
        class="h-[320px] w-full border-0 sm:h-[380px]"
        loading="lazy"
        onload="this.parentElement.classList.remove('skeleton')"
        referrerpolicy="no-referrer-when-downgrade"
        allowfullscreen></iframe>
</div>

<div class="mt-4 flex flex-wrap items-center gap-3">
    <a href="{{ $listing->directionsUrl($exact) }}" target="_blank" rel="noopener"
       class="btn btn-outline">
        <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true">
            <path d="m21.7 11.3-9-9a1 1 0 0 0-1.4 0l-9 9a1 1 0 0 0 0 1.4l9 9a1 1 0 0 0 1.4 0l9-9a1 1 0 0 0 0-1.4ZM13 14v-2.5h-2.5V14L7 10.8 10.5 7.5V10H14a1 1 0 0 1 1 1v3h-2Z"/>
        </svg>
        Get directions
    </a>
    @if (! $exact)
        <p class="text-sm text-muted">The exact address is shared once your booking is confirmed.</p>
    @endif
</div>
