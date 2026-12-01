<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\BookingStatus;
use App\Notifications\BookingDeclined;
use App\Models\Booking;
use App\Services\Escrow\EscrowService;
use Illuminate\Console\Command;
use Throwable;

/** Frees calendar nights held by abandoned checkouts and unanswered requests. */
final class ExpireStaleBookings extends Command
{
    protected $signature = 'bookings:expire-stale';

    protected $description = 'Void abandoned payments and host requests past their response deadline';

    public function handle(EscrowService $escrow): int
    {
        $expired = 0;

        Booking::query()
            ->with('escrowTransaction')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('status', BookingStatus::PendingPayment)->where('created_at', '<=', now()->subMinutes(30)))
                ->orWhere(fn ($q) => $q->where('status', BookingStatus::Requested)->where('host_response_due_at', '<=', now())))
            ->chunkById(100, function ($bookings) use ($escrow, &$expired) {
                foreach ($bookings as $booking) {
                    try {
                        if ($booking->escrowTransaction) {
                            $escrow->void($booking->escrowTransaction, 'expired');
                        } else {
                            $booking->nights()->delete();
                        }
                        $booking->forceFill(['status' => BookingStatus::Expired])->save();
                        // The guest has been waiting on a host who never answered.
                        $booking->customer?->notify(new BookingDeclined($booking, expired: true));
                        \App\Services\Notify\BookingEvents::tell($booking, 'declined', []);
                        $expired++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        $this->info("Expired {$expired} bookings.");

        return self::SUCCESS;
    }
}
