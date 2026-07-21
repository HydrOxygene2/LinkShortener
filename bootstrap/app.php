<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // spatie/laravel-permission route middleware aliases (issue #48).
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Attach shared context to every reported exception so log records
        // (files + the `logs` table) carry who/where without per-site plumbing.
        $exceptions->context(fn (): array => array_filter([
            'user_id' => optional(auth()->user())->id,
            'url' => request()?->fullUrl(),
        ], fn ($value) => $value !== null));

        // Friendly 429 responses: JSON for API, a styled page for the web (#16).
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            $retryAfter = (int) ($e->getHeaders()['Retry-After'] ?? 60);

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Too many requests.', 'retry_after' => $retryAfter], 429, $e->getHeaders());
            }

            return Inertia::render('Errors/TooManyRequests', ['retryAfter' => $retryAfter])
                ->toResponse($request)->setStatusCode(429)->withHeaders($e->getHeaders());
        });
    })->create();
