<?php

return [
    /*
    | Firebase console → Project settings → Project ID.
    | Tokens minted for any other project are rejected.
    */
    'project_id' => env('FIREBASE_PROJECT_ID'),

    // Google's public certificates for Firebase ID tokens. Cached, not fetched per sign-in.
    'certs_url' => 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com',
    'certs_cache_minutes' => (int) env('FIREBASE_CERTS_CACHE_MINUTES', 300),

    // Sign-in methods we accept. Anything else is refused even if the token is valid.
    'allowed_providers' => ['google.com', 'phone'],

    /*
    | Reject tokens whose sign-in happened longer ago than this. A stolen token
    | is therefore useful for minutes, not days.
    */
    'max_auth_age_minutes' => (int) env('FIREBASE_MAX_AUTH_AGE_MINUTES', 30),

    // Public web config, used by the website's sign-in page.
    'web' => [
        'api_key' => env('FIREBASE_WEB_API_KEY'),
        'auth_domain' => env('FIREBASE_AUTH_DOMAIN'),
        'app_id' => env('FIREBASE_WEB_APP_ID'),
        'sender_id' => env('FIREBASE_SENDER_ID'),
    ],
];
