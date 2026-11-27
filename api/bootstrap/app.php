<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\AuditImpersonatedRequests;
use App\Http\Middleware\BlockSuspendedUser;
use App\Http\Middleware\BlockWritesWhileImpersonating;
use App\Http\Middleware\EnsureAdmin;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->alias([
            'ensure.admin' => EnsureAdmin::class,
            'block.suspended' => BlockSuspendedUser::class,
            'audit.impersonated.requests' => AuditImpersonatedRequests::class,
            'block.writes.impersonating' => BlockWritesWhileImpersonating::class,
        ]);
        $middleware->appendToGroup('api', BlockSuspendedUser::class);
        $middleware->appendToGroup('api', AuditImpersonatedRequests::class);
        $middleware->appendToGroup('api', BlockWritesWhileImpersonating::class);
        $middleware->appendToGroup('web', BlockSuspendedUser::class);
        $middleware->appendToGroup('web', AuditImpersonatedRequests::class);
        $middleware->appendToGroup('web', BlockWritesWhileImpersonating::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
