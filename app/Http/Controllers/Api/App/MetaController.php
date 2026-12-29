<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Enums\ListingCategory;
use App\Enums\ListingStatus;
use App\Enums\TicketCategory;
use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ListingNight;
use App\Models\Page;
use App\Models\Review;
use App\Support\Company;
use App\Support\PayoutTiming;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Public data the mobile apps need: pick-lists, content pages, a listing's
 * reviews and which nights are taken. Nothing here requires a sign-in.
 */
class MetaController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'site_mode' => Settings::isTesting() ? 'testing' : 'live',
            'currency' => 'INR',
            'categories' => collect(ListingCategory::cases())
                ->map(fn (ListingCategory $c) => ['value' => $c->value, 'label' => $c->label()])->values(),
            'amenities' => collect(config('listings.amenities'))
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            'cities' => Listing::query()->approved()->distinct()->orderBy('city')->pluck('city')->values(),
            'min_listing_photos' => (int) Settings::get('min_listing_photos'),
            'ticket_categories' => collect(TicketCategory::cases())
                ->map(fn (TicketCategory $c) => ['value' => $c->value, 'label' => $c->label()])->values(),
            'dispute_reasons' => [
                ['value' => 'not_as_described', 'label' => 'The place was not as described'],
                ['value' => 'no_access', 'label' => 'I could not get in'],
                ['value' => 'safety', 'label' => 'A safety problem'],
                ['value' => 'cleanliness', 'label' => 'It was not clean'],
                ['value' => 'other', 'label' => 'Something else'],
            ],
            'notification_emails' => collect(\App\Http\Controllers\Web\ProfileController::OPTIONAL_EMAILS)
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
            'support' => [
                'phone' => config('company.support.phone'),
                'whatsapp' => config('company.support.whatsapp'),
                'email' => Company::guestEmail(),
                'hours' => config('company.support.hours'),
            ],
            'pages' => Page::query()->published()->orderBy('title')->get(['slug', 'title'])
                ->map(fn ($p) => ['slug' => $p->slug, 'title' => $p->title])->values(),
            'web_url' => rtrim((string) config('app.url'), '/'),
        ]);
    }

    /** The support inboxes and referral rewards, so neither app has to ship its own copy. */
    public function appConfig(): JsonResponse
    {
        $support = Company::support();

        return response()->json([
            'guest_support_email' => Company::guestEmail(),
            'host_support_email' => Company::hostEmail(),
            'support_phone' => $support['phone'],
            'support_whatsapp' => $support['whatsapp'],
            'support_hours' => $support['hours'],
            'payout_timing' => PayoutTiming::afterShort(),
            'problem_report_hours' => Settings::get('problem_report_hours'),
            'host_response_hours' => Settings::get('host_response_window_hours'),
            'host_referral_reward_inr' => (float) Settings::get('host_reward_inr'),
            'partner_referral_reward_inr' => (float) Settings::get('partner_reward_inr'),
        ]);
    }

    public function page(Page $page): JsonResponse
    {
        abort_unless($page->is_published, 404);

        return response()->json([
            'slug' => $page->slug,
            'title' => $page->title,
            'body_html' => $page->filled(),
            'updated_at' => $page->updated_at?->toIso8601String(),
        ]);
    }

    public function reviews(Listing $listing): JsonResponse
    {
        abort_unless($listing->status === ListingStatus::Approved, 404);

        $page = Review::query()->published()
            ->where('listing_id', $listing->id)
            ->with('author:id,name,avatar_path')
            ->latest()
            ->cursorPaginate(20);

        return response()->json($page->through(fn (Review $r) => self::presentReview($r)));
    }

    /** Nights already taken between two dates, so the date picker can grey them out. */
    public function availability(Request $request, Listing $listing): JsonResponse
    {
        abort_unless($listing->status === ListingStatus::Approved, 404);
        $data = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after:from'],
            'unit_id' => ['sometimes', 'integer', 'min:1'],
        ]);

        $from = CarbonImmutable::parse($data['from'] ?? today()->toDateString());
        $to = CarbonImmutable::parse($data['to'] ?? $from->addMonths(6)->toDateString());
        if ($from->diffInDays($to) > 400) {
            $to = $from->addDays(400);
        }

        $nights = ListingNight::query()
            ->where('listing_id', $listing->id)
            ->whereDate('night', '>=', $from->toDateString())
            ->whereDate('night', '<=', $to->toDateString())
            ->get(['night', 'unit_id'])
            ->map(fn ($n) => ['night' => CarbonImmutable::parse($n->night)->toDateString(), 'unit_id' => (int) $n->unit_id]);

        // A property with rooms is only unavailable on a night when the whole
        // place is blocked, or (for one room) when that room is taken.
        $roomIds = $listing->units()->active()->pluck('id')->map(fn ($id) => (int) $id);
        if ($roomIds->isNotEmpty()) {
            $unitId = isset($data['unit_id']) ? (int) $data['unit_id'] : null;
            $nights = $nights->groupBy('night')->filter(function ($rows) use ($roomIds, $unitId) {
                $units = $rows->pluck('unit_id');

                return $units->contains(0)
                    || ($unitId !== null ? $units->contains($unitId) : $roomIds->diff($units)->isEmpty());
            })->map(fn ($rows, $night) => ['night' => $night]);
        }

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'min_nights' => (int) ($listing->min_nights ?? 1),
            'max_nights' => $listing->max_nights ? (int) $listing->max_nights : null,
            'unavailable' => $nights->pluck('night')->unique()->sort()->values(),
        ]);
    }

    public static function presentReview(Review $r, bool $forHost = false): array
    {
        return [
            'id' => $r->id,
            'rating' => $r->rating,
            'scores' => array_filter([
                'cleanliness' => $r->cleanliness,
                'accuracy' => $r->accuracy,
                'check_in' => $r->check_in,
                'communication' => $r->communication,
                'location' => $r->location,
                'value' => $r->value,
            ]),
            'comment' => $r->comment,
            'author' => $r->authorLabel(),
            'author_avatar' => $r->author?->avatarUrl(),
            'host_reply' => $r->host_reply,
            'host_replied_at' => $r->host_replied_at?->toIso8601String(),
            'created_at' => $r->created_at?->toIso8601String(),
            'private_feedback' => $forHost ? $r->private_feedback : null,
            'listing_title' => $forHost ? $r->listing?->title : null,
        ];
    }
}
