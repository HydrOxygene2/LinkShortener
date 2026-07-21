<?php

namespace Tests\Feature\Security;

use App\Services\UrlShortenerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Security regression (audit finding #3): destinations on the configured
 * blocklist must be rejected at creation, matching exact host and subdomains.
 */
class BlockedDomainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['shortener.blocked_domains' => ['evil.test', 'malware.example']]);
    }

    public function test_blocked_domain_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(UrlShortenerService::class)->validateUrl('https://evil.test/phish');
    }

    public function test_subdomain_of_blocked_domain_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(UrlShortenerService::class)->validateUrl('https://login.evil.test/');
    }

    public function test_allowed_domain_passes(): void
    {
        app(UrlShortenerService::class)->validateUrl('https://good.example/page');

        // No exception thrown.
        $this->assertTrue(true);
    }

    public function test_blocked_domain_creation_returns_validation_error_via_web(): void
    {
        $response = $this->post(route('urls.store'), ['original_url' => 'https://evil.test/x']);

        $response->assertSessionHasErrors('original_url');
        $this->assertDatabaseCount('urls', 0);
    }
}
