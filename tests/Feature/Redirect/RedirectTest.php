<?php

namespace Tests\Feature\Redirect;

use App\Jobs\RecordClickJob;
use App\Models\Url;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RedirectTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_slug_redirects_with_302(): void
    {
        Queue::fake();
        $url = Url::factory()->create(['slug' => 'go', 'original_url' => 'https://example.com/dest', 'is_active' => true]);

        $this->get('/go')->assertStatus(302)->assertRedirect('https://example.com/dest');
    }

    public function test_redirect_dispatches_job_and_increments(): void
    {
        Queue::fake();
        $url = Url::factory()->create(['slug' => 'go2', 'is_active' => true, 'click_count' => 0]);

        $this->get('/go2');

        Queue::assertPushed(RecordClickJob::class);
        $this->assertSame(1, $url->refresh()->click_count);
    }

    public function test_nonexistent_slug_returns_404(): void
    {
        $this->get('/missing')->assertStatus(404);
    }

    public function test_inactive_slug_returns_404(): void
    {
        Url::factory()->create(['slug' => 'off', 'is_active' => false]);
        $this->get('/off')->assertStatus(404);
    }

    public function test_expired_slug_returns_410(): void
    {
        Url::factory()->expired()->create(['slug' => 'gone', 'is_active' => true]);
        $this->get('/gone')->assertStatus(410);
    }

    public function test_max_clicks_returns_429(): void
    {
        Url::factory()->create(['slug' => 'capped', 'is_active' => true, 'max_clicks' => 5, 'click_count' => 5]);
        $this->get('/capped')->assertStatus(429);
    }

    public function test_password_protected_shows_prompt_not_redirect(): void
    {
        Url::factory()->create(['slug' => 'locked', 'is_active' => true, 'password' => 'secret']);

        $this->get('/locked')->assertOk()->assertInertia(fn ($page) => $page->component('PasswordPrompt'));
    }

    public function test_correct_password_redirects(): void
    {
        Queue::fake();
        Url::factory()->create(['slug' => 'locked2', 'is_active' => true, 'original_url' => 'https://example.com/x', 'password' => 'secret']);

        $this->post('/locked2/verify', ['password' => 'secret'])->assertRedirect('https://example.com/x');
    }

    public function test_incorrect_password_shows_error(): void
    {
        Url::factory()->create(['slug' => 'locked3', 'is_active' => true, 'password' => 'secret']);

        $this->post('/locked3/verify', ['password' => 'wrong'])->assertSessionHasErrors('password');
    }
}
