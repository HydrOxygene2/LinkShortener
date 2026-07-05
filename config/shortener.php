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

    /*
    |--------------------------------------------------------------------------
    | Privacy
    |--------------------------------------------------------------------------
    |
    | Click records store the visitor's IP address (used for geolocation in
    | issue #8). IP addresses are personal data (PII) under GDPR — treat them
    | as such: mind data retention and honor deletion requests (deleting a URL
    | cascades its clicks). Enable `anonymize_ip` to truncate the last
    | octet/segment before storing, trading geo precision for privacy.
    |
    */

    'privacy' => [
        'anonymize_ip' => env('ANONYMIZE_IP', false),
    ],

];
