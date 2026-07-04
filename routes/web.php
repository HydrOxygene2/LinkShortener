<?php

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

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
