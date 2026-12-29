<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Enums\ListingStatus;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\Page;
use App\Support\Settings;
use Illuminate\Http\Response;

/** The sitemap robots.txt points at: the home page, every live stay and every published page. */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        // Closed to crawlers while testing, like robots.txt.
        abort_if(Settings::isTesting(), 404);

        $urls = collect([['loc' => route('home'), 'lastmod' => null]])
            ->merge(Listing::query()->where('status', ListingStatus::Approved)->orderBy('id')
                ->get(['public_id', 'updated_at'])
                ->map(fn ($l) => ['loc' => route('stays.show', $l), 'lastmod' => $l->updated_at]))
            ->merge(Page::query()->published()->orderBy('id')->get(['slug', 'updated_at'])
                ->map(fn ($p) => ['loc' => route('page', $p), 'lastmod' => $p->updated_at]))
            ->merge(collect(['host.landing', 'support', 'partner.show', 'grievance'])
                ->map(fn ($name) => ['loc' => route($name), 'lastmod' => null]));

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>'.e($u['loc']).'</loc>'
                .($u['lastmod'] ? '<lastmod>'.$u['lastmod']->toDateString().'</lastmod>' : '')
                ."</url>\n";
        }

        return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml']);
    }
}
