<?php

use App\Exceptions\NonPostableAccountException;
use App\Exceptions\PeriodLockedException;
use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\EnsureIdempotentRequest;
use App\Http\Middleware\EnsureModuleEnabled;
use App\Http\Middleware\EnsureTenantContext;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            AddSecurityHeaders::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'active' => EnsureUserIsActive::class,
            'tenant' => EnsureTenantContext::class,
            'module' => EnsureModuleEnabled::class,
            'idempotent' => EnsureIdempotentRequest::class,
        ]);

        // Laravel's default Authenticate middleware redirects guests to
        // route('login') — that now resolves to our branded login page
        // (routes/web.php), which itself links on to "Login with
        // Avarewase", so no override is needed here.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (NonPostableAccountException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withErrors(['lines' => $e->getMessage()])->withInput();
        });

        // Net for the postings whose controller doesn't catch RuntimeException.
        $exceptions->render(function (PeriodLockedException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage())->withErrors(['date' => $e->getMessage()])->withInput();
        });
    })->create();
