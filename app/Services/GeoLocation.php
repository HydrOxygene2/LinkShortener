<?php

namespace App\Services;

/**
 * Immutable result of a geolocation lookup.
 */
class GeoLocation
{
    public function __construct(
        public string $countryCode,  // ISO 3166-1 alpha-2, e.g. "US", "FR"
        public ?string $city,        // e.g. "San Francisco"; null when unknown
    ) {}
}
