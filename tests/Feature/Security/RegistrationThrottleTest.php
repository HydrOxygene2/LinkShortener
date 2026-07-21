<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Security regression (audit finding #2): the registration endpoint must be
 * rate-limited to blunt mass account creation / enumeration.
 */
class RegistrationThrottleTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        RateLimiter::clear('');
        parent::tearDown();
    }

    public function test_registration_is_rate_limited(): void
    {
        $status = 200;

        // The route allows 6 attempts/min; the 7th must be throttled (429).
        for ($i = 0; $i < 8; $i++) {
            $response = $this->post('/register', [
                'name' => "User {$i}",
                'email' => "user{$i}@example.com",
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);
            $status = $response->getStatusCode();

            if ($status === 429) {
                break;
            }
        }

        $this->assertSame(429, $status, 'Expected the registration endpoint to throttle after repeated attempts.');
    }
}
