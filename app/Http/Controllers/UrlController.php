<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUrlRequest;
use App\Services\UrlShortenerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class UrlController extends Controller
{
    /**
     * Create a new shortened URL for the authenticated user.
     */
    public function store(StoreUrlRequest $request, UrlShortenerService $shortener): RedirectResponse
    {
        try {
            $url = $shortener->create([
                ...$request->validated(),
                'user_id' => $request->user()->id,
            ]);
        } catch (InvalidArgumentException $e) {
            // Service-level checks (scheme, own-domain, reserved slug) surface
            // as inline validation errors rather than a 500.
            throw ValidationException::withMessages([
                'original_url' => $e->getMessage(),
            ]);
        }

        return back()->with([
            'success' => 'Your short URL is ready!',
            'short_url' => $url->short_url,
        ]);
    }
}
