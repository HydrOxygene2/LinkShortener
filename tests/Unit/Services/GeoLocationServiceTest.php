<?php

namespace Tests\Unit\Services;

use App\Services\GeoLocationService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeoLocationServiceTest extends TestCase
{
    private function service(): GeoLocationService
    {
        return app(GeoLocationService::class);
    }

    public function test_returns_null_for_private_ip(): void
    {
        config(['shortener.geolocation.enabled' => true, 'shortener.geolocation.provider' => 'ip-api']);
        Http::fake();

        $this->assertNull($this->service()->lookup('127.0.0.1'));
        $this->assertNull($this->service()->lookup('10.0.0.5'));
        Http::assertNothingSent();
    }

    public function test_returns_null_when_disabled(): void
    {
        config(['shortener.geolocation.enabled' => false]);
        Http::fake();

        $this->assertNull($this->service()->lookup('8.8.8.8'));
        Http::assertNothingSent();
    }

    public function test_resolves_country_and_city_via_ip_api(): void
    {
        config(['shortener.geolocation.enabled' => true, 'shortener.geolocation.provider' => 'ip-api']);
        Http::fake([
            'ip-api.com/*' => Http::response(['status' => 'success', 'countryCode' => 'US', 'city' => 'San Francisco']),
        ]);

        $location = $this->service()->lookup('8.8.8.8');

        $this->assertNotNull($location);
        $this->assertSame('US', $location->countryCode);
        $this->assertSame('San Francisco', $location->city);
    }

    public function test_returns_null_when_provider_reports_failure(): void
    {
        config(['shortener.geolocation.enabled' => true, 'shortener.geolocation.provider' => 'ip-api']);
        Http::fake([
            'ip-api.com/*' => Http::response(['status' => 'fail', 'message' => 'reserved range']),
        ]);

        $this->assertNull($this->service()->lookup('9.9.9.9'));
    }

    public function test_caches_successful_lookups(): void
    {
        config(['shortener.geolocation.enabled' => true, 'shortener.geolocation.provider' => 'ip-api']);
        Http::fake([
            'ip-api.com/*' => Http::response(['status' => 'success', 'countryCode' => 'FR', 'city' => 'Paris']),
        ]);

        $this->service()->lookup('80.80.80.80');
        $this->service()->lookup('80.80.80.80');

        // Second call should hit the cache, not the provider again.
        Http::assertSentCount(1);
    }
}
