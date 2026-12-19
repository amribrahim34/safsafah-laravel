<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            \Illuminate\Support\Facades\Route::group([], base_path('routes/feeds.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Apply SetLocale middleware globally to all requests
        $middleware->append(\App\Http\Middleware\SetLocale::class);

        // This is an API with no login page. Without this, a guest request that doesn't ask for
        // JSON fails with "Route [login] not defined" (500) instead of 401.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/');

        $middleware->alias([
            'is_admin' => \App\Http\Middleware\IsAdmin::class,
            'accounting' => \App\Http\Middleware\EnsureCanAccessAccounting::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function ($request, $e) {
            return $request->is('api/*') || $request->expectsJson();
        });
    })->create();
