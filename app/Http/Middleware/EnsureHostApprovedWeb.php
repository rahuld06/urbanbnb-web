<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\HostStatus;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Website counterpart of EnsureHostApproved: redirects instead of returning JSON. */
class EnsureHostApprovedWeb
{
    public function handle(Request $request, Closure $next): Response
    {
        $profile = $request->user()?->hostProfile;

        if ($profile === null) {
            // Not a host yet: the short application form is the next step.
            return redirect()->route('host.apply.form');
        }

        if ($profile->status !== HostStatus::Approved) {
            return redirect()->route('host.pending');
        }

        return $next($request);
    }
}
