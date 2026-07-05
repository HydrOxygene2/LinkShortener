<?php

namespace App\Jobs;

use App\Models\Click;
use App\Services\UserAgentParserService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Records a single click for a shortened URL, off the request path.
 *
 * Dispatched (not run inline) by the redirect handler so the visitor's
 * redirect stays fast. Issue #7 will enrich this with referrer analysis and
 * bot flagging; issue #8 will chain geolocation.
 */
class RecordClickJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $urlId,
        public ?string $ipAddress,
        public ?string $userAgent,
        public ?string $referrer,
    ) {}

    /**
     * Execute the job: parse the user agent and persist the click.
     */
    public function handle(UserAgentParserService $parser): void
    {
        $parsed = $parser->parse($this->userAgent);

        Click::create([
            'url_id' => $this->urlId,
            'ip_address' => $this->ipAddress,
            'user_agent' => $this->userAgent,
            'referrer' => $this->referrer,
            'browser' => $parsed['browser'],
            'browser_version' => $parsed['browser_version'],
            'os' => $parsed['os'],
            'device_type' => $parsed['device_type'],
            // country/city are filled by the geolocation job (issue #8).
        ]);
    }
}
