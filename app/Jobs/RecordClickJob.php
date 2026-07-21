<?php

namespace App\Jobs;

use App\Models\Click;
use App\Services\ReferrerParser;
use App\Services\UserAgentParserService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records a single click for a shortened URL, off the request path.
 *
 * Dispatched (not run inline) by the redirect handler so the visitor's
 * redirect stays fast. Issue #8 will chain geolocation after this.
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
     * Execute the job: parse the user agent + referrer and persist the click.
     */
    public function handle(UserAgentParserService $parser, ReferrerParser $referrers): void
    {
        $parsed = $parser->parse($this->userAgent);
        $ip = $this->resolveIp();

        $click = Click::create([
            'url_id' => $this->urlId,
            'ip_address' => $ip,
            'user_agent' => $this->userAgent,
            'referrer' => $this->referrer,
            'referrer_domain' => $referrers->domain($this->referrer),
            'browser' => $parsed['browser'],
            'browser_version' => $parsed['browser_version'],
            'os' => $parsed['os'],
            'device_type' => $parsed['device_type'],
            'is_bot' => $parser->isBot($this->userAgent),
            // Stamp in the app timezone (UTC). Click::$timestamps is false, so
            // without this the DB's useCurrent() default writes created_at in the
            // MySQL session timezone, which can differ from now() and drop recent
            // clicks out of bounded analytics ranges (today/7d/30d/90d).
            'created_at' => now(),
            // country/city are filled by the chained geolocation job below.
        ]);

        // Resolve country/city asynchronously (issue #8) — never on this path.
        if ($ip !== null && config('shortener.geolocation.enabled', true)) {
            GeolocateClickJob::dispatch($click->id, $ip);
        }
    }

    /**
     * A click that never recorded is lost analytics data, not a user-facing
     * failure — log it at ERROR so the gap is visible without alerting noise.
     */
    public function failed(Throwable $e): void
    {
        Log::error('Click recording failed', [
            'url_id' => $this->urlId,
            'exception' => $e,
        ]);
    }

    /**
     * Return the IP to store, anonymized when privacy config requires it.
     */
    private function resolveIp(): ?string
    {
        if ($this->ipAddress === null || ! config('shortener.privacy.anonymize_ip')) {
            return $this->ipAddress;
        }

        return $this->anonymize($this->ipAddress);
    }

    /**
     * Zero out the last octet (IPv4) or trailing segments (IPv6) so a click
     * can't be tied back to a single address.
     */
    private function anonymize(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            $parts[3] = '0';

            return implode('.', $parts);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $parts = explode(':', $ip);
            // Keep the first 4 hextets (network), zero the rest.
            $kept = array_slice($parts, 0, 4);

            return implode(':', array_pad($kept, 4, '0')).'::';
        }

        return $ip;
    }
}
