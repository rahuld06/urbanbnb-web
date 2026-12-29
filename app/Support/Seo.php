<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Listing;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Titles, descriptions, canonical addresses and structured data for search results and shared links. */
final class Seo
{
    /** Search titles and descriptions for our own content pages: slug => [title, description]. */
    private const PAGES = [
        'how-urbanbnb-protection-works' => ['How Your Booking Payment Is Protected | UrbanBNB', "You pay when you book and we hold the money. Report a problem within 24 hours of check-in and we hold the host's payout while we look into it."],
        'how-and-when-you-get-paid' => ['When Do Homestay Hosts Get Paid? | UrbanBNB', 'When hosts are paid, what you receive after our commission, and why a payout can be held.'],
        'hosting-responsibly' => ['Hosting Responsibly: Safety and Rules for Hosts | UrbanBNB', 'What UrbanBNB expects from hosts: accurate listings, quick replies, basic safety, and your legal position.'],
        'cancellation-options' => ['Cancelling a Booking and Refunds | UrbanBNB', 'What happens when a guest or host cancels, before and after check-in, and what comes back to you.'],
        'about-us' => ['About UrbanBNB: Holiday Rentals With Protected Payments', 'UrbanBNB is a marketplace for holiday rentals in India. Every host is verified, and we hold the payment until after the stay.'],
        'city-guide-shillong' => ['Shillong City Guide: Getting There, Sights and Food | UrbanBNB', 'How to reach Shillong from Guwahati, get around, what to see in town, day trips to Umiam, Mawphlang and Sohra, and local dishes to try.'],
    ];

    public static function pageTitle(Page $page): string
    {
        return self::PAGES[$page->slug][0] ?? (str_contains($page->title, 'UrbanBNB') ? $page->title : $page->title.' | UrbanBNB');
    }

    public static function pageDescription(Page $page): string
    {
        return self::PAGES[$page->slug][1] ?? self::clip($page->excerpt ?: strip_tags((string) $page->body));
    }

    public static function stayTitle(Listing $listing): string
    {
        return "{$listing->title}, ".self::kind($listing)." in {$listing->city} | UrbanBNB";
    }

    public static function stayDescription(Listing $listing): string
    {
        return self::clip(ucfirst(self::kind($listing))." in {$listing->city}, {$listing->state} for up to {$listing->max_guests} "
            .Str::plural('guest', (int) $listing->max_guests).'. '.$listing->description);
    }

    /** One address per page: our own domain, without filters or tracking. Later result pages keep their number. */
    public static function canonical(Request $request): string
    {
        $path = trim($request->path(), '/');
        $page = (int) $request->query('page', 1);

        return rtrim((string) config('app.url'), '/').($path === '' ? '/' : '/'.$path).($page > 1 ? "?page={$page}" : '');
    }

    /** Who we are, for the homepage. */
    public static function organization(): array
    {
        $home = rtrim((string) config('app.url'), '/').'/';
        $support = Company::support();

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $home.'#organization',
                    'name' => 'UrbanBNB',
                    'url' => $home,
                    'logo' => asset('urbanbnb-logo.png'),
                    'contactPoint' => [
                        '@type' => 'ContactPoint',
                        'contactType' => 'customer support',
                        'telephone' => $support['phone'],
                        'email' => $support['email'],
                        'areaServed' => 'IN',
                    ],
                ],
                ['@type' => 'WebSite', '@id' => $home.'#website', 'name' => 'UrbanBNB', 'url' => $home, 'publisher' => ['@id' => $home.'#organization']],
            ],
        ];
    }

    /** Home > this page. */
    public static function breadcrumb(string $name, string $url): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'UrbanBNB', 'item' => rtrim((string) config('app.url'), '/').'/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $name, 'item' => $url],
            ],
        ];
    }

    private static function kind(Listing $listing): string
    {
        return str_replace('_', ' ', $listing->category->value);
    }

    private static function clip(string $text): string
    {
        return Str::limit(Str::squish(html_entity_decode($text)), 155, '…', true);
    }
}
