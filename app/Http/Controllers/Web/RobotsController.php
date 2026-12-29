<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Support\Settings;
use Illuminate\Http\Response;

class RobotsController extends Controller
{
    /**
     * Closed to crawlers while testing; open, with the private areas barred, when live.
     * "/host/" keeps its last slash: "/host" would also block Become a host and /hosting-responsibly.
     */
    public function __invoke(): Response
    {
        $body = Settings::isTesting()
            ? "User-agent: *\nDisallow: /\n"
            : "User-agent: *\nAllow: /\nDisallow: /admin\nDisallow: /host/\nDisallow: /trips\n"
                ."Disallow: /checkout\nDisallow: /documents\nDisallow: /admin-files\n\n"
                .'Sitemap: '.url('/sitemap.xml')."\n";

        return response($body, 200, ['Content-Type' => 'text/plain']);
    }
}
