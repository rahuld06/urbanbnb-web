<?php

/*
| Cancellation tiers a host can pick for a listing.
|
| Each tier is a list of [hours_before_check_in, refund_bps] steps, checked from
| the top. The first step whose hours the guest still has wins. The percentage
| applies to the stay itself (nights, extra guests, cleaning). The platform
| service fee is kept on a partial refund, and a security deposit is always
| returned in full.
|
| 'platform' is the original promise made before tiers existed: a full refund
| until the host verifies arrival. It stays the default so no live listing
| changes behaviour until its host chooses a tier.
*/
return [
    'default' => 'platform',

    // Starting values for the three tiers an admin can change (Fees and timings).
    // 'steps' and 'summary' below are the same rules; CancellationTiers rebuilds them from these.
    'editable' => [
        'flexible' => ['full_hours' => 24, 'part_hours' => 0, 'part_percent' => 50],
        'moderate' => ['full_hours' => 120, 'part_hours' => 48, 'part_percent' => 50],
        'strict' => ['full_hours' => 336, 'part_hours' => 168, 'part_percent' => 50],
    ],

    'policies' => [
        'platform' => [
            'label' => 'Full refund until arrival',
            'summary' => 'Guests are refunded in full until the host verifies their arrival.',
            'steps' => [[0, 10000]],
        ],
        'flexible' => [
            'label' => 'Flexible',
            'summary' => 'Full refund up to 24 hours before check-in. After that, half of the stay is refunded.',
            'steps' => [[24, 10000], [0, 5000]],
        ],
        'moderate' => [
            'label' => 'Moderate',
            'summary' => 'Full refund up to 5 days before check-in, half up to 2 days before, then nothing.',
            'steps' => [[120, 10000], [48, 5000], [0, 0]],
        ],
        'strict' => [
            'label' => 'Strict',
            'summary' => 'Full refund up to 14 days before check-in, half up to 7 days before, then nothing.',
            'steps' => [[336, 10000], [168, 5000], [0, 0]],
        ],
    ],

    // Hours after check-out during which the host can claim against a deposit.
    'deposit_claim_window_hours' => (int) env('DEPOSIT_CLAIM_WINDOW_HOURS', 48),
];
