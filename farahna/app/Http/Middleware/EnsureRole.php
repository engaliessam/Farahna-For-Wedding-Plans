<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role gate used by the `role:` route middleware (Deliverable 3 §9–10).
 * Register the alias in bootstrap/app.php:
 *
 *   ->withMiddleware(function (Middleware $middleware) {
 *       $middleware->alias(['role' => \App\Http\Middleware\EnsureRole::class]);
 *   })
 *
 * Usage:  Route::...->middleware('role:vendor');   or  'role:admin,pr_agent'
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless(
            $request->user() && in_array($request->user()->role, $roles, true),
            403,
            'Forbidden: your account role cannot access this resource.'
        );

        return $next($request);
    }
}
