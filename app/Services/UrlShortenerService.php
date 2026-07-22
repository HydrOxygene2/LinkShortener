<?php

namespace App\Services;

use App\Exceptions\SlugGenerationException;
use App\Models\Url;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class UrlShortenerService
{
    /** Default number of characters in a generated slug. */
    public const SLUG_LENGTH = 6;

    /** How many times to retry slug generation on a collision before giving up. */
    public const MAX_SLUG_RETRIES = 5;

    /** Maximum accepted length of a destination URL. */
    public const MAX_URL_LENGTH = 2048;

    /** base62 alphabet used for slug generation. */
    private const ALPHABET = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';

    /**
     * Create and persist a shortened link.
     *
     * @param  array{original_url: string, custom_slug?: ?string, title?: ?string, expires_at?: mixed, password?: ?string, user_id?: ?int}  $data
     */
    public function create(array $data): Url
    {
        $originalUrl = (string) ($data['original_url'] ?? '');
        $this->validateUrl($originalUrl);

        $customSlug = $data['custom_slug'] ?? null;

        if ($customSlug !== null && $this->isSlugReserved($customSlug)) {
            throw new InvalidArgumentException("The slug \"{$customSlug}\" is reserved and cannot be used.");
        }

        $slug = $customSlug ?? $this->generateSlug();

        $password = $data['password'] ?? null;

        return Url::create([
            'user_id' => $data['user_id'] ?? null,
            'original_url' => $originalUrl,
            'slug' => $slug,
            'title' => $data['title'] ?? null,
            'is_custom_slug' => $customSlug !== null,
            'password' => $password !== null && $password !== '' ? Hash::make($password) : null,
            'expires_at' => $data['expires_at'] ?? null,
        ]);
    }

    /**
     * Generate a unique, non-reserved base62 slug, retrying on collisions.
     *
     * @throws SlugGenerationException when no unique slug is found within the retry limit.
     */
    public function generateSlug(int $length = self::SLUG_LENGTH): string
    {
        for ($attempt = 0; $attempt < self::MAX_SLUG_RETRIES; $attempt++) {
            $slug = $this->randomSlug($length);

            if ($this->isSlugAvailable($slug)) {
                return $slug;
            }
        }

        throw new SlugGenerationException('Unable to generate a unique slug after '.self::MAX_SLUG_RETRIES.' attempts.');
    }

    /**
     * Whether a slug is on the reserved list (case-insensitive).
     *
     * The list lives in config/shortener.php so it can be edited without code
     * changes and shared with the request validation layer.
     */
    public function isSlugReserved(string $slug): bool
    {
        $reserved = array_map('strtolower', (array) config('shortener.reserved_slugs', []));

        return in_array(strtolower($slug), $reserved, true);
    }

    /**
     * Whether a slug can be used: not reserved and not already taken.
     */
    public function isSlugAvailable(string $slug): bool
    {
        return ! $this->isSlugReserved($slug) && ! Url::where('slug', $slug)->exists();
    }

    /**
     * Validate a destination URL.
     *
     * @throws InvalidArgumentException when the URL is malformed, too long,
     *                                  uses a disallowed scheme, or points at
     *                                  this application (redirect loop).
     */
    public function validateUrl(string $url): void
    {
        if (strlen($url) > self::MAX_URL_LENGTH) {
            throw new InvalidArgumentException('The URL may not be longer than '.self::MAX_URL_LENGTH.' characters.');
        }

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException('The URL is not valid.');
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Only http and https URLs are allowed.');
        }

        if ($this->isOwnDomain($url)) {
            throw new InvalidArgumentException('You cannot shorten a link that points back to this application.');
        }

        if ($this->isBlockedDomain($url)) {
            // Security event: record the attempt to shorten a banned destination.
            Log::warning('Blocked shortening attempt to a banned destination domain', ['url' => $url]);

            throw new InvalidArgumentException('This destination domain is not allowed.');
        }
    }

    /**
     * Whether the URL's host is on the configured destination blocklist.
     *
     * Matches the exact host and any subdomain of a blocked domain (a trailing
     * dot in the host is normalized away first).
     */
    private function isBlockedDomain(string $url): bool
    {
        $host = strtolower(rtrim((string) parse_url($url, PHP_URL_HOST), '.'));

        if ($host === '') {
            return false;
        }

        foreach ((array) config('shortener.blocked_domains', []) as $blocked) {
            $blocked = strtolower(trim((string) $blocked));

            if ($blocked !== '' && ($host === $blocked || str_ends_with($host, '.'.$blocked))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Build a random base62 string of the given length.
     */
    private function randomSlug(int $length): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $slug = '';

        for ($i = 0; $i < $length; $i++) {
            $slug .= self::ALPHABET[random_int(0, $max)];
        }

        return $slug;
    }

    /**
     * Whether the URL's host matches this application's own host.
     */
    private function isOwnDomain(string $url): bool
    {
        $appHost = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $urlHost = strtolower((string) parse_url($url, PHP_URL_HOST));

        return $appHost !== '' && $urlHost === $appHost;
    }
}
