<?php

return [
    /*
    | Only used by the no-shell setup console. Leave it empty on a server with
    | SSH access, and delete it everywhere once the site is running.
    */
    'setup_token' => env('SETUP_TOKEN', ''),

    /*
    | 'testing' puts a banner on every page saying nothing here is real, and
    | marks the admin panel too. 'live' removes it.
    |
    | This is the default only: an admin can switch modes from the dashboard
    | without a deploy, and that stored choice wins.
    |
    | It starts as 'testing' on purpose. A site that has to be told to warn
    | people is safer than one that has to be told to stop.
    */
    'mode' => env('SITE_MODE', 'testing'),
];
