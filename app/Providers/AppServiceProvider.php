<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Password attempts: 5 per minute per slug per IP (issue #11).
        RateLimiter::for('password-verify', function (Request $request) {
            return Limit::perMinute(5)->by($request->route('slug').'|'.$request->ip());
        });

        // Authenticated API: 60 per minute per user (issue #15).
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
