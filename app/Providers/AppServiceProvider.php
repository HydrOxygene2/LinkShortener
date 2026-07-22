<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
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
        // Surface N+1s at the source (issue #46): any lazy-loaded relationship
        // throws outside production, so a future N+1 fails tests/dev immediately
        // instead of silently degrading performance. No-op in production.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Named rate limiters, all configurable via config/shortener.php (#16).
        $limits = config('shortener.rate_limits');

        // Public redirect: per IP.
        RateLimiter::for('redirect', fn (Request $request) => Limit::perMinutes(
            $limits['redirect']['minutes'], $limits['redirect']['max']
        )->by($request->ip()));

        // Password attempts: per slug per IP (#11).
        RateLimiter::for('password-verify', fn (Request $request) => Limit::perMinutes(
            $limits['password_verify']['minutes'], $limits['password_verify']['max']
        )->by($request->route('slug').'|'.$request->ip()));

        // Slug availability check: per IP (#5).
        RateLimiter::for('slug-availability', fn (Request $request) => Limit::perMinutes(
            $limits['slug_availability']['minutes'], $limits['slug_availability']['max']
        )->by($request->ip()));

        // URL creation: per user when authenticated, else the stricter guest
        // limit per IP (guest shortening arrives in #17).
        RateLimiter::for('url-creation', fn (Request $request) => $request->user()
            ? Limit::perMinutes($limits['url_creation']['minutes'], $limits['url_creation']['max'])->by($request->user()->id)
            : Limit::perMinutes($limits['guest_creation']['minutes'], $limits['guest_creation']['max'])->by($request->ip()));

        // Authenticated API: per user (#15).
        RateLimiter::for('api', fn (Request $request) => Limit::perMinutes(
            $limits['api']['minutes'], $limits['api']['max']
        )->by($request->user()?->id ?: $request->ip()));
    }
}
