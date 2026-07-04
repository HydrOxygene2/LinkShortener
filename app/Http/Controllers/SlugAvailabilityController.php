<?php

namespace App\Http\Controllers;

use App\Services\UrlShortenerService;
use Illuminate\Http\JsonResponse;

class SlugAvailabilityController extends Controller
{
    /**
     * Report whether a custom slug is available.
     *
     * Public, rate-limited endpoint used by the live availability check in the
     * shorten form. Returns { available: bool, reason: "taken"|"reserved"|null }.
     */
    public function __invoke(string $slug, UrlShortenerService $shortener): JsonResponse
    {
        $reserved = $shortener->isSlugReserved($slug);
        $available = $shortener->isSlugAvailable($slug);

        return response()->json([
            'available' => $available,
            'reason' => $reserved ? 'reserved' : (! $available ? 'taken' : null),
        ]);
    }
}
