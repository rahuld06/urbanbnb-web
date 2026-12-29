<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\OneAddress;
use App\Models\Page;
use App\Support\Settings;
use Database\Seeders\PageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** What search engines and shared links see. */
final class SeoTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    public function test_public_pages_have_a_description_one_address_and_a_share_picture(): void
    {
        Settings::set('site_mode', 'live');
        $this->seed(PageSeeder::class);
        $listing = $this->makeListing($this->makeHost());
        $paths = ['/', '/host', '/help', '/partner', '/grievance-officer', '/stays/'.$listing->getRouteKey(),
            ...Page::query()->published()->pluck('slug')->map(fn ($s) => '/'.$s)];
        $titles = [];

        foreach ($paths as $path) {
            $html = (string) $this->get($path.'?utm_source=reel')->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<meta name="description" content="[^"]{30,170}">/', $html, $path);
            $this->assertStringContainsString('<link rel="canonical" href="'.rtrim(config('app.url'), '/').$path.'">', $html, $path);
            $this->assertSame(1, substr_count($html, 'property="og:image"'), $path);
            preg_match('/<title>(.*?)<\/title>/', $html, $m);
            $titles[] = $m[1];
        }

        $this->assertSame($titles, array_unique($titles), 'every page has its own title');
    }

    public function test_structured_data_is_valid_and_cannot_break_out_of_its_script(): void
    {
        $listing = $this->makeListing($this->makeHost());
        $listing->forceFill(['title' => 'Pine </script><b>View'])->save();

        foreach (['/' => 'WebSite', '/stays/'.$listing->getRouteKey() => 'BreadcrumbList'] as $path => $type) {
            preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', (string) $this->get($path)->getContent(), $m);
            $this->assertIsArray(json_decode($m[1], true), $path);
            $this->assertStringContainsString($type, $m[1]);
        }
    }

    public function test_become_a_host_is_open_to_search_engines_but_host_tools_are_not(): void
    {
        Settings::set('site_mode', 'live');
        $rules = explode("\n", (string) $this->get('/robots.txt')->getContent());

        $this->assertContains('Disallow: /host/', $rules);
        $this->assertNotContains('Disallow: /host', $rules);
        $this->get('/sitemap.xml')->assertSee(route('host.landing'), false)->assertSee(route('support'), false);
    }

    public function test_www_and_index_php_go_to_the_main_address(): void
    {
        config(['app.url' => 'https://urbanbnb.in']);

        $this->get('https://www.urbanbnb.in/help?a=1')->assertStatus(301)->assertRedirect('https://urbanbnb.in/help?a=1');

        // The test client rewrites REQUEST_URI, so ask the middleware itself.
        foreach (['/index.php' => '/', '/index.php/about-us?x=1' => '/about-us?x=1', '/index.php//evil.example' => '/evil.example'] as $from => $to) {
            $request = Request::create('https://urbanbnb.in/');
            $request->server->set('REQUEST_URI', $from);
            $response = (new OneAddress)->handle($request, fn () => response('page'));
            $this->assertSame([301, 'https://urbanbnb.in'.$to], [$response->getStatusCode(), $response->headers->get('Location')]);
        }

        $this->get('https://urbanbnb.in/help')->assertOk();
        $this->assertNotSame(301, $this->post('https://www.urbanbnb.in/login')->getStatusCode());
    }

    public function test_the_city_guide_is_linked_and_old_payment_wording_is_corrected(): void
    {
        $this->seed(PageSeeder::class);
        Page::query()->where('slug', 'city-guide-shillong')->update(['is_published' => true]);
        Page::query()->where('slug', 'about-us')->update(['excerpt' => 'One idea: hold the money until the guest has arrived.']);

        (require database_path('migrations/2026_12_29_000001_correct_protection_wording_on_pages.php'))->up();

        $this->get('/')->assertSee('/city-guide-shillong', false)->assertDontSee('until you arrive');
        $this->get('/about-us')->assertSee('hold the money until the stay is over.');
    }
}
