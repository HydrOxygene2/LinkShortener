<?php

namespace App\Http\Controllers;

use App\Models\Click;
use App\Models\Url;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin area (issue #48). Access is gated by the `permission:access admin`
 * middleware on the route, so no per-action authorization is repeated here.
 */
class AdminController extends Controller
{
    /**
     * Admin dashboard: platform-wide totals and the most recent users.
     */
    public function index(): Response
    {
        // Roles eager-loaded to avoid an N+1 per user (issue #46).
        $users = User::with('roles:id,name')
            ->latest()
            ->take(25)
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->roles->pluck('name'),
                'created_at' => $user->created_at,
            ]);

        return Inertia::render('admin/Dashboard', [
            'stats' => [
                'users' => User::count(),
                'links' => Url::count(),
                'clicks' => Click::count(),
            ],
            'users' => $users,
        ]);
    }
}
