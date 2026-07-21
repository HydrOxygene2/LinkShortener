<?php

namespace Tests\Feature\Logging;

use App\Exceptions\SlugGenerationException;
use App\Models\User;
use App\Services\UrlShortenerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class ExceptionLoggingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pin the default stack to the DB channel so assertions don't depend on
        // the local .env's LOG_STACK value.
        config(['logging.channels.stack.channels' => ['database']]);
    }

    public function test_slug_exhaustion_is_logged_and_returns_a_friendly_error(): void
    {
        $this->mock(UrlShortenerService::class, function (MockInterface $mock) {
            $mock->shouldReceive('create')
                ->once()
                ->andThrow(new SlugGenerationException('Unable to generate a unique slug after 5 attempts.'));
        });

        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('urls.store'), [
            'original_url' => 'https://example.com/some/page',
        ]);

        // User sees a friendly inline error, not an unhandled 500.
        $response->assertRedirect();
        $response->assertSessionHasErrors('original_url');

        // The failure is captured at ERROR in the queryable log store.
        $this->assertDatabaseHas('logs', [
            'level' => 'error',
            'message' => 'Slug generation failed',
        ]);
    }

    public function test_api_slug_exhaustion_returns_500_json_and_is_logged(): void
    {
        $this->mock(UrlShortenerService::class, function (MockInterface $mock) {
            $mock->shouldReceive('create')
                ->once()
                ->andThrow(new SlugGenerationException('Unable to generate a unique slug after 5 attempts.'));
        });

        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/v1/urls', [
            'url' => 'https://example.com/some/page',
        ]);

        $response->assertStatus(500);
        $response->assertExactJson([
            'message' => 'We could not generate a unique short link. Please try again.',
        ]);

        $this->assertDatabaseHas('logs', [
            'level' => 'error',
            'message' => 'Slug generation failed',
        ]);
    }

    public function test_guest_slug_exhaustion_logs_with_null_user(): void
    {
        config(['shortener.guest.enabled' => true]);

        $this->mock(UrlShortenerService::class, function (MockInterface $mock) {
            $mock->shouldReceive('create')
                ->once()
                ->andThrow(new SlugGenerationException('exhausted'));
        });

        $response = $this->post(route('urls.store'), [
            'original_url' => 'https://example.com/guest',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors('original_url');
        $this->assertDatabaseHas('logs', ['level' => 'error', 'message' => 'Slug generation failed']);
    }
}
