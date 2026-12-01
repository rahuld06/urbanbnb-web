<?php

declare(strict_types=1);

namespace App\Services\Notify;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\User;
use App\Notifications\BookingUpdate;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tells everyone who should know about a booking event. Admins are told about
 * every event (it lands in their notifications and Sent alerts, by email and
 * WhatsApp), plus any extra addresses in NOTIFY_ADMIN_EMAILS.
 */
final class BookingEvents
{
    /**
     * @param list<string> $to 'guest' and/or 'host'; admins are always included
     * @param array<string, mixed> $extra
     */
    public static function tell(Booking $booking, string $event, array $to, array $extra = []): void
    {
        try {
            $booking->loadMissing(['customer', 'host', 'listing']);
            if (in_array('guest', $to, true) && $booking->customer) {
                $booking->customer->notify(new BookingUpdate($booking, $event, 'guest', $extra));
            }
            if (in_array('host', $to, true) && $booking->host) {
                $booking->host->notify(new BookingUpdate($booking, $event, 'host', $extra));
            }

            $admins = User::query()->where('role', UserRole::Admin)->where('is_active', true)->get();
            Notification::send($admins, new BookingUpdate($booking, $event, 'admin', $extra));

            $extraEmails = array_filter(array_map('trim', explode(',', (string) config('notify.admin_emails'))));
            if ($extraEmails !== []) {
                Notification::route('mail', $extraEmails)->notify(new BookingUpdate($booking, $event, 'admin', $extra));
            }
        } catch (Throwable $e) {
            report($e);   // a failed message must never undo the booking change
        }
    }
}
