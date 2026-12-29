<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\BookingStatus;
use App\Enums\EscrowStatus;
use App\Exceptions\EscrowException;
use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Models\User;
use App\Services\Payments\Data\AuthorizationResult;
use App\Services\Payments\Data\PayoutResult;
use App\Notifications\BookingConfirmed;
use App\Notifications\PayoutSent;
use App\Notifications\RefundIssued;
use App\Services\Billing\InvoiceService;
use App\Services\Payments\PaymentManager;
use App\Support\Settings;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gateway-neutral escrow orchestration.
 *
 * Default configuration (razorpay + razorpayx), where the escrow account is the
 * ADMIN account:
 *
 *  1. openCheckout()     Razorpay order, capture=manual.
 *  2. markAuthorized()   Guest paid; money is only authorised on their card/UPI.
 *  3. capture()          Host approves → captured → Razorpay settles it into the
 *                        admin bank account. Status: held_in_escrow.
 *  4. release()          Arrival + 24h → RazorpayX payout of
 *                        (gross − guest fee − commission) from the admin account
 *                        to the host's bank. Status: payout_processing.
 *                        The commission never leaves the admin account.
 *  5. completePayout()   payout.processed webhook (with UTR) → released_to_host.
 *     failPayout()       payout.failed / reversed → back to held_in_escrow, retried.
 *  6. refund() / void()  Money goes back to the guest instead.
 *
 * Every mutation runs under a Redis lock + row lock and writes a hash-chained
 * ledger entry. Gateway failures are recorded and committed BEFORE rethrowing.
 */
final class EscrowService
{
    public function __construct(
        private readonly PaymentManager $payments,
        private readonly EscrowLedger $ledger,
        private readonly InvoiceService $invoices,
    ) {}

    // ─────────────────────────────────────────────────────────────────────────
    // 1. Checkout
    // ─────────────────────────────────────────────────────────────────────────

    /** @return array{escrow: EscrowTransaction, checkout: array<string, mixed>} */
    public function openCheckout(Booking $booking, PriceQuote $quote): array
    {
        $booking->loadMissing('host.hostProfile');
        $provider = $this->payments->defaultProvider();
        $driver = $this->payments->defaultPayoutDriver();
        $profile = $booking->host->hostProfile;

        if ($profile === null || ! $profile->canReceivePayouts($driver)) {
            throw EscrowException::hostCannotReceivePayouts();
        }

        $reference = $this->newReference();
        $session = $this->payments->gateway($provider)->createCheckout($booking, $quote, $reference);

        $escrow = DB::transaction(function () use ($booking, $quote, $reference, $session, $provider, $driver) {
            $escrow = EscrowTransaction::query()->forceCreate([
                'reference' => $reference,
                'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id,
                'host_id' => $booking->host_id,
                'currency' => $quote->currency,
                'gross_amount_minor' => $quote->totalMinor,
                'guest_service_fee_minor' => $quote->guestServiceFeeMinor,
                'deposit_minor' => $quote->securityDepositMinor,
                'deposit_status' => $quote->securityDepositMinor > 0 ? 'held' : 'none',
                'tax_minor' => $quote->taxMinor(),
                'room_gst_minor' => $quote->roomGstRetainedMinor(),
                'room_gst_to_host_minor' => $quote->roomGstToHostMinor(),
                'commission_gst_minor' => $quote->commissionGstMinor,
                'commission_gst_payer' => $quote->commissionGstPayer,
                'tcs_minor' => $quote->tcsMinor,
                'commission_rate_bps' => $quote->commissionRateBps,
                'platform_commission_minor' => $quote->platformCommissionMinor,
                'host_payout_minor' => $quote->hostPayoutMinor,
                'gateway' => $provider,
                'gateway_order_id' => $session->orderId,
                'payout_driver' => $driver,
                'status' => EscrowStatus::AwaitingPayment,
            ]);

            $this->ledger->record($escrow, 'checkout_opened', null, EscrowStatus::AwaitingPayment,
                $quote->totalMinor, actorType: 'user', gatewayObjectId: $session->orderId);

            return $escrow;
        });

        return ['escrow' => $escrow, 'checkout' => $session->toArray()];
    }

