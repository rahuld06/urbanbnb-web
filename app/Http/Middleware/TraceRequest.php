<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\PageSpeed;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every request an ID and times it.
 *
 * The ID goes out as X-Request-Id, on the error page, and (through Context)
 * on every log line, including those of background jobs the request started.
 */
class TraceRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = (string) Str::uuid();
        Context::add('request_id', $id);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        $started = (float) $request->server('REQUEST_TIME_FLOAT', microtime(true));
        $request->attributes->set('took_ms', (int) round((microtime(true) - $started) * 1000));

        return $response;
    }

    /** Runs after the visitor has the page, so the bookkeeping costs them nothing. */
    public function terminate(Request $request, Response $response): void
    {
        $route = $request->route();

        if ($route !== null && $request->attributes->has('took_ms')) {
            PageSpeed::record($request->method().' /'.ltrim($route->uri(), '/'), $request->attributes->get('took_ms'));
        }
    }
}
