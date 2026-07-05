<?php

namespace App\Services;

/**
 * Lightweight, dependency-free user-agent parser.
 *
 * Extracts browser, browser version, OS and device type from a raw UA string.
 * Kept deliberately simple and self-contained so it is trivially unit-testable.
 * Issue #7 will extend this (bot detection, referrer analysis, more patterns).
 */
class UserAgentParserService
{
    /**
     * Parse a raw user-agent string into its component parts.
     *
     * @return array{browser: string, browser_version: ?string, os: string, device_type: string}
     */
    public function parse(?string $userAgent): array
    {
        $ua = $userAgent ?? '';

        return [
            'browser' => $this->browser($ua),
            'browser_version' => $this->browserVersion($ua),
            'os' => $this->os($ua),
            'device_type' => $this->deviceType($ua),
        ];
    }

    private function browser(string $ua): string
    {
        return match (true) {
            // Order matters: Edge/Opera/Brave masquerade as Chrome.
            str_contains($ua, 'Edg') => 'Edge',
            str_contains($ua, 'OPR') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox') => 'Firefox',
            str_contains($ua, 'Chrome') => 'Chrome',
            str_contains($ua, 'Safari') => 'Safari',
            default => 'Unknown',
        };
    }

    private function browserVersion(string $ua): ?string
    {
        $patterns = [
            'Edge' => '/Edg\/([0-9.]+)/',
            'Opera' => '/(?:OPR|Opera)\/([0-9.]+)/',
            'Firefox' => '/Firefox\/([0-9.]+)/',
            'Chrome' => '/Chrome\/([0-9.]+)/',
            'Safari' => '/Version\/([0-9.]+)/',
        ];

        $browser = $this->browser($ua);

        if (isset($patterns[$browser]) && preg_match($patterns[$browser], $ua, $m)) {
            return $m[1];
        }

        return null;
    }

    private function os(string $ua): string
    {
        return match (true) {
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') || str_contains($ua, 'iPod') => 'iOS',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown',
        };
    }

    private function deviceType(string $ua): string
    {
        return match (true) {
            $this->isBot($ua) => 'bot',
            str_contains($ua, 'iPad') || (str_contains($ua, 'Android') && ! str_contains($ua, 'Mobile')) => 'tablet',
            str_contains($ua, 'Mobile') || str_contains($ua, 'iPhone') || str_contains($ua, 'Android') => 'mobile',
            default => 'desktop',
        };
    }

    /**
     * Whether the user agent looks like a bot/crawler.
     */
    public function isBot(?string $userAgent): bool
    {
        return (bool) preg_match('/bot|crawl|spider|slurp|bing|google|facebookexternalhit|duckduck/i', $userAgent ?? '');
    }
}
