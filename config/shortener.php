<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Reserved Slugs
    |--------------------------------------------------------------------------
    |
    | Slugs that may never be used for a shortened link because they collide
    | with real application routes (a slug becomes a top-level path once the
    | redirect handler exists). Comparison is case-insensitive.
    |
    */

    'reserved_slugs' => [
        'api', 'admin', 'login', 'register', 'dashboard',
        'profile', 'settings', 'logout', 'password', 'verify',
        'urls', 'clicks', 'analytics', 'health', 'status',
        'about', 'terms', 'privacy', 'contact', 'help',
    ],

];
