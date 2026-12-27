<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Enums\BookingStatus;
use App\Enums\EscrowStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\CalendarFeed;
use App\Models\EscrowTransaction;
use App\Models\Listing;
use App\Models\ListingNight;
use App\Models\ListingPhoto;
use App\Models\Review;
use App\Services\Calendar\CalendarService;
use App\Services\Reviews\ReviewService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Everything on the host side of the website that the original API did not
 * cover: dashboard, all bookings, calendar and sync, analytics, reviews,
 * and removing photos.
 */
class HostToolsController extends Controller
{
    // ── Dashboard ────────────────────────────────────────────────────────────

    public function dashboard(Request $request): JsonResponse
    {
        $host = $request->user();
        $base = EscrowTransaction::query()->where('host_id', $host->id);
        $next = (clone $base)->where('status', EscrowStatus::HeldInEscrow)
            ->whereNotNull('release_eligible_at')->orderBy('release_eligible_at')->first();

        return response()->json([
            'profile_status' => $host->hostProfile?->status->value,
            'can_receive_payouts' => (bool) $host->hostProfile?->canReceivePayouts(),
            'in_escrow_minor' => (int) (clone $base)->whereIn('status', [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed, EscrowStatus::PayoutProcessing])->sum('host_payout_minor'),
            'upcoming_payouts' => (clone $base)->whereIn('status', [EscrowStatus::HeldInEscrow, EscrowStatus::PayoutProcessing])->count(),
            'released_ytd_minor' => (int) (clone $base)->where('status', EscrowStatus::ReleasedToHost)
                ->where('released_at', '>=', now()->startOfYear())->sum('host_payout_minor'),
            'next_payout' => $next ? [
                'amount_minor' => $next->host_payout_minor,
                'eligible_at' => $next->release_eligible_at->toIso8601String(),
            ] : null,
            'pending_requests' => $host->hostedBookings()->where('status', BookingStatus::Requested)->count(),
            'arriving_today' => $host->hostedBookings()->where('status', BookingStatus::Confirmed)
                ->whereDate('check_in_date', today())->count(),
            'listings' => [
                'approved' => $host->listings()->where('status', 'approved')->count(),
                'pending' => $host->listings()->where('status', 'pending_approval')->count(),
                'draft' => $host->listings()->whereIn('status', ['draft', 'rejected'])->count(),
            ],
        ]);
    }

    /** All of the host's bookings, filterable: upcoming (default), requests, current, past, cancelled. */
    public function bookings(Request $request): AnonymousResourceCollection
    {
        $filter = $request->query('filter', 'upcoming');

        $q = $request->user()->hostedBookings()
            ->with(['listing.photos', 'customer', 'escrowTransaction']);

        match ($filter) {
            'requests' => $q->where('status', BookingStatus::Requested)->orderBy('host_response_due_at'),
            'current' => $q->where('status', BookingStatus::CheckedIn)->orderBy('check_out_date'),
            'past' => $q->where('status', BookingStatus::Completed)->orderByDesc('check_out_date'),
            'cancelled' => $q->whereIn('status', [BookingStatus::Cancelled, BookingStatus::Declined, BookingStatus::Expired])->latest(),
            default => $q->where('status', BookingStatus::Confirmed)->orderBy('check_in_date'),
        };

        return BookingResource::collection($q->paginate(30));
    }

    public function booking(Request $request, Booking $booking): BookingResource
    {
        $this->authorize('manageAsHost', $booking);

        return BookingResource::make($booking->load(['listing.photos', 'customer', 'escrowTransaction', 'inspections.user']));
    }

    // ── Listings: photos ─────────────────────────────────────────────────────

    public function destroyPhoto(Request $request, Listing $listing, ListingPhoto $photo): JsonResponse
    {
        $this->authorize('manage', $listing);
        abort_unless($photo->listing_id === $listing->id, 404);

        Storage::disk('public')->delete($photo->path);
        $photo->delete();

        return response()->json(status: 204);
    }

    // ── Calendar ─────────────────────────────────────────────────────────────

