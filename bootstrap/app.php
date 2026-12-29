<?php

use App\Exceptions\EscrowException;
use App\Http\Middleware\EnsureHostApproved;
use App\Http\Middleware\EnsureHostApprovedWeb;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'abilities' => CheckAbilities::class,     // token must have ALL listed abilities
            'ability' => CheckForAnyAbility::class,   // token must have ANY listed ability
            'host.approved' => EnsureHostApproved::class,
            'host.web' => EnsureHostApprovedWeb::class,
            'active' => EnsureUserIsActive::class,
        ]);

        // Signed-out visitors to host and partner pages get /login?redirect=/host/..., so
        // whichever way they sign in they land back where they were going.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('host/*', 'partner/*')
            ? route('login', ['redirect' => $request->getRequestUri()])
            : route('login'));

        $middleware->append(\App\Http\Middleware\OneAddress::class);
        $middleware->prepend(\App\Http\Middleware\TraceRequest::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        // Nginx (FastPanel) terminates TLS; trust it so URLs and rate limiting use real client IPs.
        $middleware->trustProxies(at: ['127.0.0.1']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // API clients always get JSON, never an HTML error page.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(fn (EscrowException $e) => response()->json([
            'code' => $e->errorCode,
            'message' => $e->getMessage(),
        ], $e->status));
    })
    ->create();
