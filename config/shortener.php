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
    | Blocked Destination Domains
    |--------------------------------------------------------------------------
    |
    | Hosts that may never be used as a shortened link's destination, to blunt
    | phishing/malware laundering through the trusted short domain. Matches the
    | exact host and any subdomain (e.g. "evil.test" also blocks "x.evil.test").
    | Configure via a comma-separated SHORTENER_BLOCKED_DOMAINS env value.
    |
    */

    'blocked_domains' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SHORTENER_BLOCKED_DOMAINS', ''))
    ))),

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

    /*
    |--------------------------------------------------------------------------
    | Geolocation
    |--------------------------------------------------------------------------
    |
    | Resolves visitor IPs to country/city on a queued job. Provider is either
    | 'maxmind' (local GeoLite2 .mmdb — run `php artisan geoip:update`, needs a
    | MAXMIND_LICENSE_KEY) or 'ip-api' (HTTP, no key, rate-limited). Failures and
    | private IPs degrade gracefully to null.
    |
    */

    'geolocation' => [
        'enabled' => env('GEOLOCATION_ENABLED', true),
        'provider' => env('GEOLOCATION_PROVIDER', 'maxmind'), // 'maxmind' | 'ip-api'
        'database_path' => storage_path('app/geoip/GeoLite2-City.mmdb'),
        'cache_ttl' => 86400, // seconds (24h)
        'maxmind_license_key' => env('MAXMIND_LICENSE_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate Limits
    |--------------------------------------------------------------------------
    |
    | Named limiters registered in AppServiceProvider and applied to routes via
    | the `throttle:<name>` middleware. Each is [max attempts, decay minutes].
    |
    */

    'rate_limits' => [
        'redirect' => ['max' => 60, 'minutes' => 1],           // per IP
        'password_verify' => ['max' => 5, 'minutes' => 1],     // per slug+IP
        'slug_availability' => ['max' => 30, 'minutes' => 1],  // per IP
        'url_creation' => ['max' => 30, 'minutes' => 1],       // per user
        'api' => ['max' => 60, 'minutes' => 1],                // per user
        'guest_creation' => ['max' => 5, 'minutes' => 60],     // per IP (issue #17)
    ],

    /*
    |--------------------------------------------------------------------------
    | Guest Shortening
    |--------------------------------------------------------------------------
    |
    | Unauthenticated visitors may shorten URLs with limited features: no custom
    | slug/title/password, and an automatic expiry. Their recent links are kept
    | in the session as a convenience (they cannot manage them).
    |
    */

    'guest' => [
        'enabled' => env('GUEST_SHORTENING_ENABLED', true),
        'default_expiry_days' => 30,
        'session_history' => 10,
    ],

];
