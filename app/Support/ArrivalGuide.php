<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Listing;
use App\Models\Page;
use Illuminate\Support\Str;

/**
 * What a guest needs once the booking is confirmed: the rules and guidebook,
 * where to go and who to call, and the city guide.
 */
final class ArrivalGuide
{
    /** The whole guide as a chat message. Each link sits on its own line so web and app can make it tappable. */
    public static function message(Listing $listing): string
    {
        $support = Company::support();

        $sections = [
            "HOUSE RULES\n".implode("\n", [
                ...self::rules($listing),
                // Labelled, so the host's words are never mistaken for ours.
                ...(filled($listing->house_rules) ? ['From your host:', trim($listing->house_rules)] : []),
            ]),
        ];

        if ($guidebook = trim((string) $listing->guidebook)) {
            $sections[] = "GUIDEBOOK (FROM YOUR HOST)\n".$guidebook;
        }

        $sections[] = "ADDRESS AND CONTACT\n".$listing->fullAddress()."\nDirections:\n".$listing->directionsUrl(true)
            ."\nCall us: {$support['phone']} ({$support['hours']})\nFor your host, reply in this chat.";

        if ($page = self::cityGuide($listing)) {
            $sections[] = "CITY GUIDE\n{$page->title}\n".route('page', $page);
        }

        return implode("\n\n", $sections);
    }

    /** Times and standard rules, all written by us (no host free text). @return list<string> */
    public static function rules(Listing $listing): array
    {
        return [
            'Check-in from '.substr((string) $listing->check_in_time, 0, 5).', check-out by '.substr((string) $listing->check_out_time, 0, 5),
            ...$listing->houseRuleLines(),
        ];
    }

    /** The published website page "city-guide-{city}", e.g. city-guide-shillong. */
    public static function cityGuide(Listing $listing): ?Page
    {
        return Page::query()->published()->where('slug', 'city-guide-'.Str::slug((string) $listing->city))->first();
    }
}
