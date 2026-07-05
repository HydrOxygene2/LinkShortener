<?php

namespace App\Services;

/**
 * Extracts and categorizes HTTP referrers.
 *
 * Used by the click pipeline to store a normalized referrer domain, and by the
 * analytics layer (issues #13/#14) to group traffic by source category.
 */
class ReferrerParser
{
    /** Known social referrer domains. */
    private const SOCIAL = [
        'twitter.com', 'x.com', 't.co', 'facebook.com', 'l.facebook.com',
        'linkedin.com', 'lnkd.in', 'reddit.com', 'out.reddit.com', 'instagram.com',
        'youtube.com', 'pinterest.com', 'tiktok.com',
    ];

    /** Known search-engine referrer domains. */
    private const SEARCH = [
        'google.com', 'bing.com', 'duckduckgo.com', 'yahoo.com',
        'yandex.com', 'baidu.com', 'ecosia.org',
    ];

    /**
     * Extract the host from a referrer URL, e.g. "https://twitter.com/x" → "twitter.com".
     * A leading "www." is stripped. Returns null for empty/invalid referrers.
     */
    public function domain(?string $referrer): ?string
    {
        if ($referrer === null || trim($referrer) === '') {
            return null;
        }

        $host = parse_url($referrer, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        return strtolower(preg_replace('/^www\./', '', $host));
    }

    /**
     * Categorize a referrer as one of: social, search, direct, other.
     * "direct" means there was no referrer.
     */
    public function category(?string $referrer): string
    {
        $domain = $this->domain($referrer);

        if ($domain === null) {
            return 'direct';
        }

        if ($this->matches($domain, self::SOCIAL)) {
            return 'social';
        }

        if ($this->matches($domain, self::SEARCH)) {
            return 'search';
        }

        return 'other';
    }

    /**
     * Whether the domain equals or is a subdomain of any entry in the list.
     *
     * @param  list<string>  $list
     */
    private function matches(string $domain, array $list): bool
    {
        foreach ($list as $known) {
            if ($domain === $known || str_ends_with($domain, '.'.$known)) {
                return true;
            }
        }

        return false;
    }
}
