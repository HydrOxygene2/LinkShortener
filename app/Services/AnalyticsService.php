<?php

namespace App\Services;

use App\Models\Url;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates click analytics for a single URL using database-level GROUP BY
 * (never loading raw clicks into PHP). Extended with global methods in #14.
 */
class AnalyticsService
{
    /**
     * Resolve a range key (or custom from/to) into [start, end, grouping].
     * start=null means all-time. grouping is 'hour' or 'day'.
     *
     * @return array{0: ?Carbon, 1: ?Carbon, 2: string}
     */
    public function resolveRange(string $range, ?string $from = null, ?string $to = null): array
    {
        return match ($range) {
            'today' => [now()->startOfDay(), now(), 'hour'],
            '7d' => [now()->subDays(7), now(), 'day'],
            '90d' => [now()->subDays(90), now(), 'day'],
            'all' => [null, null, 'day'],
            'custom' => [
                $this->parseOrNull($from)?->startOfDay() ?? now()->subDays(30),
                $this->parseOrNull($to)?->endOfDay() ?? now(),
                'day',
            ],
            default => [now()->subDays(30), now(), 'day'], // 30d
        };
    }

    /**
     * Parse a user-supplied date, returning null when it is missing or
     * unparseable so a bad ?from=/&to= falls back to the default window
     * instead of throwing an uncaught InvalidFormatException (HTTP 500).
     */
    private function parseOrNull(?string $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return rescue(fn () => Carbon::parse($value), null, false);
    }

