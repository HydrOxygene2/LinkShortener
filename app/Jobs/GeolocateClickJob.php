<?php

namespace App\Jobs;

use App\Models\Click;
use App\Services\GeoLocationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Resolves a click's IP to country/city, off the redirect path.
 *
 * Chained after RecordClickJob so it never slows the redirect. Retries a few
 * times because it may depend on an external provider.
 */
class GeolocateClickJob implements ShouldQueue
{
    use Queueable;

    /** Retry on transient provider/network failures. */
    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public int $clickId,
        public string $ipAddress,
    ) {}

    public function handle(GeoLocationService $geo): void
    {
        $location = $geo->lookup($this->ipAddress);

        if ($location) {
            Click::where('id', $this->clickId)->update([
                'country' => $location->countryCode,
                'city' => $location->city,
            ]);
        }
    }

    /**
     * Runs after all retries are exhausted. Geolocation is best-effort, so a
     * permanent failure just leaves country/city null — log it at ERROR.
     */
    public function failed(Throwable $e): void
    {
        Log::error('Click geolocation failed', [
            'click_id' => $this->clickId,
            'exception' => $e,
        ]);
    }
}
