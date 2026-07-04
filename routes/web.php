<?php

use App\Http\Controllers\SlugAvailabilityController;
use App\Http\Controllers\UrlController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Home');
})->name('home');

Route::get('dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

// Create a shortened URL (guest shortening comes in a later issue).
Route::post('urls', [UrlController::class, 'store'])
    ->middleware('auth')
    ->name('urls.store');

// Public, rate-limited slug availability check for the live form indicator.
Route::get('api/slugs/{slug}/available', SlugAvailabilityController::class)
    ->where('slug', '[a-zA-Z0-9-]+')
    ->middleware('throttle:30,1')
    ->name('slugs.available');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
