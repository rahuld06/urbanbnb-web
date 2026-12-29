<?php

declare(strict_types=1);

namespace App\Services\Reviews;

use App\Enums\BookingStatus;
use App\Exceptions\EscrowException;
use App\Models\Booking;
use App\Models\Listing;
use App\Models\Review;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Reviews, and the ratings computed from them.
 *
 * Who may review is the whole design: one review per booking, only by the guest
 * who paid for it, and only after the stay has actually happened. That is what
 * makes a rating here mean something, and why these numbers are not seeded.
 */
final class ReviewService
{
    /** How long after checking out a guest can still write one. */
    public static function windowDays(): int
    {
        return \App\Support\Settings::get('review_window_days');
    }

    public function canReview(Booking $booking, User $user): bool
    {
        return $booking->customer_id === $user->id
            && in_array($booking->status, [BookingStatus::CheckedIn, BookingStatus::Completed], true)
            && $booking->check_out_date->isPast()
            && $booking->check_out_date->diffInDays(now()) <= self::windowDays()
            // relationLoaded keeps the trips page to one query instead of one per booking
            && ($booking->relationLoaded('review')
                ? $booking->review === null
                : ! Review::query()->where('booking_id', $booking->id)->exists());
    }

    /** @param array{rating:int, comment:string, cleanliness?:int, accuracy?:int, check_in?:int, communication?:int, location?:int, value?:int, private_feedback?:string} $data */
    public function create(Booking $booking, User $author, array $data): Review
    {
        if (! $this->canReview($booking, $author)) {
            throw new EscrowException(
                'This stay cannot be reviewed. Reviews open after check-out and close after '
                    .self::windowDays().' days.',
                'REVIEW_NOT_ALLOWED',
                422,
            );
        }

        return DB::transaction(function () use ($booking, $author, $data) {
            $review = Review::query()->create([
                'booking_id' => $booking->id,
                'listing_id' => $booking->listing_id,
                'author_id' => $author->id,
                'host_id' => $booking->host_id,
                'rating' => $data['rating'],
                'cleanliness' => $data['cleanliness'] ?? null,
                'accuracy' => $data['accuracy'] ?? null,
                'check_in' => $data['check_in'] ?? null,
                'communication' => $data['communication'] ?? null,
                'location' => $data['location'] ?? null,
                'value' => $data['value'] ?? null,
                'comment' => $data['comment'],
                'private_feedback' => $data['private_feedback'] ?? null,
            ]);

            $this->recalculate($booking->listing);

            return $review;
        });
    }

    public function reply(Review $review, User $host, string $reply): Review
    {
        abort_unless($review->host_id === $host->id, 403);

        $review->forceFill(['host_reply' => $reply, 'host_replied_at' => now()])->save();

        return $review;
    }

    /** Hiding a review takes it out of the average as well as off the page. */
    public function hide(Review $review, User $admin, string $reason): Review
    {
        $review->forceFill([
            'is_published' => false,
            'hidden_reason' => $reason,
            'hidden_by' => $admin->id,
        ])->save();

        $this->recalculate($review->listing);

        return $review;
    }

    public function restore(Review $review): Review
    {
        $review->forceFill(['is_published' => true, 'hidden_reason' => null, 'hidden_by' => null])->save();

        $this->recalculate($review->listing);

        return $review;
    }

    /**
     * Recomputes the listing's rating from its published reviews, and the host's
     * trust score from every listing they run.
     */
    public function recalculate(Listing $listing): void
    {
        $stats = Review::query()
            ->where('listing_id', $listing->id)
            ->where('is_published', true)
            ->selectRaw('COUNT(*) AS total, COALESCE(AVG(rating), 0) AS average')
            ->first();

        $listing->forceFill([
            'rating_count' => (int) $stats->total,
            'rating_avg' => round((float) $stats->average, 2),
        ])->save();

        if ($profile = $listing->host?->hostProfile) {
            $hostStats = Review::query()
                ->where('host_id', $listing->host_id)
                ->where('is_published', true)
                ->selectRaw('COUNT(*) AS total, COALESCE(AVG(rating), 0) AS average')
                ->first();

            // No reviews yet means no claim either way, so the score stays neutral.
            $profile->forceFill([
                'trust_score' => $hostStats->total > 0
                    ? round(((float) $hostStats->average / 5) * 100, 1)
                    : 0,
            ])->save();
        }
    }
}
