<?php

namespace App\Http\Controllers;

use App\Jobs\RecordClickJob;
use App\Models\Url;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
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

        // Expired links show a styled page instead of redirecting.
        if ($url->isExpired()) {
            return Inertia::render('Errors/LinkExpired', [
                'expiredAt' => $url->expires_at->diffForHumans(),
            ])->toResponse($request)->setStatusCode(410);
        }

        // Password-protected links prompt first, unless already unlocked this session.
        if ($url->password && ! $this->hasUnlocked($request, $url)) {
            return Inertia::render('PasswordPrompt', [
                'slug' => $url->slug,
                'title' => $url->title ?? 'Protected Link',
            ])->toResponse($request);
        }

        // Enforce an optional maximum-clicks limit.
        if ($this->limitReached($url)) {
            return Inertia::render('Errors/LinkLimitReached')->toResponse($request)->setStatusCode(429);
        }

        return $this->recordAndRedirect($request, $url);
    }

    /**
     * Verify a submitted password for a protected link, then redirect.
     */
    public function verifyPassword(Request $request, string $slug): Response
    {
        $request->validate(['password' => ['required', 'string']]);

        $url = Url::where('slug', $slug)->where('is_active', true)->firstOrFail();

        // Re-check expiry in case the link expired while the prompt was open.
        if ($url->isExpired()) {
            return Inertia::render('Errors/LinkExpired', [
                'expiredAt' => $url->expires_at->diffForHumans(),
            ])->toResponse($request)->setStatusCode(410);
        }

        if (! $url->password || ! Hash::check($request->input('password'), $url->password)) {
            Log::info('Failed password attempt for protected link', ['slug' => $slug, 'ip' => $request->ip()]);

            return back()->withErrors(['password' => 'Incorrect password.']);
        }

        // Remember access for this session so the prompt isn't shown again.
        $request->session()->put("url_access.{$url->id}", true);

        if ($this->limitReached($url)) {
            return Inertia::render('Errors/LinkLimitReached')->toResponse($request)->setStatusCode(429);
        }

        return $this->recordAndRedirect($request, $url);
    }

    /**
     * Whether the visitor already unlocked this link in the current session.
     */
    private function hasUnlocked(Request $request, Url $url): bool
    {
        return (bool) $request->session()->get("url_access.{$url->id}", false);
    }

    /**
     * Whether the link has reached its optional max-clicks limit.
     */
    private function limitReached(Url $url): bool
    {
        return $url->max_clicks !== null && $url->click_count >= $url->max_clicks;
    }

    /**
     * Queue the click (never blocking the redirect) and 302 to the destination.
     */
    private function recordAndRedirect(Request $request, Url $url): RedirectResponse
    {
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
