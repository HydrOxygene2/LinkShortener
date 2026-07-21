<?php

namespace App\Http\Controllers;

use App\Exceptions\SlugGenerationException;
use App\Http\Requests\StoreUrlRequest;
use App\Http\Requests\UpdateUrlRequest;
use App\Models\Url;
use App\Services\UrlShortenerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

class UrlController extends Controller
{
    /** Sort options exposed by the dashboard. */
    private const SORTS = [
        'newest' => ['created_at', 'desc'],
        'oldest' => ['created_at', 'asc'],
        'most_clicks' => ['click_count', 'desc'],
        'least_clicks' => ['click_count', 'asc'],
    ];

    /**
     * The authenticated user's links: searchable, sortable, paginated.
     */
    public function index(Request $request): Response
    {
        $searchParam = $request->query('search');
        $search = is_string($searchParam) ? trim($searchParam) : '';

        $sortParam = $request->query('sort');
        $sort = is_string($sortParam) && array_key_exists($sortParam, self::SORTS) ? $sortParam : 'newest';
        [$column, $direction] = self::SORTS[$sort];

        $urls = Url::belongingTo($request->user())
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('original_url', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%");
                });
            })
            ->orderBy($column, $direction)
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Url $url): array => [
                'id' => $url->id,
                'slug' => $url->slug,
                'short_url' => $url->short_url,
                'original_url' => $url->original_url,
                'title' => $url->title,
                'click_count' => $url->click_count,
                'is_active' => $url->is_active,
                'has_password' => $url->password !== null,
                'expires_at' => $url->expires_at,
                'max_clicks' => $url->max_clicks,
                'created_at' => $url->created_at,
            ]);

        return Inertia::render('Dashboard', [
            'urls' => $urls,
            'filters' => ['search' => $search, 'sort' => $sort],
        ]);
    }

    /**
     * Create a new shortened URL for the authenticated user.
     */
    public function store(StoreUrlRequest $request, UrlShortenerService $shortener): RedirectResponse
    {
        $user = $request->user();

        try {
            if ($user) {
                $url = $shortener->create([
                    ...$request->validated(),
                    'user_id' => $user->id,
                ]);
            } else {
                // Guests: URL only, no user, auto-expiry, no advanced options.
                $url = $shortener->create([
                    'original_url' => $request->validated()['original_url'],
                    'user_id' => null,
                    'expires_at' => now()->addDays((int) config('shortener.guest.default_expiry_days', 30)),
                ]);
                $this->rememberGuestLink($request, $url->slug);
            }
        } catch (InvalidArgumentException $e) {
            // Service-level checks (scheme, own-domain, reserved slug) surface
            // as inline validation errors rather than a 500.
            throw ValidationException::withMessages([
                'original_url' => $e->getMessage(),
            ]);
        } catch (SlugGenerationException $e) {
            // Slug space momentarily exhausted: log and ask the user to retry
            // instead of returning an unhandled 500.
            Log::error('Slug generation failed', [
                'user_id' => $user?->id,
                'exception' => $e,
            ]);

            return back()->withErrors([
                'original_url' => 'We could not generate a unique short link. Please try again.',
            ]);
        }

        return back()->with([
            'success' => 'Your short URL is ready!',
            'short_url' => $url->short_url,
        ]);
    }

    /**
     * Keep a guest's recently created slugs in the session (most recent first).
     */
    private function rememberGuestLink(Request $request, string $slug): void
    {
        $history = array_values(array_unique(array_merge([$slug], $request->session()->get('guest_urls', []))));
        $request->session()->put('guest_urls', array_slice($history, 0, (int) config('shortener.guest.session_history', 10)));
    }

    /**
     * Update an editable link (title, expiry, password, active, max clicks).
     * The original URL and slug are immutable.
     */
    public function update(UpdateUrlRequest $request, Url $url): RedirectResponse
    {
        Gate::authorize('update', $url);

        $data = $request->validated();

        // Password handling: explicit removal wins; otherwise a blank field
        // means "leave unchanged" rather than "clear".
        if (! empty($data['remove_password'])) {
            $data['password'] = null;
        } elseif (empty($data['password'])) {
            unset($data['password']);
        }
        unset($data['remove_password']);

        $url->update($data);

        return back()->with('success', 'Link updated.');
    }

    /**
     * Permanently delete a link and (via FK cascade) all its clicks.
     */
    public function destroy(Url $url): RedirectResponse
    {
        Gate::authorize('delete', $url);

        $url->delete();

        return back()->with('success', 'Link deleted.');
    }

    /**
     * Toggle a link's active/inactive state.
     */
    public function toggle(Url $url): RedirectResponse
    {
        Gate::authorize('toggle', $url);

        $url->update(['is_active' => ! $url->is_active]);

        return back()->with('success', $url->is_active ? 'Link activated.' : 'Link deactivated.');
    }
}
