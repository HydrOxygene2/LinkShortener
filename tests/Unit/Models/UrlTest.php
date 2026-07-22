<?php

namespace Tests\Unit\Models;

use App\Models\Click;
use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_relationships(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->has(Click::factory()->count(3))->create();

        // Eager load explicitly: lazy loading is disabled app-wide (issue #46).
        $url->load('user', 'clicks.url');
        $user->load('urls');

        $this->assertTrue($url->user->is($user));
        $this->assertCount(3, $url->clicks);
        $this->assertTrue($user->urls->contains($url));
        $this->assertTrue($url->clicks->first()->url->is($url));
    }

    public function test_active_and_expired_scopes(): void
    {
        Url::factory()->create();                       // active
        Url::factory()->inactive()->create();           // excluded from active()
        Url::factory()->expired()->create();            // excluded from active(), in expired()

        $this->assertSame(1, Url::active()->count());
        $this->assertSame(1, Url::expired()->count());
    }

    public function test_not_expired_scope(): void
    {
        Url::factory()->create();             // no expiry
        Url::factory()->expired()->create();  // expired

        $this->assertSame(1, Url::notExpired()->count());
    }

    public function test_is_expired(): void
    {
        $this->assertTrue(Url::factory()->expired()->create()->isExpired());
        $this->assertFalse(Url::factory()->create()->isExpired());
    }

    public function test_short_url_accessor(): void
    {
        $url = Url::factory()->create(['slug' => 'abc123']);
        $this->assertSame(rtrim(config('app.url'), '/').'/abc123', $url->short_url);
    }

    public function test_belonging_to_scope(): void
    {
        $user = User::factory()->create();
        Url::factory()->for($user)->create();
        Url::factory()->create(); // someone else

        $this->assertSame(1, Url::belongingTo($user)->count());
    }
}
