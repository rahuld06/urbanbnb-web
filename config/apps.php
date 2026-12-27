<?php

/*
| The two Android apps. Each is a Trusted Web Activity: Chrome showing this
| site full-screen, with no address bar once the site vouches for the app
| through /.well-known/assetlinks.json.
|
| The SHA-256 fingerprints come from the signing key of each app (PWABuilder
| shows them and puts them in the assetlinks.json it hands you). Several can be
| given, comma-separated, e.g. your upload key and Google Play's app-signing key.
|
| on_play: set to true once the app is published. The footer then links to its
| Google Play page instead of saying "Coming soon".
*/
return [
    'guest' => [
        'package' => env('ANDROID_GUEST_PACKAGE', 'in.urbanbnb.guest'),
        'sha256' => env('ANDROID_GUEST_SHA256', ''),
        'on_play' => env('ANDROID_GUEST_ON_PLAY', false),
        'name' => 'UrbanBnB',
        'short_name' => 'UrbanBnB',
        'description' => 'Book verified homestays across Northeast India, with your payment held safely until you arrive.',
        'start_url' => '/?source=app',
    ],
    'host' => [
        'package' => env('ANDROID_HOST_PACKAGE', 'in.urbanbnb.host'),
        'sha256' => env('ANDROID_HOST_SHA256', ''),
        'on_play' => env('ANDROID_HOST_ON_PLAY', false),
        'name' => 'UrbanBnB Host',
        'short_name' => 'UrbanBnB Host',
        'description' => 'Manage your UrbanBnB listings, booking requests, calendar and payouts.',
        'start_url' => '/host?source=app',
    ],
];