    /**
     * Base clicks query for a URL within an optional window.
     */
    private function clicks(Url $url, ?Carbon $start, ?Carbon $end): Builder
    {
        return DB::table('clicks')
            ->where('url_id', $url->id)
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('created_at', '<=', $end));
    }

    /**
     * Headline numbers for the range.
     *
     * @return array{total:int, unique_visitors:int, avg_per_day:float, top_referrer:string, top_country:?string}
     */
    public function summary(Url $url, ?Carbon $start, ?Carbon $end): array
    {
        $total = (clone $this->clicks($url, $start, $end))->count();
        $unique = (clone $this->clicks($url, $start, $end))->distinct('ip_address')->count('ip_address');

        $days = $start ? max(1, $start->diffInDays($end ?? now()) + 1) : max(1, $this->lifespanDays($url));

        return [
            'total' => $total,
            'unique_visitors' => $unique,
            'avg_per_day' => round($total / $days, 1),
            'top_referrer' => $this->topReferrers($url, $start, $end, 1)[0]['domain'] ?? 'Direct',
            'top_country' => $this->countryBreakdown($url, $start, $end, 1)[0]['country'] ?? null,
        ];
    }

    /**
     * Clicks grouped by hour (today) or day.
     *
     * @return list<array{date:string, clicks:int}>
     */
    public function clicksOverTime(Url $url, ?Carbon $start, ?Carbon $end, string $grouping): array
    {
        return $this->clicks($url, $start, $end)
            ->selectRaw($this->dateExpression($grouping, 'created_at').' as date, COUNT(*) as clicks')
            ->groupBy('date')->orderBy('date')
            ->get()->map(fn ($r) => ['date' => $r->date, 'clicks' => (int) $r->clicks])->all();
    }

    /**
     * Driver-aware date-grouping SQL expression (MySQL in prod, SQLite in tests).
     */
    private function dateExpression(string $grouping, string $column): string
    {
        $pattern = $grouping === 'hour' ? '%Y-%m-%d %H:00' : '%Y-%m-%d';

        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('{$pattern}', {$column})"
            : "DATE_FORMAT({$column}, '{$pattern}')";
    }

    /**
     * @return list<array{domain:string, clicks:int}>
     */
    public function topReferrers(Url $url, ?Carbon $start, ?Carbon $end, int $limit = 10): array
    {
        return $this->clicks($url, $start, $end)
            ->selectRaw("COALESCE(NULLIF(referrer_domain, ''), 'Direct') as domain, COUNT(*) as clicks")
            ->groupBy('domain')->orderByDesc('clicks')->limit($limit)
            ->get()->map(fn ($r) => ['domain' => $r->domain, 'clicks' => (int) $r->clicks])->all();
    }

    /** @return list<array{label:string, clicks:int, percentage:float}> */
    public function browserBreakdown(Url $url, ?Carbon $start, ?Carbon $end): array
    {
        return $this->breakdown($url, $start, $end, 'browser');
    }

    /** @return list<array{label:string, clicks:int, percentage:float}> */
    public function osBreakdown(Url $url, ?Carbon $start, ?Carbon $end): array
    {
        return $this->breakdown($url, $start, $end, 'os');
    }

    /** @return list<array{label:string, clicks:int, percentage:float}> */
    public function deviceBreakdown(Url $url, ?Carbon $start, ?Carbon $end): array
    {
        return $this->breakdown($url, $start, $end, 'device_type');
    }

    /**
     * @return list<array{country:string, name:string, clicks:int}>
     */
    public function countryBreakdown(Url $url, ?Carbon $start, ?Carbon $end, int $limit = 20): array
    {
        return $this->clicks($url, $start, $end)
            ->whereNotNull('country')
            ->selectRaw('country, COUNT(*) as clicks')
            ->groupBy('country')->orderByDesc('clicks')->limit($limit)
            ->get()->map(fn ($r) => [
                'country' => $r->country,
                'name' => $this->countryName($r->country),
                'clicks' => (int) $r->clicks,
            ])->all();
    }

    /**
     * Generic "group by column with percentages" breakdown.
     *
     * @return list<array{label:string, clicks:int, percentage:float}>
     */
    private function breakdown(Url $url, ?Carbon $start, ?Carbon $end, string $column): array
    {
        $rows = $this->clicks($url, $start, $end)
            ->selectRaw("COALESCE(NULLIF({$column}, ''), 'Unknown') as label, COUNT(*) as clicks")
            ->groupBy('label')->orderByDesc('clicks')->get();

        $total = $rows->sum('clicks') ?: 1;

        return $rows->map(fn ($r) => [
            'label' => $r->label,
            'clicks' => (int) $r->clicks,
            'percentage' => round($r->clicks / $total * 100, 1),
        ])->all();
    }

    // ---- Global (all of a user's links) ------------------------------------

    /**
     * Base clicks query across all of a user's links within a window.
     */
    private function userClicks(int $userId, ?Carbon $start, ?Carbon $end): Builder
    {
        return DB::table('clicks')
            ->join('urls', 'clicks.url_id', '=', 'urls.id')
            ->where('urls.user_id', $userId)
            ->when($start, fn ($q) => $q->where('clicks.created_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('clicks.created_at', '<=', $end));
    }

    /**
     * @return array{total_links:int, total_clicks:int, unique_visitors:int, avg_per_link:float, best_link:?array{slug:string, clicks:int}}
     */
    public function globalSummary(int $userId, ?Carbon $start, ?Carbon $end): array
    {
        $totalLinks = DB::table('urls')->where('user_id', $userId)
            ->when($start, fn ($q) => $q->where('created_at', '>=', $start))
            ->when($end, fn ($q) => $q->where('created_at', '<=', $end))
            ->count();

        $totalClicks = (clone $this->userClicks($userId, $start, $end))->count();
        $unique = (clone $this->userClicks($userId, $start, $end))->distinct('clicks.ip_address')->count('clicks.ip_address');
        $best = $this->topLinks($userId, $start, $end, 1)[0] ?? null;

        return [
            'total_links' => $totalLinks,
            'total_clicks' => $totalClicks,
            'unique_visitors' => $unique,
            'avg_per_link' => $totalLinks ? round($totalClicks / $totalLinks, 1) : 0.0,
            'best_link' => $best ? ['slug' => $best['slug'], 'clicks' => $best['clicks']] : null,
        ];
    }

    /**
     * @return list<array{date:string, clicks:int}>
     */
    public function globalClicksOverTime(int $userId, ?Carbon $start, ?Carbon $end, string $grouping): array
    {
        return $this->userClicks($userId, $start, $end)
            ->selectRaw($this->dateExpression($grouping, 'clicks.created_at').' as date, COUNT(*) as clicks')
            ->groupBy('date')->orderBy('date')
            ->get()->map(fn ($r) => ['date' => $r->date, 'clicks' => (int) $r->clicks])->all();
    }

    /**
     * Top links by clicks in the window.
     *
     * @return list<array{id:int, slug:string, title:?string, original_url:string, clicks:int}>
     */
    public function topLinks(int $userId, ?Carbon $start, ?Carbon $end, int $limit = 10): array
    {
        return $this->userClicks($userId, $start, $end)
            ->selectRaw('urls.id, urls.slug, urls.title, urls.original_url, COUNT(*) as clicks')
            ->groupBy('urls.id', 'urls.slug', 'urls.title', 'urls.original_url')
            ->orderByDesc('clicks')->limit($limit)
            ->get()->map(fn ($r) => [
                'id' => (int) $r->id,
                'slug' => $r->slug,
                'title' => $r->title,
                'original_url' => $r->original_url,
                'clicks' => (int) $r->clicks,
            ])->all();
    }

    /**
     * Most recent clicks across all links.
     *
     * @return list<array{slug:string, title:?string, country:?string, browser:?string, device_type:?string, referrer_domain:?string, created_at:string}>
     */
    public function recentClicks(int $userId, int $limit = 20): array
    {
        return DB::table('clicks')
            ->join('urls', 'clicks.url_id', '=', 'urls.id')
            ->where('urls.user_id', $userId)
            ->orderByDesc('clicks.created_at')->limit($limit)
            ->get(['urls.slug', 'urls.title', 'clicks.country', 'clicks.browser', 'clicks.device_type', 'clicks.referrer_domain', 'clicks.created_at'])
            ->map(fn ($r) => [
                'slug' => $r->slug,
                'title' => $r->title,
                'country' => $r->country,
                'browser' => $r->browser,
                'device_type' => $r->device_type,
                'referrer_domain' => $r->referrer_domain,
                'created_at' => $r->created_at,
            ])->all();
    }

    /**
     * @return list<array{domain:string, clicks:int}>
     */
    public function globalReferrers(int $userId, ?Carbon $start, ?Carbon $end, int $limit = 10): array
    {
        return $this->userClicks($userId, $start, $end)
            ->selectRaw("COALESCE(NULLIF(clicks.referrer_domain, ''), 'Direct') as domain, COUNT(*) as clicks")
            ->groupBy('domain')->orderByDesc('clicks')->limit($limit)
            ->get()->map(fn ($r) => ['domain' => $r->domain, 'clicks' => (int) $r->clicks])->all();
    }

    /**
     * @return list<array{country:string, name:string, clicks:int}>
     */
    public function globalCountries(int $userId, ?Carbon $start, ?Carbon $end, int $limit = 10): array
    {
        return $this->userClicks($userId, $start, $end)
            ->whereNotNull('clicks.country')
            ->selectRaw('clicks.country as country, COUNT(*) as clicks')
            ->groupBy('country')->orderByDesc('clicks')->limit($limit)
            ->get()->map(fn ($r) => ['country' => $r->country, 'name' => $this->countryName($r->country), 'clicks' => (int) $r->clicks])->all();
    }

    private function lifespanDays(Url $url): int
    {
        return (int) $url->created_at->diffInDays(now()) + 1;
    }

    private function countryName(string $code): string
    {
        if (class_exists(\Locale::class)) {
            $name = \Locale::getDisplayRegion('-'.$code, 'en');
            if ($name && $name !== $code) {
                return $name;
            }
        }

        return $code;
    }
}
