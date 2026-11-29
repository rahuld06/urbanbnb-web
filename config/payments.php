<?php

return [
    /*
    | Collection gateway and payout driver. Valid pairs:
    |   razorpay + razorpayx        ← default: held funds sit in the ADMIN bank account
    |   razorpay + razorpay_route   ← held funds stay in Razorpay's nodal account
    */
    'gateway' => env('PAYMENT_GATEWAY', 'razorpay'),
    'payout_driver' => env('PAYOUT_DRIVER', 'razorpayx'),

    // Payouts pause this long after a host changes bank/UPI details (account-takeover defence).
    'destination_change_cooldown_hours' => (int) env('PAYOUT_DESTINATION_COOLDOWN_HOURS', 72),

    // Require a successful penny-drop validation before paying a bank account.
    'require_bank_validation' => (bool) env('PAYOUT_REQUIRE_BANK_VALIDATION', true),

    // Payouts stuck in "processing" longer than this are re-checked against the gateway.
    'reconcile_after_minutes' => (int) env('PAYOUT_RECONCILE_AFTER_MINUTES', 30),

    'razorpay' => [
        'base_url' => 'https://api.razorpay.com/v1',
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        // Minutes an authorised-but-uncaptured payment is kept before Razorpay
        // auto-refunds it. Must exceed the host response window. Check the range
        // your account allows before changing.
        'manual_capture_expiry_minutes' => (int) env('RAZORPAY_MANUAL_EXPIRY_MINUTES', 2880),
        'brand_name' => env('APP_NAME', 'UrbanBNB'),
        'brand_color' => '#16C047',
    ],

    /*
    | Razorpay Route linked accounts for hosts (PAYOUT_DRIVER=razorpay_route).
    | Category and subcategory describe the host's business to Razorpay; check
    | the allowed values in Razorpay's "Business category" list for your account.
    */
    'route' => [
        'category' => env('RAZORPAY_ROUTE_CATEGORY', 'housing'),
        'subcategory' => env('RAZORPAY_ROUTE_SUBCATEGORY', 'space_rental'),
    ],

    'razorpayx' => [
        'base_url' => 'https://api.razorpay.com/v1',
        // RazorpayX may use different API keys from the payment gateway.
        'key_id' => env('RAZORPAYX_KEY_ID', env('RAZORPAY_KEY_ID')),
        'key_secret' => env('RAZORPAYX_KEY_SECRET', env('RAZORPAY_KEY_SECRET')),
        'webhook_secret' => env('RAZORPAYX_WEBHOOK_SECRET'),
        // The ADMIN's RazorpayX business account number that payouts debit.
        'account_number' => env('RAZORPAYX_ACCOUNT_NUMBER'),
        // IMPS per-transaction ceiling (₹5,00,000); larger payouts use NEFT.
        'imps_limit_minor' => (int) env('RAZORPAYX_IMPS_LIMIT_MINOR', 50_000_000),
        'queue_if_low_balance' => true,
    ],
];
