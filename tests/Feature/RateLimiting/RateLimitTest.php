<?php

namespace Tests\Feature\RateLimiting;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_slug_availability_is_rate_limited(): void
    {
        $status = 200;
        // Limit is 30/min; the 31st request should be throttled.
        for ($i = 0; $i < 32 && $status !== 429; $i++) {
            $status = $this->getJson('/api/slugs/probe/available')->getStatusCode();
        }

        $this->assertSame(429, $status);
    }

    public function test_rate_limit_headers_present(): void
    {
        $this->getJson('/api/slugs/headers/available')
            ->assertHeader('X-RateLimit-Limit');
    }
}
