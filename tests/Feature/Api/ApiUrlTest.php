<?php

namespace Tests\Feature\Api;

use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_returns_401(): void
    {
        $this->getJson('/api/v1/urls')->assertStatus(401);
    }

    public function test_can_create_url(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/urls', ['url' => 'https://example.com/api'])
            ->assertStatus(201)
            ->assertJsonPath('data.original_url', 'https://example.com/api')
            ->assertJsonPath('data.click_count', 0)
            ->assertJsonPath('data.is_active', true);
    }

    public function test_can_list_urls(): void
    {
        $user = User::factory()->create();
        Url::factory()->for($user)->count(2)->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/urls')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_can_show_update_delete(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/urls/{$url->id}")->assertOk()->assertJsonPath('data.id', $url->id);
        $this->patchJson("/api/v1/urls/{$url->id}", ['title' => 'Renamed'])->assertOk()->assertJsonPath('data.title', 'Renamed');
        $this->deleteJson("/api/v1/urls/{$url->id}")->assertStatus(204);
        $this->assertDatabaseMissing('urls', ['id' => $url->id]);
    }

    public function test_cannot_access_other_users_url(): void
    {
        $url = Url::factory()->for(User::factory())->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson("/api/v1/urls/{$url->id}")->assertForbidden();
    }

    public function test_validation_returns_422(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/urls', ['url' => 'ftp://nope'])->assertStatus(422);
    }

    public function test_stats_endpoint(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->create();
        Sanctum::actingAs($user);

        $this->getJson("/api/v1/urls/{$url->id}/stats")->assertOk()->assertJsonStructure(['data' => ['summary']]);
    }
}
