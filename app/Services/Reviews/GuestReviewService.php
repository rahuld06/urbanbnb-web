<?php

declare(strict_types=1);

namespace App\Services\Reviews;

use App\Enums\BookingStatus;
use App\Exceptions\EscrowException;
use App\Models\Booking;
use App\Models\GuestReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Host reviews of guests, and the rating they build up on the guest.
 *
 * The same discipline as reviewing a place: one per stay, only by the host who
 * hosted it, only after the stay, and only for a limited time. A guest's rating
 * means something because nobody can review a person who never stayed.
 */
final class GuestReviewService
{
    public function canReview(Booking $booking, User $host): bool
    {
        return $booking->host_id === $host->id
            && in_array($booking->status, [BookingStatus::CheckedIn, BookingStatus::Completed], true)
            && $booking->check_out_date->isPast()
            && $booking->check_out_date->diffInDays(now()) <= ReviewService::windowDays()
            && ! GuestReview::query()->where('booking_id', $booking->id)->exists();
    }

    /** @param array{rating:int, comment:string, cleanliness?:?int, communication?:?int, house_rules?:?int, would_host_again?:?bool, private_feedback?:?string} $data */
    public function create(Booking $booking, User $host, array $data): GuestReview
    {
        if (! $this->canReview($booking, $host)) {
            throw new EscrowException(
                'This stay cannot be reviewed. Guests can be reviewed after check-out, for '
                    .ReviewService::windowDays().' days, once.',
                'GUEST_REVIEW_NOT_ALLOWED',
                422,
            );
        }

        return DB::transaction(function () use ($booking, $host, $data) {
            $review = GuestReview::query()->create([
                'booking_id' => $booking->id,
                'host_id' => $host->id,
                'guest_id' => $booking->customer_id,
                'rating' => $data['rating'],
                'cleanliness' => $data['cleanliness'] ?? null,
                'communication' => $data['communication'] ?? null,
                'house_rules' => $data['house_rules'] ?? null,
                'would_host_again' => $data['would_host_again'] ?? null,
                'comment' => $data['comment'],
                'private_feedback' => $data['private_feedback'] ?? null,
            ]);

            $this->recalculate($booking->customer_id);

            return $review;
        });
    }

    public function hide(GuestReview $review, User $admin, string $reason): GuestReview
    {
        $review->forceFill(['is_published' => false, 'hidden_reason' => $reason, 'hidden_by' => $admin->id])->save();
        $this->recalculate($review->guest_id);

        return $review;
    }

    public function restore(GuestReview $review): GuestReview
    {
        $review->forceFill(['is_published' => true, 'hidden_reason' => null, 'hidden_by' => null])->save();
        $this->recalculate($review->guest_id);

        return $review;
    }

    /** A guest's average from their published reviews. Zero reviews means no claim either way. */
    public function recalculate(int $guestId): void
    {
        $stats = GuestReview::query()->where('guest_id', $guestId)->where('is_published', true)
            ->selectRaw('COUNT(*) AS total, COALESCE(AVG(rating), 0) AS average')->first();

        User::query()->whereKey($guestId)->update([
            'guest_rating_count' => (int) $stats->total,
            'guest_rating_avg' => round((float) $stats->average, 2),
        ]);
    }
}
