<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\SlugGenerationException;
use App\Http\Controllers\Controller;
use App\Http\Resources\UrlResource;
use App\Models\Url;
use App\Services\AnalyticsService;
use App\Services\UrlShortenerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class UrlController extends Controller
{
    /**
     * GET /api/v1/urls — paginated list of the authenticated user's links.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $searchParam = $request->query('search');
        $search = is_string($searchParam) ? $searchParam : null;

        $urls = Url::belongingTo($request->user())
            ->when($search, function ($q) use ($search) {
                $q->where(fn ($q) => $q->where('title', 'like', "%{$search}%")
                    ->orWhere('original_url', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%"));
            })
            ->latest()
            ->paginate(15);

        return UrlResource::collection($urls);
    }

    /**
     * POST /api/v1/urls — create a short URL.
     */
    public function store(Request $request, UrlShortenerService $shortener): JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url:http,https', 'max:2048'],
            'custom_slug' => ['nullable', 'string', 'min:3', 'max:20', 'regex:/^[a-zA-Z0-9]([a-zA-Z0-9-]*[a-zA-Z0-9])?$/', 'unique:urls,slug'],
            'title' => ['nullable', 'string', 'max:255'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'password' => ['nullable', 'string', 'min:4'],
            'max_clicks' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $url = $shortener->create([
                'original_url' => $data['url'],
                'custom_slug' => $data['custom_slug'] ?? null,
                'title' => $data['title'] ?? null,
                'expires_at' => $data['expires_at'] ?? null,
                'password' => $data['password'] ?? null,
                'user_id' => $request->user()->id,
            ]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['url' => $e->getMessage()]);
        } catch (SlugGenerationException $e) {
            // Slug space momentarily exhausted: log and return a 500 the client
            // can retry, rather than an unhandled error.
            Log::error('Slug generation failed', [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'message' => 'We could not generate a unique short link. Please try again.',
            ], 500);
        }

        if (isset($data['max_clicks'])) {
            $url->update(['max_clicks' => $data['max_clicks']]);
        }

        // Reload so DB defaults (click_count=0, is_active=true) are present.
        return (new UrlResource($url->refresh()))->response()->setStatusCode(201);
    }

    /**
     * GET /api/v1/urls/{url} — a single link with a stats summary.
     */
    public function show(Url $url, AnalyticsService $analytics): JsonResponse
    {
        Gate::authorize('view', $url);

        return (new UrlResource($url))
            ->additional(['stats' => $analytics->summary($url, null, null)])
            ->response();
    }

    /**
     * PATCH /api/v1/urls/{url} — update editable fields.
     */
    public function update(Request $request, Url $url): UrlResource
    {
        Gate::authorize('update', $url);

        $data = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'password' => ['sometimes', 'nullable', 'string', 'min:4'],
            'max_clicks' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $url->update($data);

        return new UrlResource($url->refresh());
    }

    /**
     * DELETE /api/v1/urls/{url} — remove a link (and its clicks).
     */
    public function destroy(Url $url): JsonResponse
    {
        Gate::authorize('delete', $url);

        $url->delete();

        return response()->json(null, 204);
    }

    /**
     * GET /api/v1/urls/{url}/stats — analytics for the link.
     */
    public function stats(Request $request, Url $url, AnalyticsService $analytics): JsonResponse
    {
        Gate::authorize('view', $url);

        $range = (string) $request->query('range', '30d');
        [$start, $end, $grouping] = $analytics->resolveRange($range);

        return response()->json([
            'data' => [
                'range' => $range,
                'summary' => $analytics->summary($url, $start, $end),
                'clicks_over_time' => $analytics->clicksOverTime($url, $start, $end, $grouping),
                'referrers' => $analytics->topReferrers($url, $start, $end),
                'browsers' => $analytics->browserBreakdown($url, $start, $end),
                'os' => $analytics->osBreakdown($url, $start, $end),
                'devices' => $analytics->deviceBreakdown($url, $start, $end),
                'countries' => $analytics->countryBreakdown($url, $start, $end),
            ],
        ]);
    }
}
