<?php

namespace App\Services;

use GeoIp2\Database\Reader;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resolves an IP address to a country/city.
 *
 * Supports two providers (selectable via config): MaxMind GeoLite2 (local
 * .mmdb database) and IP-API (HTTP). All failures degrade gracefully to null so
 * a missing database, network hiccup, or private IP never breaks click tracking.
 */
class GeoLocationService
{
    /**
     * Look up an IP, returning null for private/reserved IPs, disabled
     * geolocation, or any lookup failure. Successful results are cached per IP.
     */
    public function lookup(string $ip): ?GeoLocation
    {
        if (! config('shortener.geolocation.enabled', true)) {
            return null;
        }

        // Private / reserved IPs (localhost, 10.x, etc.) have no public location.
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        $ttl = (int) config('shortener.geolocation.cache_ttl', 86400);

        // Only successful lookups are cached; failures fall through to null.
        if ($cached = Cache::get("geoip:{$ip}")) {
            return $cached;
        }

        $location = $this->resolve($ip);

        if ($location) {
            Cache::put("geoip:{$ip}", $location, $ttl);
        }

        return $location;
    }

    /**
     * Dispatch to the configured provider, swallowing any error as null.
     */
    private function resolve(string $ip): ?GeoLocation
    {
        try {
            return match (config('shortener.geolocation.provider', 'maxmind')) {
                'ip-api' => $this->viaIpApi($ip),
                default => $this->viaMaxmind($ip),
            };
        } catch (Throwable $e) {
            Log::warning('Geolocation lookup failed', ['ip' => $ip, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Look up via the local MaxMind GeoLite2-City database.
     */
    private function viaMaxmind(string $ip): ?GeoLocation
    {
        $path = config('shortener.geolocation.database_path');

        if (! is_string($path) || ! file_exists($path)) {
            Log::warning('MaxMind database not found; skipping geolocation', ['path' => $path]);

            return null;
        }

        $record = (new Reader($path))->city($ip);

        if (! $record->country->isoCode) {
            return null;
        }

        return new GeoLocation($record->country->isoCode, $record->city->name);
    }

    /**
     * Look up via the IP-API HTTP service (free tier).
     */
    private function viaIpApi(string $ip): ?GeoLocation
    {
        $response = Http::timeout(3)->get("http://ip-api.com/json/{$ip}", [
            'fields' => 'status,countryCode,city',
        ]);

        if (! $response->ok() || $response->json('status') !== 'success') {
            return null;
        }

        $countryCode = $response->json('countryCode');

        return $countryCode ? new GeoLocation($countryCode, $response->json('city')) : null;
    }
}
