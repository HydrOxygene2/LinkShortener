<?php

namespace Tests\Unit\Jobs;

use App\Jobs\GeolocateClickJob;
use App\Jobs\RecordClickJob;
use App\Models\Click;
use App\Models\Url;
use App\Services\ReferrerParser;
use App\Services\UserAgentParserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RecordClickJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_click_with_parsed_fields(): void
    {
        config(['shortener.geolocation.enabled' => false]);
        $url = Url::factory()->create();

        (new RecordClickJob(
            $url->id,
            '8.8.8.8',
            'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0.0.0 Safari/537.36',
            'https://twitter.com/x',
        ))->handle(app(UserAgentParserService::class), app(ReferrerParser::class));

        $this->assertDatabaseHas('clicks', [
            'url_id' => $url->id,
            'ip_address' => '8.8.8.8',
            'browser' => 'Chrome',
            'os' => 'Windows',
            'referrer_domain' => 'twitter.com',
            'is_bot' => false,
        ]);
    }

    public function test_anonymizes_ip_when_configured(): void
    {
        config(['shortener.privacy.anonymize_ip' => true, 'shortener.geolocation.enabled' => false]);
        $url = Url::factory()->create();

        (new RecordClickJob($url->id, '203.0.113.55', 'curl/8', null))
            ->handle(app(UserAgentParserService::class), app(ReferrerParser::class));

        $this->assertDatabaseHas('clicks', ['url_id' => $url->id, 'ip_address' => '203.0.113.0']);
    }

    public function test_stamps_created_at_in_app_time(): void
    {
        // Freeze app time to a fixed instant distinct from the DB wall clock.
        // With the fix, created_at is stamped via now() and matches the frozen
        // time; without it, the DB's useCurrent() default writes the real clock,
        // which would not equal this frozen value.
        config(['shortener.geolocation.enabled' => false]);
        $frozen = Carbon::parse('2026-01-15 12:00:00');
        $this->travelTo($frozen);

        $url = Url::factory()->create();

        (new RecordClickJob($url->id, '8.8.8.8', 'curl/8', null))
            ->handle(app(UserAgentParserService::class), app(ReferrerParser::class));

        $click = Click::where('url_id', $url->id)->firstOrFail();
        $this->assertNotNull($click->created_at);
        $this->assertSame($frozen->toDateTimeString(), $click->created_at->toDateTimeString());
    }

    public function test_chains_geolocation_when_enabled(): void
    {
        Queue::fake();
        config(['shortener.geolocation.enabled' => true]);
        $url = Url::factory()->create();

        (new RecordClickJob($url->id, '8.8.8.8', 'curl/8', null))
            ->handle(app(UserAgentParserService::class), app(ReferrerParser::class));

        Queue::assertPushed(GeolocateClickJob::class);
    }
}
