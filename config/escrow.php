<?php

return [
    'currency' => env('ESCROW_CURRENCY', 'inr'),

    // Host-side commission deducted at payout (admin ledger shows 5%).
    'commission_rate_bps' => (int) env('ESCROW_COMMISSION_BPS', 500),

    // Guest-side "Marketplace & Escrow fee", added on top of subtotal + cleaning.
    'guest_service_fee_bps' => (int) env('ESCROW_GUEST_FEE_BPS', 300),

    // Hours after arrival before automated payout. The design promises 24h.
    'release_delay_hours' => (int) env('ESCROW_RELEASE_DELAY_HOURS', 24),

    // Hosts must respond to requests before the card authorisation lapses.
    // Standard online card authorisations last about 7 days; keep this well inside that.
    'host_response_window_hours' => (int) env('ESCROW_HOST_RESPONSE_HOURS', 24),

    // Safety valve: payouts above this (minor units) wait for an admin.
    'manual_review_threshold_minor' => (int) env('ESCROW_MANUAL_REVIEW_MINOR', 50_000_00),

    // Give up on automated release after this many failed attempts and alert admins.
    'max_release_attempts' => (int) env('ESCROW_MAX_RELEASE_ATTEMPTS', 5),

    // Queue that carries money-moving jobs (its own Supervisor program).
    'queue' => env('ESCROW_QUEUE', 'escrow'),

    'admin_alert_email' => env('ESCROW_ALERT_EMAIL'),

    /*
    | GST added on top of the guest's price. OFF until the company's accountant
    | confirms the rates and that UrbanBnB, as an e-commerce operator, collects
    | GST on accommodation (CGST Act s.9(5)). While off, nothing changes: the
    | guest fee is treated as GST-inclusive, as before.
    |
    |   fee GST   company.invoice.fee_gst_bps (18%) on the guest service fee
    |   room GST  by the per-night value of the stay:
    |               up to exempt_upto        → 0
    |               up to mid_upto           → mid_bps   (5%)
    |               above                    → high_bps  (18%)
    | Every value can be changed in the admin panel (Fees and timings).
    */
    'gst' => [
        'enabled' => (int) env('GST_ON_TOP_ENABLED', 0),
        'room_exempt_upto_minor' => (int) env('GST_ROOM_EXEMPT_UPTO_MINOR', 100_000),   // ₹1,000 a night
        'room_mid_upto_minor' => (int) env('GST_ROOM_MID_UPTO_MINOR', 750_000),         // ₹7,500 a night
        'room_mid_bps' => (int) env('GST_ROOM_MID_BPS', 500),
        'room_high_bps' => (int) env('GST_ROOM_HIGH_BPS', 1800),
    ],
];
