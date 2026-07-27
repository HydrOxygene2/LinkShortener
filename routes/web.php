<?php

use App\Http\Controllers\Admin\LogViewerController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\RedirectController;
use App\Http\Controllers\SlugAvailabilityController;
use App\Http\Controllers\UrlController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function (Request $request) {
    // Guests see their recent session-created links; authenticated users don't.
    $guestLinks = $request->user()
        ? []
        : collect($request->session()->get('guest_urls', []))
            ->map(fn (string $slug) => rtrim((string) config('app.url'), '/').'/'.$slug)
            ->values();

    return Inertia::render('Home', ['guestLinks' => $guestLinks]);
})->name('home');

// The "My Links" dashboard: the authenticated user's links.
Route::get('dashboard', [UrlController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// Global analytics overview across all the user's links.
Route::get('analytics', [AnalyticsController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('analytics');

// Admin area (issue #48). Gated by the 'access admin' permission (granted to
// the admin role) rather than the role directly, so access is driven by
// permissions and any future admin-capable role works without changing routes.
Route::get('admin', [AdminController::class, 'index'])
    ->middleware(['auth', 'verified', 'permission:access admin'])
    ->name('admin.dashboard');

// Admin log viewer (issue #55). Same permission gate as the dashboard.
Route::middleware(['auth', 'verified', 'permission:access admin'])->group(function () {
    Route::get('admin/logs', [LogViewerController::class, 'index'])->name('admin.logs.index');

    // whereNumber so a non-numeric segment 404s on the route rather than
    // reaching implicit binding (and never falls through to the slug catch-all).
    Route::get('admin/logs/{log}', [LogViewerController::class, 'show'])
        ->whereNumber('log')
        ->name('admin.logs.show');
});

// Create a shortened URL. Guests allowed (throttled per IP); auth users per user.
Route::post('urls', [UrlController::class, 'store'])
    ->middleware('throttle:url-creation')
    ->name('urls.store');

// Manage an existing link (owner-only, enforced by UrlPolicy).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::put('urls/{url}', [UrlController::class, 'update'])->name('urls.update');
    Route::delete('urls/{url}', [UrlController::class, 'destroy'])->name('urls.destroy');
    Route::patch('urls/{url}/toggle', [UrlController::class, 'toggle'])->name('urls.toggle');

    // Per-link analytics (owner-only).
    Route::get('urls/{url}/analytics', [AnalyticsController::class, 'show'])->name('urls.analytics');

    // QR codes (owner-only).
    Route::get('urls/{url}/qr', [QrCodeController::class, 'show'])->name('urls.qr');
    Route::get('urls/{url}/qr/download', [QrCodeController::class, 'download'])->name('urls.qr.download');
    Route::post('urls/{url}/qr/logo', [QrCodeController::class, 'uploadLogo'])->name('urls.qr.logo.store');
    Route::delete('urls/{url}/qr/logo', [QrCodeController::class, 'removeLogo'])->name('urls.qr.logo.destroy');
});

// Public, rate-limited slug availability check for the live form indicator.
Route::get('api/slugs/{slug}/available', SlugAvailabilityController::class)
    ->where('slug', '[a-zA-Z0-9-]+')
    ->middleware('throttle:slug-availability')
    ->name('slugs.available');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Verify a password-protected link (rate limited per slug+IP).
Route::post('/{slug}/verify', [RedirectController::class, 'verifyPassword'])
    ->where('slug', '[a-zA-Z0-9-]+')
    ->middleware('throttle:password-verify')
    ->name('redirect.verify');

// Public slug redirect. MUST stay the LAST route so it never shadows real
// application paths; the constraint limits it to single-segment slugs.
Route::get('/{slug}', [RedirectController::class, 'handle'])
    ->where('slug', '[a-zA-Z0-9-]+')
    ->middleware('throttle:redirect')
    ->name('redirect');
