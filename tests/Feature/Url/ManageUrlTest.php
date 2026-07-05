<?php

namespace Tests\Feature\Url;

use App\Models\Click;
use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManageUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_lists_only_owner_links(): void
    {
        $user = User::factory()->create();
        Url::factory()->for($user)->count(2)->create();
        Url::factory()->create(); // another user's

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Dashboard')->has('urls.data', 2));
    }

    public function test_dashboard_search_filters(): void
    {
        $user = User::factory()->create();
        Url::factory()->for($user)->create(['title' => 'Findme']);
        Url::factory()->for($user)->create(['title' => 'Other']);

        $this->actingAs($user)->get('/dashboard?search=Findme')
            ->assertInertia(fn ($page) => $page->has('urls.data', 1));
    }

    public function test_owner_can_update_link(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->create();

        $this->actingAs($user)->put("/urls/{$url->id}", ['title' => 'New title', 'is_active' => true])
            ->assertRedirect();

        $this->assertDatabaseHas('urls', ['id' => $url->id, 'title' => 'New title']);
    }

    public function test_non_owner_cannot_update_or_delete(): void
    {
        $url = Url::factory()->for(User::factory())->create();
        $other = User::factory()->create();

        $this->actingAs($other)->put("/urls/{$url->id}", ['is_active' => true])->assertForbidden();
        $this->actingAs($other)->delete("/urls/{$url->id}")->assertForbidden();
    }

    public function test_delete_cascades_clicks(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->has(Click::factory()->count(3))->create();

        $this->actingAs($user)->delete("/urls/{$url->id}")->assertRedirect();

        $this->assertDatabaseMissing('urls', ['id' => $url->id]);
        $this->assertSame(0, Click::where('url_id', $url->id)->count());
    }

    public function test_toggle_flips_active(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->create(['is_active' => true]);

        $this->actingAs($user)->patch("/urls/{$url->id}/toggle")->assertRedirect();
        $this->assertFalse($url->refresh()->is_active);
    }

    public function test_password_can_be_removed(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->for($user)->passwordProtected()->create();

        $this->actingAs($user)->put("/urls/{$url->id}", ['is_active' => true, 'remove_password' => true])
            ->assertRedirect();

        $this->assertNull($url->refresh()->password);
    }
}
