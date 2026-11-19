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
];
