<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user()?->loadMissing('media'),
                // A capability flag rather than the role/permission relations —
                // the nav only needs to know whether to show the admin links.
                //
                // Note that can() itself hydrates the roles and permissions
                // relations on the user instance shared above, so User::$hidden
                // lists both to keep them out of the payload. Removing them from
                // $hidden would leak every role name into every response.
                'can' => [
                    'accessAdmin' => (bool) $request->user()?->can('access admin'),
                ],
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'short_url' => $request->session()->get('short_url'),
                'token' => $request->session()->get('token'),
            ],
        ]);
    }
}
