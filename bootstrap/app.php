<?php

use App\Http\Middleware\DepartmentPermissionMiddleware;
use App\Http\Middleware\EnsureImpersonationEnabled;
use App\Http\Middleware\NormalizeDigits;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: '',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(NormalizeDigits::class);
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->alias([
            'dept.permission' => DepartmentPermissionMiddleware::class,
            'impersonation' => EnsureImpersonationEnabled::class,
            'role' => RoleMiddleware::class,
        ]);
        // Ensure department permission middleware runs before SubstituteBindings
        // so team context is set before route model binding and authorization.
        // Use prependToPriorityList (not priority()) so Laravel's default
        // priority list is preserved: Authenticate must still run before
        // SubstituteBindings, otherwise model binding 404s before auth 401s.
        $middleware->prependToPriorityList(
            SubstituteBindings::class,
            DepartmentPermissionMiddleware::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->expectsJson() || $request->isMethod('POST') || $request->isMethod('PUT') || $request->isMethod('PATCH') || $request->isMethod('DELETE'),
        );
    })->create();
