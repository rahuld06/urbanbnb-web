<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Stay lifecycle (the money lifecycle lives in EscrowStatus).
 *
 * pending_payment --card authorised--> requested --host approves--> confirmed --arrival--> checked_in --payout--> completed
 *     |                            |
 *     +--> declined / expired      +--> cancelled
 */
enum BookingStatus: string
{
    case PendingPayment = 'pending_payment'; // dates held briefly while the guest confirms payment
    case Requested = 'requested';   // card authorised, awaiting host decision
    case Confirmed = 'confirmed';   // host approved, funds captured into escrow
    case CheckedIn = 'checked_in';  // QR scan / host confirmation
    case Completed = 'completed';   // payout released
    case Declined = 'declined';
    case Expired = 'expired';       // host did not respond inside the authorisation window
    case Cancelled = 'cancelled';
}
