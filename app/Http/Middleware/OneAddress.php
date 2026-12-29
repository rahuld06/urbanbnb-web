<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sends www. and /index.php addresses to the main one, so search engines see each page once. */
class OneAddress
{
    public function handle(Request $request, Closure $next): Response
    {
        $main = rtrim((string) config('app.url'), '/');
        $uri = (string) $request->server('REQUEST_URI', '/');
        $www = $request->getHost() === 'www.'.parse_url($main, PHP_URL_HOST);
        $index = preg_match('#^/index\.php(?=$|[/?])#', $uri) === 1;

        // Only page views: a redirected form post or webhook would lose its data.
        if (($www || $index) && $request->isMethodSafe()) {
            $path = $index ? substr($uri, strlen('/index.php')) : $uri;

            return redirect()->away($main.'/'.ltrim($path, '/'), 301);
        }

        return $next($request);
    }
}
