<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\HostBookingOutcome;
use App\Services\Notify\AdminNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/**
 * Only what nothing else says: the host hears how a request they declined or
 * ignored ended. Paid, confirmed, cancelled, checked in/out, payout and refund
 * already reach guest, host and team through Services\Notify\BookingEvents.
 */
final class BookingObserver implements ShouldHandleEventsAfterCommit
{
    public function updated(Booking $booking): void
    {
        if (! $booking->wasChanged('status')
            || ! in_array($booking->status, [BookingStatus::Declined, BookingStatus::Expired], true)) {
            return;
        }

        AdminNotifier::safely(function () use ($booking) {
            // An unpaid booking that expires never reached the host.
            if ($booking->status === BookingStatus::Expired && $booking->escrowTransaction?->gateway_payment_id === null) {
                return;
            }
            $booking->loadMissing(['host', 'listing']);
            $booking->host?->notify(new HostBookingOutcome($booking, $booking->status));
        });
    }
}
