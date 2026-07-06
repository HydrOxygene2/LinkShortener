<?php

namespace Tests\Feature\Analytics;

use App\Models\Click;
use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_per_link_analytics(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->has(Click::factory()->count(5))->create();

        $this->actingAs($user)->get("/urls/{$url->id}/analytics")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Analytics/Show')->has('summary'));
    }

    public function test_non_owner_cannot_view_analytics(): void
    {
        $url = Url::factory()->for(User::factory())->create();
        $this->actingAs(User::factory()->create())->get("/urls/{$url->id}/analytics")->assertForbidden();
    }

    public function test_global_analytics_loads(): void
    {
        $user = User::factory()->create();
        Url::factory()->for($user)->has(Click::factory()->count(3))->create();

        $this->actingAs($user)->get('/analytics')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Analytics/Index')->has('summary'));
    }

    public function test_invalid_custom_range_falls_back_instead_of_500(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->has(Click::factory()->count(2))->create();

        // Unparseable custom from/to must degrade to the default window, not 500.
        $this->actingAs($user)
            ->get("/urls/{$url->id}/analytics?range=custom&from=garbage&to=also-bad")
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Analytics/Show')->has('summary'));

        $this->actingAs($user)
            ->get('/analytics?range=custom&from=garbage')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Analytics/Index')->has('summary'));
    }
}
