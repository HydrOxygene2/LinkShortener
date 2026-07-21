<?php

namespace Tests\Feature\Logging;

use App\Models\Url;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class QrLogoUploadLoggingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pin the default stack to the DB channel so assertions don't depend on
        // the local .env's LOG_STACK value.
        config(['logging.channels.stack.channels' => ['database']]);
    }

    public function test_storage_failure_is_logged_and_returns_friendly_error(): void
    {
        $user = User::factory()->create();
        $url = Url::factory()->create(['user_id' => $user->id]);

        // Force the storage layer to fail after validation passes.
        Storage::shouldReceive('deleteDirectory')
            ->once()
            ->andThrow(new RuntimeException('disk unavailable'));

        $response = $this->actingAs($user)->post(route('urls.qr.logo.store', $url), [
            'logo' => UploadedFile::fake()->image('logo.png', 64, 64),
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors('logo');

        $this->assertDatabaseHas('logs', [
            'level' => 'error',
            'message' => 'QR logo upload failed',
        ]);
    }
}