    public function calendar(Request $request, Listing $listing): JsonResponse
    {
        $this->authorize('manage', $listing);
        $data = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'months' => ['sometimes', 'integer', 'min:1', 'max:12'],
        ]);

        $start = CarbonImmutable::parse($data['from'] ?? today()->startOfMonth()->toDateString());
        $end = $start->addMonths((int) ($data['months'] ?? 6))->subDay();

        $nights = ListingNight::query()
            ->where('listing_id', $listing->id)
            ->whereDate('night', '>=', $start->toDateString())
            ->whereDate('night', '<=', $end->toDateString())
            ->with('booking:id,reference,status,customer_id', 'booking.customer:id,name')
            ->orderBy('night')
            ->get();

        return response()->json([
            'listing_id' => $listing->public_id,
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'export_url' => route('calendar.export', $listing->icalToken()),
            'nights' => $nights->map(fn (ListingNight $n) => [
                'date' => CarbonImmutable::parse($n->night)->toDateString(),
                'source' => $n->source,
                'label' => $n->label ?? null,
                'guest_name' => $n->guest_name ?? $n->booking?->customer?->name,
                'booking_reference' => $n->booking?->reference,
                // Only the host's own blocks and manual reservations can be cleared from the app.
                'editable' => in_array($n->source, ['host_block', 'manual', 'preparation'], true),
            ])->values(),
        ]);
    }

    public function block(Request $request, Listing $listing): JsonResponse
    {
        $this->authorize('manage', $listing);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'reason' => ['nullable', 'string', 'max:120'],
        ], ['from.after_or_equal' => 'You cannot block a date in the past.']);

        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        abort_if($from->diffInDays($to) > 365, 422, 'Block at most a year at a time.');

        $blocked = 0;
        $taken = [];
        DB::transaction(function () use ($listing, $from, $to, &$blocked, &$taken) {
            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                $existing = ListingNight::query()->where('listing_id', $listing->id)
                    ->whereDate('night', $day->toDateString())->first();
                if ($existing) {
                    if ($existing->source === 'booking') {
                        $taken[] = $day->toDateString();
                    }
                    continue;
                }
                ListingNight::query()->create([
                    'listing_id' => $listing->id,
                    'night' => $day->toDateString(),
                    'source' => 'host_block',
                ]);
                $blocked++;
            }
        });

        \App\Support\Audit::record('calendar.blocked', $listing,
            new: ['from' => $data['from'], 'to' => $data['to'], 'nights' => $blocked], reason: $data['reason'] ?? null);

        return response()->json([
            'blocked' => $blocked,
            'skipped_booked' => $taken,
            'message' => $blocked === 0 ? 'Those nights were already unavailable.' : "{$blocked} nights blocked.",
        ]);
    }

    public function unblock(Request $request, Listing $listing): JsonResponse
    {
        $this->authorize('manage', $listing);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $removed = ListingNight::query()
            ->where('listing_id', $listing->id)
            ->whereIn('source', ['host_block', 'manual', 'preparation'])
            ->whereDate('night', '>=', $data['from'])
            ->whereDate('night', '<=', $data['to'])
            ->delete();

        return response()->json(['opened' => $removed, 'message' => "{$removed} nights opened."]);
    }

    public function reserve(Request $request, Listing $listing): JsonResponse
    {
        $this->authorize('manage', $listing);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'to' => ['required', 'date_format:Y-m-d', 'after:from'],
            'guest_name' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);

        $from = CarbonImmutable::parse($data['from']);
        $to = CarbonImmutable::parse($data['to']);
        $added = 0;
        $taken = [];

        DB::transaction(function () use ($listing, $from, $to, $data, &$added, &$taken) {
            for ($day = $from; $day->lt($to); $day = $day->addDay()) {
                if (ListingNight::query()->where('listing_id', $listing->id)->whereDate('night', $day->toDateString())->exists()) {
                    $taken[] = $day->toDateString();
                    continue;
                }
                ListingNight::query()->create([
                    'listing_id' => $listing->id,
                    'night' => $day->toDateString(),
                    'source' => 'manual',
                    'guest_name' => $data['guest_name'],
                    'label' => $data['note'] ?? null,
                ]);
                $added++;
            }
        });

        return response()->json([
            'reserved' => $added,
            'skipped_taken' => $taken,
            'message' => "{$added} nights reserved for {$data['guest_name']}.",
        ]);
    }

    // ── Calendar sync (iCal feeds) ───────────────────────────────────────────

    public function feeds(Request $request): JsonResponse
    {
        $listings = $request->user()->listings()->with('calendarFeeds')->orderBy('title')->get();

        return response()->json([
            'data' => $listings->map(fn (Listing $l) => [
                'listing_id' => $l->public_id,
                'title' => $l->title,
                'export_url' => route('calendar.export', $l->icalToken()),
                'feeds' => $l->calendarFeeds->map(fn (CalendarFeed $f) => $this->presentFeed($f))->values(),
            ])->values(),
        ]);
    }

    public function storeFeed(Request $request, Listing $listing, CalendarService $calendars): JsonResponse
    {
        $this->authorize('manage', $listing);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'url' => ['required', 'url', 'max:2048', 'starts_with:http://,https://,webcal://'],
            'sync_interval_minutes' => ['nullable', 'integer', 'in:15,30,60,180,360'],
        ]);
        abort_if($listing->calendarFeeds()->count() >= 5, 422, 'Five calendars per place is the limit.');

        $feed = $listing->calendarFeeds()->create([
            'url' => str_replace('webcal://', 'https://', $data['url']),
            'name' => $data['name'],
            'sync_interval_minutes' => $data['sync_interval_minutes'] ?? 60,
        ]);

        return $this->runSync($feed, $calendars, 201);
    }

    public function syncFeed(Request $request, CalendarFeed $feed, CalendarService $calendars): JsonResponse
    {
        $this->authorize('manage', $feed->listing);

        return $this->runSync($feed, $calendars);
    }

    public function updateFeed(Request $request, CalendarFeed $feed): JsonResponse
    {
        $this->authorize('manage', $feed->listing);
        $feed->forceFill($request->validate([
            'sync_interval_minutes' => ['required', 'integer', 'in:15,30,60,180,360'],
        ]))->save();

        return response()->json($this->presentFeed($feed));
    }

    public function destroyFeed(Request $request, CalendarFeed $feed): JsonResponse
    {
        $this->authorize('manage', $feed->listing);
        $feed->nights()->delete();
        $feed->delete();

        return response()->json(status: 204);
    }

    private function runSync(CalendarFeed $feed, CalendarService $calendars, int $status = 200): JsonResponse
    {
        try {
            $result = $calendars->import($feed);

            return response()->json([
                'feed' => $this->presentFeed($feed->fresh()),
                'result' => $result,
                'message' => 'Synced.',
            ], $status);
        } catch (Throwable $e) {
            $calendars->recordFailure($feed, $e);

            return response()->json([
                'feed' => $this->presentFeed($feed->fresh()),
                'message' => 'Sync failed: '.$e->getMessage(),
            ], $status === 201 ? 201 : 422);
        }
    }

    private function presentFeed(CalendarFeed $f): array
    {
        return [
            'id' => $f->id,
            'name' => $f->name,
            'url' => $f->url,
            'sync_interval_minutes' => (int) $f->sync_interval_minutes,
            'last_synced_at' => $f->last_synced_at?->toIso8601String(),
            'last_error' => $f->last_error,
        ];
    }

    // ── Analytics ────────────────────────────────────────────────────────────

    public function analytics(Request $request): JsonResponse
    {
        $host = $request->user();
        $since = CarbonImmutable::today()->subMonths(11)->startOfMonth();
        $listings = Listing::query()->where('host_id', $host->id)->get();
        $earning = [BookingStatus::Confirmed, BookingStatus::CheckedIn, BookingStatus::Completed];

        $bookings = Booking::query()
            ->where('host_id', $host->id)
            ->where('check_in_date', '>=', $since)
            ->with('escrowTransaction:id,booking_id,host_payout_minor')
            ->get();
        $earned = $bookings->whereIn('status', $earning);
        $payout = fn (Booking $b) => $b->escrowTransaction?->host_payout_minor ?? 0;

        $nightsSold = ListingNight::query()
            ->whereIn('listing_id', $listings->pluck('id'))
            ->where('source', 'booking')
            ->where('night', '>=', $since)
            ->where('night', '<', CarbonImmutable::today())
            ->count();

        $nightsAvailable = $listings->sum(function (Listing $l) use ($since) {
            $from = max($since->timestamp, ($l->approved_at ?? $l->created_at)->timestamp);

            return max(0, CarbonImmutable::createFromTimestamp($from)->diffInDays(CarbonImmutable::today()));
        });

        $revenue = (int) $earned->sum($payout);
        $byMonth = $earned->groupBy(fn (Booking $b) => $b->check_in_date->format('Y-m'))
            ->map(fn ($g) => (int) $g->sum($payout));
        $cancelled = $bookings->whereIn('status', [BookingStatus::Cancelled, BookingStatus::Declined])->count();
        $reviews = Review::query()->where('host_id', $host->id)->where('is_published', true);

        $decided = Booking::query()->where('host_id', $host->id)
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::CheckedIn, BookingStatus::Completed, BookingStatus::Declined, BookingStatus::Expired])
            ->selectRaw("SUM(CASE WHEN status = 'expired' THEN 0 ELSE 1 END) AS answered, COUNT(*) AS total")
            ->first();

        return response()->json([
            'currency' => 'INR',
            'revenue_minor' => $revenue,
            'booking_count' => $earned->count(),
            'nights_sold' => $nightsSold,
            'nights_available' => (int) $nightsAvailable,
            'occupancy_percent' => $nightsAvailable > 0 ? round($nightsSold / $nightsAvailable * 100, 1) : 0.0,
            'adr_minor' => $nightsSold > 0 ? (int) round($revenue / $nightsSold) : 0,
            'revpar_minor' => $nightsAvailable > 0 ? (int) round($revenue / $nightsAvailable) : 0,
            'cancellation_rate_percent' => $bookings->count() > 0 ? round($cancelled / $bookings->count() * 100, 1) : 0.0,
            'response_rate_percent' => ($decided?->total ?? 0) > 0 ? round($decided->answered / $decided->total * 100, 1) : null,
            'rating' => $reviews->clone()->avg('rating') !== null ? round((float) $reviews->clone()->avg('rating'), 2) : null,
            'review_count' => $reviews->clone()->count(),
            'months' => collect(range(11, 0))->map(function (int $i) use ($byMonth) {
                $m = CarbonImmutable::today()->subMonths($i);

                return ['month' => $m->format('Y-m'), 'label' => $m->format('M'), 'revenue_minor' => $byMonth[$m->format('Y-m')] ?? 0];
            })->values(),
            'by_listing' => $listings->map(fn (Listing $l) => [
                'listing_id' => $l->public_id,
                'title' => $l->title,
                'revenue_minor' => (int) $earned->where('listing_id', $l->id)->sum($payout),
                'bookings' => $earned->where('listing_id', $l->id)->count(),
            ])->sortByDesc('revenue_minor')->values(),
        ]);
    }

    // ── Reviews ──────────────────────────────────────────────────────────────

    public function reviews(Request $request): JsonResponse
    {
        return response()->json([
            'data' => Review::query()
                ->where('host_id', $request->user()->id)
                ->where('is_published', true)
                ->with(['listing:id,title', 'author:id,name,avatar_path'])
                ->latest()
                ->get()
                ->map(fn (Review $r) => MetaController::presentReview($r, forHost: true))
                ->values(),
        ]);
    }

    public function replyReview(Request $request, Review $review, ReviewService $reviews): JsonResponse
    {
        $data = $request->validate(['host_reply' => ['required', 'string', 'min:10', 'max:1500', new \App\Rules\NoContactDetails]]);
        $review = $reviews->reply($review, $request->user(), $data['host_reply']);

        return response()->json(MetaController::presentReview($review->load(['listing', 'author']), forHost: true));
    }
}
