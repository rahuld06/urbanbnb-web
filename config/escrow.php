<?php

return [
    'currency' => env('ESCROW_CURRENCY', 'inr'),

    // Host-side commission deducted at payout (admin ledger shows 5%).
    'commission_rate_bps' => (int) env('ESCROW_COMMISSION_BPS', 500),

    // Guest-side "Marketplace & Escrow fee", added on top of subtotal + cleaning.
    'guest_service_fee_bps' => (int) env('ESCROW_GUEST_FEE_BPS', 300),

    // Hours before automated payout, counted from check-out (or check-in; see release_after).
    'release_delay_hours' => (int) env('ESCROW_RELEASE_DELAY_HOURS', 24),

    // What the release delay counts from: 'check_out' (the guest can raise a
    // problem until a day after leaving) or 'check_in' (hosts paid sooner).
    'release_after' => env('ESCROW_RELEASE_AFTER', 'check_out'),

    // Hosts must respond to requests before the card authorisation lapses.
    // Standard online card authorisations last about 7 days; keep this well inside that.
    'host_response_window_hours' => (int) env('ESCROW_HOST_RESPONSE_HOURS', 24),

    // How soon after check-in guests are asked to report a problem. This is the
    // wording on the site; reports are accepted until the host is paid.
    'problem_report_hours' => (int) env('PROBLEM_REPORT_HOURS', 24),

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
    |   commission GST  the same rate on the host commission, paid by
    |             the guest (added to "GST on platform fees") or the host
    |             (taken from the payout) — see commission_payer
    |   room GST  by the per-night value of the stay:
    |               up to exempt_upto        → 0
    |               up to mid_upto           → mid_bps   (5%)
    |               above                    → high_bps  (18%)
    |
    | Room GST and the host's GST registration (CGST Act s.9(5) and s.52):
    |   host without a verified GSTIN → UrbanBnB keeps the room GST and pays it
    |                                   to the government; the host gets the room price
    |   host with a verified GSTIN    → the room GST goes to the host with their payout,
    |                                   less TCS (tcs_bps of the room price), which
    |                                   UrbanBnB keeps and deposits
    | Every value can be changed in the admin panel (Fees and timings).
    */
    'gst' => [
        'enabled' => (int) env('GST_ON_TOP_ENABLED', 0),
        'room_exempt_upto_minor' => (int) env('GST_ROOM_EXEMPT_UPTO_MINOR', 0),         // no exemption
        'room_mid_upto_minor' => (int) env('GST_ROOM_MID_UPTO_MINOR', 750_000),         // ₹7,500 a night
        'room_mid_bps' => (int) env('GST_ROOM_MID_BPS', 500),
        'room_high_bps' => (int) env('GST_ROOM_HIGH_BPS', 1800),
        'commission_payer' => env('GST_COMMISSION_PAYER', 'guest'),   // 'guest' | 'host'
        'tcs_bps' => (int) env('GST_TCS_BPS', 50),                     // 0.5% of the room price
    ],
];
