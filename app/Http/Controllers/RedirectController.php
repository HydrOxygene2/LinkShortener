<?php

namespace App\Http\Controllers;

use App\Jobs\RecordClickJob;
use App\Models\Url;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class RedirectController extends Controller
{
    /**
     * Resolve a slug and redirect to its destination, recording the click.
     *
     * Heavy work (click recording, UA parsing) is queued so the redirect stays
     * fast (<100ms). Branch order: not-found → expired → password → max-clicks.
     */
    public function handle(Request $request, string $slug): Response
    {
        // Lookup: only active links are eligible. Inactive/unknown → 404.
        $url = Url::where('slug', $slug)->where('is_active', true)->first();

        if (! $url) {
            return Inertia::render('Errors/LinkNotFound')->toResponse($request)->setStatusCode(404);
        }

        // Expired links show a styled page (handled fully in issue #10).
        if ($url->expires_at && $url->expires_at->isPast()) {
            return Inertia::render('Errors/LinkExpired', [
                'expiredAt' => $url->expires_at->diffForHumans(),
            ])->toResponse($request)->setStatusCode(410);
        }

        // Password-protected links prompt before redirecting (built in issue #11).
        if ($url->password) {
            return Inertia::render('PasswordPrompt', [
                'slug' => $url->slug,
                'title' => $url->title ?? 'Protected Link',
            ])->toResponse($request);
        }

        // Enforce an optional maximum-clicks limit.
        if ($url->max_clicks !== null && $url->click_count >= $url->max_clicks) {
            return Inertia::render('Errors/LinkLimitReached')->toResponse($request)->setStatusCode(429);
        }

        // Record the click asynchronously and bump the denormalized counter.
        // Click tracking must never break the redirect, so a queue/DB failure is
        // reported and swallowed rather than surfaced to the visitor.
        try {
            RecordClickJob::dispatch(
                $url->id,
                $request->ip(),
                $request->userAgent(),
                $request->header('referer'),
            );

            $url->increment('click_count');
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->away($url->original_url, 302);
    }
}