    /** @return array<string, mixed> the client payload for the order this escrow already has */
    public function resumeCheckout(EscrowTransaction $escrow): array
    {
        if ($escrow->status !== EscrowStatus::AwaitingPayment) {
            throw new EscrowException('This booking is no longer waiting for payment.', 'PAYMENT_NOT_PENDING', 409);
        }

        return $this->payments->gateway($escrow->gateway)
            ->resumeCheckout($escrow->booking, $escrow)->toArray();
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 2. Authorised (client verification or webhook, whichever arrives first)
    // ─────────────────────────────────────────────────────────────────────────

    /** @return bool true if this call performed the transition */
    public function markAuthorized(EscrowTransaction $escrow, AuthorizationResult $auth): bool
    {
        $changed = false;

        $this->mutate($escrow, function (EscrowTransaction $e) use ($auth, &$changed) {
            if ($e->status !== EscrowStatus::AwaitingPayment) {
                return $e; // duplicate signal
            }
            if ($auth->amountMinor !== $e->gross_amount_minor) {
                throw new EscrowException('Paid amount does not match the booking total.', 'AMOUNT_MISMATCH');
            }

            $expires = $auth->expiresAt ?? now()->addDays(2);

            $this->transition($e, EscrowStatus::Authorized, 'authorized', $auth->amountMinor,
                actorType: 'gateway', gatewayObjectId: $auth->paymentId, apply: [
                    'gateway_payment_id' => $auth->paymentId,
                    'payment_method' => $auth->method,
                    'authorized_at' => now(),
                    'authorization_expires_at' => $expires,
                ]);

            $e->booking->forceFill([
                'status' => BookingStatus::Requested,
                // Host must answer well before the authorisation lapses.
                'host_response_due_at' => min(
                    now()->addHours(Settings::get('host_response_window_hours')),
                    $expires->copy()->subHours(6),
                ),
            ])->save();

            $changed = true;

            return $e;
        });

        return $changed;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 3. Capture into escrow (host approval / instant book)
    // ─────────────────────────────────────────────────────────────────────────

    public function capture(EscrowTransaction $escrow, ?User $actor = null): EscrowTransaction
    {
        $failure = null;

        $result = $this->mutate($escrow, function (EscrowTransaction $e) use ($actor, &$failure) {
            if ($e->status === EscrowStatus::HeldInEscrow) {
                return $e;
            }
            $this->assertCanMove($e, EscrowStatus::HeldInEscrow);

            try {
                $paymentId = $this->payments->gateway($e->gateway)->capture($e);
            } catch (Throwable $ex) {
                // Typical cause: authorisation expired before the host responded.
                $this->transition($e, EscrowStatus::Failed, 'capture_failed', actor: $actor, apply: [
                    'failure_code' => 'CAPTURE_FAILED',
                    'failure_message' => mb_substr($ex->getMessage(), 0, 1000),
                ]);
                $e->booking->nights()->delete();
                $e->booking->forceFill(['status' => BookingStatus::Expired])->save();
                $failure = $ex;

                return $e;
            }

            $booking = $e->booking;

            $this->transition($e, EscrowStatus::HeldInEscrow, 'captured', $e->gross_amount_minor, $actor,
                gatewayObjectId: $paymentId, apply: [
                    'gateway_payment_id' => $paymentId,
                    'held_at' => now(),
                    // Check-out + delay by default; with release_after=check_in, scheduled
                    // arrival + delay, which a QR check-in then resets.
                    'release_eligible_at' => self::releaseDueAt($booking),
                ]);

            $booking->forceFill(['status' => BookingStatus::Confirmed, 'approved_at' => now()])->save();

            // The guest has now been charged, so the tax invoice is due.
            $this->invoices->bookingInvoice($booking->refresh());
            $booking->customer->notify(new BookingConfirmed($booking));
            \App\Services\Notify\BookingEvents::tell($booking, 'confirmed', ['host']);

            // Open the thread with a line both sides can see, so nobody has to
            // start a conversation from nothing.
            $messaging = app(\App\Services\Messaging\MessagingService::class);
            $messaging->system(
                $messaging->threadFor($booking),
                'Booking confirmed for '.$booking->check_in_date->format('j M').' to '
                    .$booking->check_out_date->format('j M Y').'. You can talk here about arrival times and directions.',
            );

            // House rules, guidebook, address, contact and city guide. The money is
            // already captured, so a problem here must not undo the booking.
            try {
                $listing = $booking->listing;
                $guide = $messaging->system($messaging->threadFor($booking), \App\Support\ArrivalGuide::message($listing));
                // The host's own words get the same off-platform check as anything they type in the chat.
                $guide->update(['flags' => app(\App\Services\Messaging\OffPlatformDetector::class)
                    ->inspect($listing->house_rules."\n".$listing->guidebook) ?: null]);
                $messaging->threadFor($booking)->increment('guest_unread');
            } catch (Throwable $ex) {
                report($ex);
            }

            // Route: create the on-hold transfer now. Failure here is logged, not fatal;
            // the payout sweep retries it before release.
            try {
                $this->payments->payouts($e->payout_driver)->afterCapture($e);
            } catch (Throwable $ex) {
                report($ex);
            }

            return $e;
        });

        if ($failure !== null) {
            throw new EscrowException('Payment could not be captured. The guest must book again.', 'CAPTURE_FAILED', 402, $failure);
        }

        return $result;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Arrival: restart the 24h dispute window from the verified check-in
    // ─────────────────────────────────────────────────────────────────────────

    public function recordCheckIn(Booking $booking, string $method, ?User $actor = null): void
    {
        $escrow = $booking->escrowTransaction ?? throw new EscrowException('No escrow for booking.');

        $this->mutate($escrow, function (EscrowTransaction $e) use ($booking, $method, $actor) {
            if ($booking->checked_in_at !== null) {
                return $e;
            }
            $arrivedAt = now();
            $booking->forceFill([
                'status' => BookingStatus::CheckedIn,
                'checked_in_at' => $arrivedAt,
                'check_in_method' => $method,
            ])->save();

            $e->forceFill([
                'release_eligible_at' => self::releaseDueAt($booking, $arrivedAt),
            ])->save();

            $this->ledger->record($e, 'guest_checked_in', $e->status, $e->status, actor: $actor,
                actorType: $actor ? 'user' : 'system', note: "method={$method}");

            return $e;
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 4. Release (scheduled job or admin override)
    // ─────────────────────────────────────────────────────────────────────────

    public function release(EscrowTransaction $escrow, ?User $admin = null): EscrowTransaction
    {
        $failure = null;

        $result = $this->mutate($escrow, function (EscrowTransaction $e) use ($admin, &$failure) {
            if (in_array($e->status, [EscrowStatus::PayoutProcessing, EscrowStatus::ReleasedToHost], true)) {
                return $e;
            }
            $this->assertCanMove($e, EscrowStatus::PayoutProcessing);

            if ($refusal = $this->releaseRefusal($e, isOverride: $admin !== null)) {
                if ($refusal->errorCode === 'MANUAL_REVIEW_REQUIRED') {
                    $e->forceFill(['failure_code' => 'MANUAL_REVIEW_REQUIRED'])->save();
                    $failure = $refusal;

                    return $e; // commit the flag
                }
                throw $refusal;
            }

            $e->forceFill([
                'release_attempts' => $e->release_attempts + 1,
                'last_release_attempt_at' => now(),
            ])->save();

            $driver = $this->payments->payouts($e->payout_driver);

            try {
                if ($e->payout_reference === null) {
                    $driver->afterCapture($e); // Route: ensure the held transfer exists
                }
                // Same key for retries of the same attempt; a new attempt (after a
                // confirmed failure) gets a new key so the gateway creates a fresh payout.
                $payout = $driver->initiate($e, "payout-{$e->reference}-{$e->payout_attempt}");
            } catch (Throwable $ex) {
                $e->forceFill([
                    'failure_code' => 'PAYOUT_INIT_FAILED',
                    'failure_message' => mb_substr($ex->getMessage(), 0, 1000),
                ])->save();
                $failure = $ex;

                return $e;
            }

            $from = $e->status;
            $this->transition($e, EscrowStatus::PayoutProcessing,
                $admin ? 'payout_initiated_by_admin' : 'payout_initiated',
                $e->payableToHostMinor(), $admin, gatewayObjectId: $payout->reference,
                meta: ['commission_minor' => $e->platform_commission_minor, 'mode' => $payout->mode, 'from' => $from->value],
                apply: [
                    'payout_reference' => $payout->reference,
                    'payout_status' => $payout->rawStatus,
                    'payout_mode' => $payout->mode,
                    'payout_destination' => $payout->destination,
                    'payout_destination_label' => $payout->destinationLabel,
                    'payout_initiated_at' => now(),
                    'frozen_at' => null,
                    'failure_code' => null,
                    'failure_message' => null,
                ]);

            // Some drivers (Stripe, Route) complete synchronously.
            $this->applyPayoutResult($e, $payout);

            return $e;
        });

        if ($failure instanceof EscrowException) {
            throw $failure;
        }
        if ($failure !== null) {
            throw new EscrowException('Payout could not be started: '.$failure->getMessage(), 'PAYOUT_INIT_FAILED', 502, $failure);
        }

        return $result;
    }

    /** Webhook / reconciliation entry point for payout status changes. */
    public function syncPayout(EscrowTransaction $escrow, PayoutResult $payout): EscrowTransaction
    {
        return $this->mutate($escrow, function (EscrowTransaction $e) use ($payout) {
            if ($e->payout_reference !== $payout->reference) {
                // Stale event for an earlier failed attempt: ignore.
                return $e;
            }
            $this->applyPayoutResult($e, $payout);

            return $e;
        });
    }

    private function applyPayoutResult(EscrowTransaction $e, PayoutResult $payout): void
    {
        $e->forceFill(['payout_status' => $payout->rawStatus])->save();

        if ($payout->isProcessed() && $e->status === EscrowStatus::PayoutProcessing) {
            $this->transition($e, EscrowStatus::ReleasedToHost, 'released', $e->payableToHostMinor(),
                actorType: 'gateway', gatewayObjectId: $payout->reference,
                meta: array_filter(['utr' => $payout->utr, 'mode' => $payout->mode]),
                apply: [
                    'payout_utr' => $payout->utr ?? $e->payout_utr,
                    'payout_mode' => $payout->mode ?? $e->payout_mode,
                    'released_at' => now(),
                ]);
            // A guest who cancelled with a part refund never stayed: the host is paid, the booking stays cancelled.
            if ($e->booking->status !== BookingStatus::Cancelled) {
                $e->booking->forceFill(['status' => BookingStatus::Completed, 'completed_at' => now()])->save();
            }
            $this->invoices->payoutStatement($e->refresh());
            $e->host->notify(new PayoutSent($e));
            \App\Services\Notify\BookingEvents::tell($e->booking, 'payout_sent', [], ['amount_minor' => $e->payableToHostMinor()]);
            \App\Support\Audit::record('escrow.released', $e, new: ['amount_minor' => $e->payableToHostMinor()]);

            return;
        }

        if ($payout->isFailed() && in_array($e->status, [EscrowStatus::PayoutProcessing, EscrowStatus::ReleasedToHost], true)) {
            $wasReleased = $e->status === EscrowStatus::ReleasedToHost;

            // Money is back in the admin account. Next attempt gets a fresh idempotency key.
            $this->transition($e, EscrowStatus::HeldInEscrow, $wasReleased ? 'payout_reversed' : 'payout_failed',
                actorType: 'gateway', gatewayObjectId: $payout->reference, note: $payout->failureReason,
                apply: [
                    'payout_attempt' => $e->payout_attempt + 1,
                    'payout_reference' => null,
                    'payout_utr' => null,
                    'released_at' => null,
                    'failure_code' => $wasReleased ? 'PAYOUT_REVERSED' : 'PAYOUT_FAILED',
                    'failure_message' => $payout->failureReason,
                ]);

            if ($wasReleased) {
                if ($e->booking->status !== BookingStatus::Cancelled) {
                    $e->booking->forceFill(['status' => BookingStatus::CheckedIn, 'completed_at' => null])->save();
                }
                Log::channel('escrow')->critical('escrow.payout_reversed', ['escrow' => $e->reference, 'reason' => $payout->failureReason]);
            }
        }
    }

    private function releaseRefusal(EscrowTransaction $e, bool $isOverride): ?EscrowException
    {
        $profile = $e->host->hostProfile;

        // Destination checks apply even to admin overrides.
        if ($profile === null || ! $this->payments->payouts($e->payout_driver)->isReady($profile)) {
            return new EscrowException('Host has no verified payout destination.', 'PAYOUT_DESTINATION_MISSING', 409);
        }

        if ($isOverride) {
            return null;
        }

        $cooldown = Settings::get('payout_change_hold_hours');

        return match (true) {
            $e->frozen_at !== null,
            $e->disputes()->whereIn('status', ['open', 'under_review'])->exists()
                => new EscrowException('Escrow is frozen by a dispute.', 'ESCROW_FROZEN', 409),
            $e->release_eligible_at === null || $e->release_eligible_at->isFuture()
                => new EscrowException('Release window has not opened yet.', 'RELEASE_NOT_DUE', 409),
            $profile->payout_destination_changed_at?->gt(now()->subHours($cooldown)) === true
                => new EscrowException('Payout details changed recently; payout is paused.', 'PAYOUT_COOLDOWN', 409),
            $e->host_payout_minor > Settings::get('manual_review_threshold_minor')
                => new EscrowException('Payout exceeds the automatic threshold.', 'MANUAL_REVIEW_REQUIRED', 409),
            default => null,
        };
    }

    // ─────────────────────────────────────────────────────────────────────────
    // 5. Refund / void
    // ─────────────────────────────────────────────────────────────────────────

    public function refund(EscrowTransaction $escrow, string $reason, ?User $actor = null): EscrowTransaction
    {
        return $this->mutate($escrow, function (EscrowTransaction $e) use ($reason, $actor) {
            if ($e->status === EscrowStatus::RefundedToCustomer) {
                return $e;
            }
            $this->assertCanMove($e, EscrowStatus::RefundedToCustomer);

            // Anything already paid back (a returned deposit, a partial refund) is not refunded twice.
            $remaining = $e->gross_amount_minor - $e->refunded_amount_minor;
            $refundId = $this->payments->gateway($e->gateway)->refund($e, $remaining, $reason);

            $this->transition($e, EscrowStatus::RefundedToCustomer, 'refunded', $remaining, $actor,
                gatewayObjectId: $refundId, note: $reason, apply: [
                    'gateway_refund_id' => $refundId,
                    'refunded_amount_minor' => $e->gross_amount_minor,
                    'refunded_at' => now(),
                    'tax_refunded_minor' => $e->tax_minor,     // everything back: no GST is owed on it
                    'deposit_status' => $e->deposit_minor > 0 ? 'returned' : 'none',
                    'deposit_returned_minor' => $e->deposit_minor,
                    'deposit_settled_at' => $e->deposit_minor > 0 ? now() : null,
                ]);

            $e->booking->nights()->delete();
            $this->invoices->creditNote($e->booking, $remaining, $reason);
            $e->booking->customer->notify(new RefundIssued($e, $remaining, $reason));
            \App\Services\Notify\BookingEvents::tell($e->booking, 'refunded', [], ['amount_minor' => $remaining]);
            \App\Support\Audit::record('escrow.refunded', $e, new: ['amount_minor' => $remaining], reason: $reason);

            return $e;
        });
    }

    /**
     * Refund part of a captured payment and reduce what the host is owed by the
     * same amount. Used when a dispute is settled somewhere in the middle.
     */
    /**
     * @param int $taxPortionMinor part of $amountMinor that is GST being handed back (from the
     *                             GST collected, not from the host). The host's payout only drops
     *                             by $amountMinor − $taxPortionMinor.
     */
    public function refundPartial(EscrowTransaction $escrow, int $amountMinor, string $reason, ?User $actor = null, int $taxPortionMinor = 0): EscrowTransaction
    {
        return $this->mutate($escrow, function (EscrowTransaction $e) use ($amountMinor, $reason, $actor, $taxPortionMinor) {
            $fromHost = $amountMinor - $taxPortionMinor;
            if ($taxPortionMinor < 0 || $taxPortionMinor > $e->tax_minor - $e->tax_refunded_minor) {
                throw new EscrowException('That would hand back more GST than was collected.', 'PARTIAL_REFUND_INVALID');
            }
            if ($fromHost < 1 || $fromHost >= $e->payableToHostMinor()) {
                throw new EscrowException(
                    'A partial refund must be more than zero and less than the host payout. Refund in full instead.',
                    'PARTIAL_REFUND_INVALID',
                );
            }
            if (! in_array($e->status, [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed], true)) {
                throw EscrowException::invalidTransition($e->status->value, 'partial_refund');
            }
            if (! $this->payments->payouts($e->payout_driver)->supportsPartialRefund()) {
                throw new EscrowException(
                    'This payout driver cannot split a booking. Refund in full, or decide for the host.',
                    'PARTIAL_REFUND_UNSUPPORTED',
                    409,
                );
            }

            $refundId = $this->payments->gateway($e->gateway)->refund($e, $amountMinor, $reason);

            $e->forceFill([
                'gateway_refund_id' => $refundId,
                'refunded_amount_minor' => $e->refunded_amount_minor + $amountMinor,
                'refunded_at' => now(),
                'settlement_host_payout_minor' => $e->payableToHostMinor() - $fromHost,
                'tax_refunded_minor' => $e->tax_refunded_minor + $taxPortionMinor,
                'settlement_note' => mb_substr($reason, 0, 450),
            ])->save();

            $this->ledger->record($e, 'partial_refund', $e->status, $e->status, $amountMinor, $actor,
                $actor ? 'user' : 'system', $refundId, $reason,
                ['host_payout_now' => $e->payableToHostMinor()]);

            $this->invoices->creditNote($e->booking, $amountMinor, $reason);
            $e->booking->customer->notify(new RefundIssued($e, $amountMinor, $reason));
            \App\Services\Notify\BookingEvents::tell($e->booking, 'refunded', [], ['amount_minor' => $amountMinor]);
            \App\Support\Audit::record('escrow.refunded', $e, new: ['amount_minor' => $amountMinor], reason: $reason);

            return $e;
        });
    }

    public function void(EscrowTransaction $escrow, string $reason, ?User $actor = null): EscrowTransaction
    {
        return $this->mutate($escrow, function (EscrowTransaction $e) use ($reason, $actor) {
            if ($e->status === EscrowStatus::Voided) {
                return $e;
            }
            $this->assertCanMove($e, EscrowStatus::Voided);

            if ($e->status === EscrowStatus::Authorized) {
                $this->payments->gateway($e->gateway)->void($e);
            }

            $this->transition($e, EscrowStatus::Voided, 'voided', actor: $actor, note: $reason);
            $e->booking->nights()->delete();

            return $e;
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Freeze / unfreeze
    // ─────────────────────────────────────────────────────────────────────────

    public function freeze(EscrowTransaction $escrow, string $reason, ?User $actor = null, string $actorType = 'system'): EscrowTransaction
    {
        return $this->mutate($escrow, function (EscrowTransaction $e) use ($reason, $actor, $actorType) {
            if ($e->status === EscrowStatus::Disputed) {
                return $e;
            }
            if ($e->status === EscrowStatus::PayoutProcessing) {
                throw new EscrowException('A bank payout is already in flight and cannot be frozen.', 'PAYOUT_IN_FLIGHT', 409);
            }
            $this->assertCanMove($e, EscrowStatus::Disputed);

            $this->transition($e, EscrowStatus::Disputed, 'frozen', actor: $actor, actorType: $actorType,
                note: $reason, apply: ['frozen_at' => now(), 'frozen_reason' => $reason]);

            return $e;
        });
    }

    public function unfreeze(EscrowTransaction $escrow, User $admin, string $note): EscrowTransaction
    {
        return $this->mutate($escrow, function (EscrowTransaction $e) use ($admin, $note) {
            $this->assertCanMove($e, EscrowStatus::HeldInEscrow);
            $this->transition($e, EscrowStatus::HeldInEscrow, 'unfrozen', actor: $admin, note: $note,
                apply: ['frozen_at' => null, 'frozen_reason' => null]);

            return $e;
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Internals
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Moves the payout date, used when a cancellation keeps part of the stay
     * for the host: the guest never arrives, so nothing else would ever start
     * the 24-hour countdown.
     */
    /**
     * When the host's money may be released. Counted from the listing's check-out
     * time on the check-out day (release_after = check_out, the default), or from
     * arrival (release_after = check_in: the verified check-in, else the scheduled one).
     */
    public static function releaseDueAt(Booking $booking, ?\DateTimeInterface $arrivedAt = null): ?\Carbon\CarbonInterface
    {
        $delay = (int) Settings::get('release_delay_hours');

        if (Settings::text('release_after') !== 'check_in') {
            $listing = $booking->listing;
            $departure = \Carbon\CarbonImmutable::parse(
                $booking->check_out_date->toDateString().' '.substr((string) ($listing?->check_out_time ?? '11:00'), 0, 5),
                $listing?->timezone ?: config('app.timezone'),
            )->utc();

            return $departure->addHours($delay);
        }

        $from = $arrivedAt ?? $booking->scheduled_arrival_at;

        return $from ? \Carbon\CarbonImmutable::instance($from)->addHours($delay) : null;
    }

    public function scheduleRelease(EscrowTransaction $escrow, \DateTimeInterface $at, string $note): EscrowTransaction
    {
        return $this->mutate($escrow, function (EscrowTransaction $e) use ($at, $note) {
            if ($e->status !== EscrowStatus::HeldInEscrow) {
                return $e;
            }

            $e->forceFill(['release_eligible_at' => $at])->save();
            $this->ledger->record($e, 'release_scheduled', $e->status, $e->status, $e->payableToHostMinor(),
                note: $note, meta: ['release_at' => $at->format(DATE_ATOM)]);

            return $e;
        });
    }

    /**
     * Pays back part of the money without closing the escrow. Only for the
     * deposit and for cancellation refunds that never touch the host's share.
     * Returns the gateway refund id.
     */
    public function refundAside(EscrowTransaction $escrow, int $amountMinor, string $event, string $note, ?User $actor = null): EscrowTransaction
    {
        return $this->mutate($escrow, function (EscrowTransaction $e) use ($amountMinor, $event, $note, $actor) {
            if ($amountMinor < 1) {
                return $e;
            }
            if ($e->refunded_amount_minor + $amountMinor > $e->gross_amount_minor) {
                throw new EscrowException('That would refund more than was paid.', 'REFUND_EXCEEDS_PAID', 422);
            }
            if (! in_array($e->status, [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed,
                EscrowStatus::PayoutProcessing, EscrowStatus::ReleasedToHost], true)) {
                throw EscrowException::invalidTransition($e->status->value, $event);
            }

            $refundId = $this->payments->gateway($e->gateway)->refund($e, $amountMinor, $note);

            $e->forceFill([
                'refunded_amount_minor' => $e->refunded_amount_minor + $amountMinor,
                'refunded_at' => now(),
                'gateway_refund_id' => $refundId,
            ])->save();

            $this->ledger->record($e, $event, $e->status, $e->status, $amountMinor, $actor,
                $actor ? 'user' : 'system', $refundId, $note);

            return $e;
        });
    }

    /** Records a deposit decision on the escrow row and in the ledger, in one step. */
    public function recordDeposit(EscrowTransaction $escrow, array $changes, string $event, int $amountMinor, ?string $note, ?User $actor = null): EscrowTransaction
    {
        return $this->mutate($escrow, function (EscrowTransaction $e) use ($changes, $event, $amountMinor, $note, $actor) {
            $e->forceFill($changes)->save();
            $this->ledger->record($e, $event, $e->status, $e->status, $amountMinor, $actor,
                $actor ? 'user' : 'system', null, $note);

            return $e;
        });
    }

    private function mutate(EscrowTransaction $escrow, Closure $work): EscrowTransaction
    {
        return Cache::lock("escrow:{$escrow->id}", 120)->block(15, function () use ($escrow, $work) {
            return DB::transaction(function () use ($escrow, $work) {
                $fresh = EscrowTransaction::query()->whereKey($escrow->id)->lockForUpdate()->firstOrFail();

                return $work($fresh);
            });
        });
    }

    private function assertCanMove(EscrowTransaction $e, EscrowStatus $to): void
    {
        if (! $e->status->canTransitionTo($to)) {
            throw EscrowException::invalidTransition($e->status->value, $to->value);
        }
    }

    private function transition(
        EscrowTransaction $e,
        EscrowStatus $to,
        string $event,
        int $amountMinor = 0,
        ?User $actor = null,
        string $actorType = 'system',
        ?string $gatewayObjectId = null,
        ?string $note = null,
        array $meta = [],
        array $apply = [],
    ): void {
        $from = $e->status;
        $this->assertCanMove($e, $to);

        $e->forceFill([...$apply, 'status' => $to])->save();

        $this->ledger->record($e, $event, $from, $to, $amountMinor, $actor,
            $actor ? 'user' : $actorType, $gatewayObjectId, $note, $meta);

        Log::channel('escrow')->info("escrow.{$event}", [
            'escrow' => $e->reference, 'from' => $from->value, 'to' => $to->value, 'amount' => $amountMinor,
        ]);
    }

    private function newReference(): string
    {
        do {
            $ref = 'ESC-'.random_int(1000, 99999).'-IN';
        } while (EscrowTransaction::query()->where('reference', $ref)->exists());

        return $ref;
    }
}
