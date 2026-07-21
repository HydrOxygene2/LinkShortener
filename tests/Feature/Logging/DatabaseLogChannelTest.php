<?php

namespace Tests\Feature\Logging;

use App\Models\LogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class DatabaseLogChannelTest extends TestCase
{
    use RefreshDatabase;

    public function test_error_is_persisted_to_the_logs_table(): void
    {
        Log::channel('database')->error('Something broke', ['order_id' => 42]);

        $this->assertDatabaseHas('logs', [
            'level' => 'error',
            'level_name' => 'ERROR',
            'message' => 'Something broke',
        ]);

        $row = LogEntry::firstOrFail();
        $this->assertSame(['order_id' => 42], $row->context);
    }

    public function test_records_below_the_channel_level_are_ignored(): void
    {
        Log::channel('database')->info('Just an info message');

        $this->assertDatabaseCount('logs', 0);
    }

    public function test_exception_metadata_is_captured(): void
    {
        Log::channel('database')->error('Boom', ['exception' => new RuntimeException('kaboom')]);

        $row = LogEntry::firstOrFail();
        $this->assertSame(RuntimeException::class, $row->exception_class);
        $this->assertNotNull($row->trace);
        // The raw exception object must not leak into the stored context.
        $this->assertArrayNotHasKey('exception', (array) $row->context);
    }

    public function test_insert_failure_is_swallowed(): void
    {
        // Simulate the backing table being unavailable: the handler must degrade
        // silently rather than throw and take down the caller.
        Schema::drop('logs');

        Log::channel('database')->error('This must not throw');

        // Reaching this line means no exception bubbled out of the logger.
        $this->assertTrue(true);
    }
}
