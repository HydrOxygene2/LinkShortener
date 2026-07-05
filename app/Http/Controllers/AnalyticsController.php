<?php

namespace App\Http\Controllers;

use App\Models\Url;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    public function __construct(private readonly AnalyticsService $analytics) {}

    /**
     * Global analytics across all of the authenticated user's links.
     */
    public function index(Request $request): Response
    {
        $userId = (int) $request->user()->id;

        $range = (string) $request->query('range', '30d');
        [$start, $end, $grouping] = $this->analytics->resolveRange(
            $range,
            $request->query('from') ? (string) $request->query('from') : null,
            $request->query('to') ? (string) $request->query('to') : null,
        );

        return Inertia::render('Analytics/Index', [
            'range' => $range,
            'summary' => $this->analytics->globalSummary($userId, $start, $end),
            'clicksOverTime' => $this->analytics->globalClicksOverTime($userId, $start, $end, $grouping),
            'topLinks' => $this->analytics->topLinks($userId, $start, $end),
            'recent' => $this->analytics->recentClicks($userId),
            'referrers' => $this->analytics->globalReferrers($userId, $start, $end),
            'countries' => $this->analytics->globalCountries($userId, $start, $end),
        ]);
    }

    /**
     * Per-link analytics for a URL the authenticated user owns.
     */
    public function show(Request $request, Url $url): Response
    {
        Gate::authorize('view', $url);

        $range = (string) $request->query('range', '30d');
        [$start, $end, $grouping] = $this->analytics->resolveRange(
            $range,
            $request->query('from') ? (string) $request->query('from') : null,
            $request->query('to') ? (string) $request->query('to') : null,
        );

        return Inertia::render('Analytics/Show', [
            'url' => [
                'id' => $url->id,
                'slug' => $url->slug,
                'short_url' => $url->short_url,
                'original_url' => $url->original_url,
                'title' => $url->title,
            ],
            'range' => $range,
            'summary' => $this->analytics->summary($url, $start, $end),
            'clicksOverTime' => $this->analytics->clicksOverTime($url, $start, $end, $grouping),
            'referrers' => $this->analytics->topReferrers($url, $start, $end),
            'browsers' => $this->analytics->browserBreakdown($url, $start, $end),
            'os' => $this->analytics->osBreakdown($url, $start, $end),
            'devices' => $this->analytics->deviceBreakdown($url, $start, $end),
            'countries' => $this->analytics->countryBreakdown($url, $start, $end),
        ]);
    }
}
