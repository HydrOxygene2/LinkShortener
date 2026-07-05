<?php

use App\Http\Controllers\RedirectController;
use App\Http\Controllers\SlugAvailabilityController;
use App\Http\Controllers\UrlController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Home');
})->name('home');

// The "My Links" dashboard: the authenticated user's links.
Route::get('dashboard', [UrlController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// Create a shortened URL (guest shortening comes in a later issue).
Route::post('urls', [UrlController::class, 'store'])
    ->middleware('auth')
    ->name('urls.store');

// Manage an existing link (owner-only, enforced by UrlPolicy).
Route::middleware(['auth', 'verified'])->group(function () {
    Route::put('urls/{url}', [UrlController::class, 'update'])->name('urls.update');
    Route::delete('urls/{url}', [UrlController::class, 'destroy'])->name('urls.destroy');
    Route::patch('urls/{url}/toggle', [UrlController::class, 'toggle'])->name('urls.toggle');
});

// Public, rate-limited slug availability check for the live form indicator.
Route::get('api/slugs/{slug}/available', SlugAvailabilityController::class)
    ->where('slug', '[a-zA-Z0-9-]+')
    ->middleware('throttle:30,1')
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
    ->name('redirect');
