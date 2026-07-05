<?php

namespace App\Jobs;

use App\Models\Click;
use App\Services\GeoLocationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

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
}
