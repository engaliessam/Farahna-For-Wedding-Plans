<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureCapability;
use App\Http\Middleware\EnsureIdentityVerified;
use App\Http\Middleware\EnsureRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only Docker sets TRUSTED_PROXIES. The public frontend proxy replaces
        // incoming forwarding headers, while the API Nginx/PHP services remain
        // private on the Compose network. Host-only development trusts none.
        if ($trustedProxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $trustedProxies);
        }

        $middleware->alias([
            'role' => EnsureRole::class,
            'account.active' => EnsureAccountActive::class,
            'account.verified' => EnsureIdentityVerified::class,
            'capability' => EnsureCapability::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );

        // A missing record must not reveal model class names to the public.
        // Laravel already hides traces when APP_DEBUG=false; this also replaces
        // "No query results for model [App\Models\...]" with a short message.
        $exceptions->render(function (NotFoundHttpException $exception, Request $request) {
            if ($request->is('api/*') && ! config('app.debug')) {
                return response()->json(['message' => 'Not found.'], 404);
            }

            return null;
        });
    })->create();
