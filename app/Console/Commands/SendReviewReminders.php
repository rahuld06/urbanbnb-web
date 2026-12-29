<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\GuestReview;
use App\Models\Review;
use App\Notifications\GuestReviewReminder;
use App\Notifications\ReviewReminder;
use App\Services\Reviews\ReviewService;
use Illuminate\Console\Command;

/**
 * Nudges guests to review their stay, and hosts to review their guest.
 *
 * Three nudges each, at fixed days after check-out (REMINDER_DAYS), then
 * silence. Counted on the booking, so running this twice in a day, or after a
 * deploy, sends nothing twice. Stops the moment a review exists or the review
 * window closes.
 */
class SendReviewReminders extends Command
{
    /** Days after check-out for the first, second and third reminder. */
    public const REMINDER_DAYS = [1, 7, 25];

    protected $signature = 'reviews:remind {--dry-run : Say what would be sent without sending}';

    protected $description = 'Remind guests to review stays and hosts to review guests';

    public function handle(): int
    {
        $guest = $this->remind(
            countColumn: 'review_reminders_sent',
            atColumn: 'last_review_reminder_at',
            reviewTable: (new Review)->getTable(),
            who: fn (Booking $b) => $b->customer,
            notification: fn (Booking $b) => new ReviewReminder($b),
        );

        $host = $this->remind(
            countColumn: 'guest_review_reminders_sent',
            atColumn: 'last_guest_review_reminder_at',
            reviewTable: (new GuestReview)->getTable(),
            who: fn (Booking $b) => $b->host,
            notification: fn (Booking $b) => new GuestReviewReminder($b),
        );

        $this->info(($this->option('dry-run') ? 'Would send' : 'Sent')." {$guest} guest and {$host} host reminders.");

        return self::SUCCESS;
    }

    private function remind(string $countColumn, string $atColumn, string $reviewTable, \Closure $who, \Closure $notification): int
    {
        $sent = 0;
        $steps = self::REMINDER_DAYS;
        $window = ReviewService::windowDays();

        Booking::query()
            ->whereIn('status', [BookingStatus::CheckedIn, BookingStatus::Completed])
            ->where($countColumn, '<', count($steps))
            // Left at least one day ago, still inside the review window.
            ->whereDate('check_out_date', '<=', now()->subDays($steps[0])->toDateString())
            ->whereDate('check_out_date', '>=', now()->subDays($window)->toDateString())
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from($reviewTable)->whereColumn("{$reviewTable}.booking_id", 'bookings.id'))
            ->with(['listing', 'customer', 'host'])
            ->orderBy('id')
            ->chunkById(200, function ($bookings) use (&$sent, $countColumn, $atColumn, $steps, $who, $notification) {
                foreach ($bookings as $booking) {
                    $daysSince = (int) $booking->check_out_date->diffInDays(now()->startOfDay());
                    $next = $steps[$booking->{$countColumn}];

                    // Not yet time for the next step. Also never send two on one day.
                    if ($daysSince < $next || $booking->{$atColumn}?->isToday()) {
                        continue;
                    }

                    $sent++;

                    if ($this->option('dry-run')) {
                        continue;
                    }

                    // Count first: a failing mail server must not turn into a daily retry storm.
                    $booking->forceFill([$countColumn => $booking->{$countColumn} + 1, $atColumn => now()])->save();
                    $who($booking)?->notify($notification($booking));
                }
            });

        return $sent;
    }
}
