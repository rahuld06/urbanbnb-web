<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\BookingStatus;
use App\Enums\VerificationStatus;
use App\Models\Booking;
use App\Models\VerificationDocument;
use App\Notifications\KycUpdate;
use App\Services\Notify\AdminNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** Guest IDs only. Host documents are handled with the host's application. */
final class VerificationDocumentObserver implements ShouldHandleEventsAfterCommit
{
    public function created(VerificationDocument $doc): void
    {
        if (! $doc->type->isGuestId()) {
            return;
        }

        AdminNotifier::safely(function () use ($doc) {
            AdminNotifier::send(new KycUpdate($doc, 'submitted', 'admin'));

            // Hosts with a live request or upcoming stay from this guest, once each.
            Booking::query()->with('host')->where('customer_id', $doc->user_id)
                ->whereIn('status', [BookingStatus::Requested, BookingStatus::Confirmed])
                ->whereDate('check_out_date', '>=', today())
                ->orderBy('check_in_date')->get()->unique('host_id')
                ->each(fn (Booking $b) => $b->host?->notify(new KycUpdate($doc, 'submitted', 'host', $b)));
        });
    }

    public function updated(VerificationDocument $doc): void
    {
        if (! $doc->type->isGuestId() || ! $doc->wasChanged('status')) {
            return;
        }

        AdminNotifier::safely(function () use ($doc) {
            if ($doc->status === VerificationStatus::Approved) {
                $doc->user->notify(new KycUpdate($doc, 'approved', 'guest'));
                AdminNotifier::send(new KycUpdate($doc, 'approved', 'admin'));
            } elseif ($doc->status === VerificationStatus::Rejected) {
                AdminNotifier::send(new KycUpdate($doc, 'rejected', 'admin'));
            }
        });
    }
}
