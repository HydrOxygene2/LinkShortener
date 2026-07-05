<?php

use App\Http\Controllers\Api\UrlController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Versioned URL-shortener API. Sanctum token auth + rate limiting.
Route::middleware(['auth:sanctum', 'throttle:api'])->prefix('v1')->group(function () {
    Route::get('urls', [UrlController::class, 'index']);
    Route::post('urls', [UrlController::class, 'store'])->middleware('throttle:30,1');
    Route::get('urls/{url}', [UrlController::class, 'show']);
    Route::patch('urls/{url}', [UrlController::class, 'update']);
    Route::delete('urls/{url}', [UrlController::class, 'destroy']);
    Route::get('urls/{url}/stats', [UrlController::class, 'stats'])->middleware('throttle:30,1');
});
