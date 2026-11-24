<?php

return [
    // Photos required before a listing can be sent for review.
    // Keep 5 in production; lower it locally with LISTING_MIN_PHOTOS=1.
    'min_photos' => (int) env('LISTING_MIN_PHOTOS', 5),

    // Offered as checkboxes on the host form.
    'amenities' => [
        'wifi' => 'Wi-Fi',
        'kitchen' => 'Kitchen',
        'ac' => 'Air conditioning',
        'heating' => 'Heating',
        'washer' => 'Washing machine',
        'tv' => 'TV',
        'workspace' => 'Dedicated workspace',
        'parking' => 'Free parking',
        'pool' => 'Pool',
        'geyser' => 'Hot water',
        'power_backup' => 'Power backup',
        'lift' => 'Lift',
        'pets_allowed' => 'Pets allowed',
        'security' => '24x7 security',
        'breakfast' => 'Breakfast included',
        'scenic_view' => 'Mountain or scenic view',
    ],
];
