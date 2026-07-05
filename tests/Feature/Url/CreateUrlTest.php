<?php

namespace Tests\Feature\Url;

use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_create_url(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/urls', ['original_url' => 'https://example.com/page'])
            ->assertRedirect();

        $this->assertDatabaseHas('urls', ['user_id' => $user->id, 'original_url' => 'https://example.com/page']);
    }

    public function test_guest_can_create_url_with_auto_expiry(): void
    {
        $this->post('/urls', ['original_url' => 'https://example.com/guest'])->assertRedirect();

        $url = Url::firstWhere('original_url', 'https://example.com/guest');
        $this->assertNull($url->user_id);
        $this->assertNotNull($url->expires_at);
    }

    public function test_invalid_url_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/urls', ['original_url' => 'not-a-url'])
            ->assertSessionHasErrors('original_url');
    }

    public function test_custom_slug_is_used(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/urls', ['original_url' => 'https://example.com', 'custom_slug' => 'my-link']);
        $this->assertDatabaseHas('urls', ['slug' => 'my-link', 'is_custom_slug' => true]);
    }

    public function test_duplicate_custom_slug_is_rejected(): void
    {
        $user = User::factory()->create();
        Url::factory()->create(['slug' => 'dupe']);

        $this->actingAs($user)->post('/urls', ['original_url' => 'https://example.com', 'custom_slug' => 'dupe'])
            ->assertSessionHasErrors('custom_slug');
    }

    public function test_reserved_slug_is_rejected(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/urls', ['original_url' => 'https://example.com', 'custom_slug' => 'admin'])
            ->assertSessionHasErrors('custom_slug');
    }

    public function test_redirect_loop_is_prevented(): void
    {
        $user = User::factory()->create();
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);

        $this->actingAs($user)->post('/urls', ['original_url' => 'http://'.$host.'/loop'])
            ->assertSessionHasErrors('original_url');
    }
}
