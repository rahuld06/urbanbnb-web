<?php

return [
    /*
    | Leave the Google key empty and maps fall back to OpenStreetMap, which
    | needs no key or billing account. Set MAPS_GOOGLE_KEY to switch to Google
    | Maps (enable "Maps Embed API" on the key, and restrict it by referrer).
    */
    'google_key' => env('MAPS_GOOGLE_KEY'),

    /*
    | The website key (MAPS_GOOGLE_KEY) needs these APIs enabled: Maps Embed API
    | (stay pages), Maps JavaScript API (map search, host form) and Places API
    | (New) (address search on the host form). Restrict it to the site's domains.
    |
    | Optional Map ID (Cloud console → Map Management): enables price-tag pins.
    | Without it the search map uses standard pins with the price as a label.
    */
    'google_map_id' => env('MAPS_GOOGLE_MAP_ID'),

    // Zoom used before a booking is confirmed (area) and after (exact pin).
    'approx_zoom' => (int) env('MAPS_APPROX_ZOOM', 13),
    'exact_zoom' => (int) env('MAPS_EXACT_ZOOM', 16),

    // Radius in km of the "somewhere in here" circle shown before booking.
    'approx_radius_km' => (float) env('MAPS_APPROX_RADIUS_KM', 1.0),
];
