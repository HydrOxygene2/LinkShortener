<?php

namespace Tests\Feature\Logging;

use App\Jobs\GeolocateClickJob;
use App\Jobs\RecordClickJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class JobFailureLoggingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Pin the default stack to the DB channel so assertions don't depend on
        // the local .env's LOG_STACK value.
        config(['logging.channels.stack.channels' => ['database']]);
    }

    public function test_record_click_job_logs_on_permanent_failure(): void
    {
        (new RecordClickJob(123, '8.8.8.8', 'curl/8', null))
            ->failed(new RuntimeException('queue died'));

        $this->assertDatabaseHas('logs', [
            'level' => 'error',
            'message' => 'Click recording failed',
        ]);
    }

    public function test_geolocate_click_job_logs_on_permanent_failure(): void
    {
        (new GeolocateClickJob(456, '8.8.8.8'))
            ->failed(new RuntimeException('provider down'));

        $this->assertDatabaseHas('logs', [
            'level' => 'error',
            'message' => 'Click geolocation failed',
        ]);
    }
}
