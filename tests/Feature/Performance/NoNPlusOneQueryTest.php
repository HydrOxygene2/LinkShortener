<?php

namespace Tests\Feature\Performance;

use App\Models\Click;
use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regression guard for issue #46 (N+1 queries).
 *
 * Rather than assert brittle absolute query counts, each test proves the query
 * count is *invariant to dataset size*: it exercises an endpoint with a small
 * dataset, then a larger one, and asserts the number of queries did not grow.
 * A per-row (N+1) query would make the larger run issue more queries and fail.
 */
class NoNPlusOneQueryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Count DB queries executed while running $callback.
     */
    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_dashboard_list_does_not_scale_queries_with_url_count(): void
    {
        $user = User::factory()->create();
        Url::factory()->count(3)->create(['user_id' => $user->id]);

        $this->actingAs($user)->get(route('dashboard')); // warm up
        $small = $this->countQueries(fn () => $this->actingAs($user)->get(route('dashboard'))->assertOk());

        Url::factory()->count(20)->create(['user_id' => $user->id]);

        $large = $this->countQueries(fn () => $this->actingAs($user)->get(route('dashboard'))->assertOk());

        $this->assertSame($small, $large, "Dashboard issued {$large} queries for 23 URLs vs {$small} for 3 — indicates an N+1.");
    }

    public function test_api_url_index_does_not_scale_queries_with_url_count(): void
    {
        $user = User::factory()->create();
        Url::factory()->count(3)->create(['user_id' => $user->id]);

        $this->actingAs($user)->getJson('/api/v1/urls'); // warm up
        $small = $this->countQueries(fn () => $this->actingAs($user)->getJson('/api/v1/urls')->assertOk());

        Url::factory()->count(20)->create(['user_id' => $user->id]);

        $large = $this->countQueries(fn () => $this->actingAs($user)->getJson('/api/v1/urls')->assertOk());

        $this->assertSame($small, $large, "API url index issued {$large} queries for 23 URLs vs {$small} for 3 — indicates an N+1.");
    }

    public function test_global_analytics_does_not_scale_queries_with_data_volume(): void
    {
        $user = User::factory()->create();
        $urls = Url::factory()->count(2)->create(['user_id' => $user->id]);
        foreach ($urls as $url) {
            Click::factory()->count(3)->create(['url_id' => $url->id]);
        }

        $this->actingAs($user)->get(route('analytics')); // warm up
        $small = $this->countQueries(fn () => $this->actingAs($user)->get(route('analytics'))->assertOk());

        $moreUrls = Url::factory()->count(10)->create(['user_id' => $user->id]);
        foreach ($moreUrls as $url) {
            Click::factory()->count(10)->create(['url_id' => $url->id]);
        }

        $large = $this->countQueries(fn () => $this->actingAs($user)->get(route('analytics'))->assertOk());

        $this->assertSame($small, $large, "Global analytics issued {$large} queries for the larger dataset vs {$small} — indicates an N+1.");
    }

    public function test_per_link_analytics_does_not_scale_queries_with_click_count(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->create(['user_id' => $user->id]);
        Click::factory()->count(5)->create(['url_id' => $url->id]);

        $this->actingAs($user)->get(route('urls.analytics', $url)); // warm up
        $small = $this->countQueries(fn () => $this->actingAs($user)->get(route('urls.analytics', $url))->assertOk());

        Click::factory()->count(50)->create(['url_id' => $url->id]);

        $large = $this->countQueries(fn () => $this->actingAs($user)->get(route('urls.analytics', $url))->assertOk());

        $this->assertSame($small, $large, "Per-link analytics issued {$large} queries for 55 clicks vs {$small} for 5 — indicates an N+1.");
    }
}
