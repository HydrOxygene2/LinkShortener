<?php

namespace Tests\Unit\Jobs;

use App\Jobs\GeolocateClickJob;
use App\Models\Click;
use App\Models\Url;
use App\Services\GeoLocation;
use App\Services\GeoLocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class GeolocateClickJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_updates_click_with_resolved_country_and_city(): void
    {
        $click = Click::factory()->for(Url::factory())->create(['country' => null, 'city' => null]);

        $geo = Mockery::mock(GeoLocationService::class);
        $geo->shouldReceive('lookup')->once()->with('8.8.8.8')->andReturn(new GeoLocation('US', 'San Francisco'));

        (new GeolocateClickJob($click->id, '8.8.8.8'))->handle($geo);

        $this->assertDatabaseHas('clicks', [
            'id' => $click->id,
            'country' => 'US',
            'city' => 'San Francisco',
        ]);
    }

    public function test_leaves_click_untouched_when_lookup_fails(): void
    {
        $click = Click::factory()->for(Url::factory())->create(['country' => null, 'city' => null]);

        $geo = Mockery::mock(GeoLocationService::class);
        $geo->shouldReceive('lookup')->once()->andReturnNull();

        (new GeolocateClickJob($click->id, '8.8.8.8'))->handle($geo);

        $this->assertDatabaseHas('clicks', ['id' => $click->id, 'country' => null, 'city' => null]);
    }
}
