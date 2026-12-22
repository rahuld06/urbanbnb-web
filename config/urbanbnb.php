<?php

return [
    /*
    | The two support inboxes. Everything that shows or links one (website,
    | emails, both apps through GET /api/v1/app-config) reads it from
    | App\Support\Company, which starts here. An admin can override both under
    | Platform Settings > Contact and company.
    */
    'support' => [
        'guest_email' => env('GUEST_SUPPORT_EMAIL', 'care@urbanbnb.in'),
        // Hosts and freelancer partners.
        'host_email' => env('HOST_SUPPORT_EMAIL', 'hostsupport@urbanbnb.in'),
    ],

    /*
    | What a referrer earns when a host they brought in is approved and has a
    | first listing approved. Copied onto each referral at sign-up, so changing
    | these never changes a reward that was already promised.
    */
    'referrals' => [
        'host' => [
            'code_prefix' => 'UBNB',
            'reward_inr' => (float) env('HOST_REFERRAL_REWARD_INR', 500),
            'reward_type' => 'wallet_credit',
        ],
        'partner' => [
            'code_prefix' => 'PART',
            'reward_inr' => (float) env('PARTNER_REFERRAL_REWARD_INR', 1000),
            'reward_type' => 'bank_payout',
        ],
    ],
];
