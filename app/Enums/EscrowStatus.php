<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Money state machine. Only EscrowService moves a transaction between states.
 *
 * awaiting_payment ─▶ authorized ─▶ held_in_escrow ─▶ payout_processing ─▶ released_to_host
 *        │               │             │   ▲               │    ▲                 │
 *        └─▶ voided ◀────┘             │   │               └────┘ failed/         │ bank return
 *                                      ▼   │ resolved            reversed         ▼ (NEFT reversal)
 *                                    disputed                              held_in_escrow
 *                                      │
 *                                      └──▶ refunded_to_customer ◀── held_in_escrow
 *
 * "held_in_escrow" means the money is in the ADMIN account (RazorpayX driver),
 * or in Razorpay's nodal account as an on-hold transfer (Route). The host has
 * received nothing yet.
 */
enum EscrowStatus: string
{
    case AwaitingPayment = 'awaiting_payment';        // order created, guest still paying
    case Authorized = 'authorized';                   // card/UPI authorised, not captured
    case HeldInEscrow = 'held_in_escrow';             // captured, held by the platform
    case Disputed = 'disputed';                       // frozen: guest dispute, chargeback, admin lock
    case PayoutProcessing = 'payout_processing';      // bank payout initiated, awaiting UTR
    case ReleasedToHost = 'released_to_host';         // payout confirmed
    case RefundedToCustomer = 'refunded_to_customer';
    case Voided = 'voided';                           // never captured
    case Failed = 'failed';

    /** @return list<self> */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::AwaitingPayment => [self::Authorized, self::Voided, self::Failed],
            self::Authorized => [self::HeldInEscrow, self::Voided, self::Failed],
            self::HeldInEscrow => [self::PayoutProcessing, self::ReleasedToHost, self::RefundedToCustomer, self::Disputed],
            self::Disputed => [self::HeldInEscrow, self::PayoutProcessing, self::ReleasedToHost, self::RefundedToCustomer],
            // A bank payout in flight cannot be frozen or refunded; it either lands or bounces.
            self::PayoutProcessing => [self::ReleasedToHost, self::HeldInEscrow],
            // Only a bank-side reversal (e.g. closed account) reopens a released payout.
            self::ReleasedToHost => [self::HeldInEscrow],
            self::RefundedToCustomer, self::Voided, self::Failed => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }
}
