<?php

declare(strict_types=1);

namespace App\Services\Payments\Gateways;

use App\Contracts\Payments\PaymentGateway;
use App\Enums\PaymentProvider;
use App\Exceptions\EscrowException;
use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Services\Escrow\PriceQuote;
use App\Services\Payments\Data\AuthorizationResult;
use App\Services\Payments\Data\CheckoutSession;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\Razorpay\RazorpayClient;
use App\Services\Payments\Razorpay\RazorpayException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Razorpay Standard Checkout with MANUAL capture.
 * Captured money settles to the platform (admin) account on Razorpay's
 * settlement cycle; the host is paid later by the configured payout driver.
 */
final class RazorpayGateway implements PaymentGateway
{
    public function __construct(private readonly RazorpayClient $api) {}

    public function name(): string
    {
        return PaymentProvider::Razorpay->value;
    }

    public function createCheckout(Booking $booking, PriceQuote $quote, string $escrowReference): CheckoutSession
    {
        $booking->loadMissing(['customer', 'listing']);
        $cfg = config('payments.razorpay');

        // Razorpay refuses anything under ₹1. A quote this small means a
        // pricing bug upstream, so fail loudly rather than at the gateway.
        if ($quote->totalMinor < 100) {
            throw new RazorpayException(
                'A booking must come to at least ₹1.',
                'AMOUNT_TOO_SMALL',
                422,
            );
        }

        $order = $this->api->post('/orders', [
            'amount' => $quote->totalMinor,
            'currency' => $quote->currency,
            'receipt' => $booking->reference,                 // ≤ 40 chars
            'payment' => [
                'capture' => 'manual',
                'capture_options' => [
                    'manual_expiry_period' => $cfg['manual_capture_expiry_minutes'],
                    'refund_speed' => 'normal',
                ],
            ],
            'notes' => [
                'booking_reference' => $booking->reference,
                'escrow_reference' => $escrowReference,
                'listing_id' => (string) $booking->listing_id,
                'host_id' => (string) $booking->host_id,
            ],
        ]);

        return $this->session($booking, $order['id'], $quote->totalMinor, $quote->currency);
    }

    /** Reopen the order already created for this booking, so a failed or cancelled payment can be retried. */
    public function resumeCheckout(Booking $booking, EscrowTransaction $escrow): CheckoutSession
    {
        $booking->loadMissing('customer');

        return $this->session($booking, $escrow->gateway_order_id, (int) $escrow->gross_amount_minor, $escrow->currency);
    }

    private function session(Booking $booking, string $orderId, int $amountMinor, string $currency): CheckoutSession
    {
        $cfg = config('payments.razorpay');

        return new CheckoutSession(
            provider: $this->name(),
            orderId: $orderId,
            clientPayload: [
                // Everything Razorpay Checkout needs (mobile SDK and checkout.js share the shape).
                'key_id' => $cfg['key_id'],
                'order_id' => $orderId,
                'amount' => $amountMinor,
                'currency' => $currency,
                'name' => $cfg['brand_name'],
                'description' => 'UrbanBNB booking '.$booking->reference,
                'prefill' => array_filter([
                    'name' => $booking->customer->name,
                    'email' => $booking->customer->email,
                    'contact' => $booking->customer->phone,
                ]),
                'notes' => ['booking_reference' => $booking->reference],
                'theme' => ['color' => $cfg['brand_color']],
            ],
        );
    }

    public function confirmFromClient(EscrowTransaction $escrow, array $payload): ?AuthorizationResult
    {
        $orderId = (string) ($payload['razorpay_order_id'] ?? '');
        $paymentId = (string) ($payload['razorpay_payment_id'] ?? '');
        $signature = (string) ($payload['razorpay_signature'] ?? '');

        if ($orderId !== $escrow->gateway_order_id
            || ! RazorpayClient::verifyPaymentSignature($orderId, $paymentId, $signature)) {
            throw new EscrowException('Payment signature could not be verified.', 'PAYMENT_SIGNATURE_INVALID', 422);
        }

        // Never trust the client for amount or status: read them from Razorpay.
        return $this->authorizationFromPayment($this->api->get("/payments/{$paymentId}"), $escrow);
    }

    /** Also used by the payment.authorized webhook. */
    public function authorizationFromPayment(array $payment, EscrowTransaction $escrow): AuthorizationResult
    {
        if (($payment['order_id'] ?? null) !== $escrow->gateway_order_id) {
            throw new EscrowException('Payment does not belong to this booking.', 'PAYMENT_ORDER_MISMATCH', 422);
        }
        if (! in_array($payment['status'] ?? '', ['authorized', 'captured'], true)) {
            throw new EscrowException('Payment is not authorised yet.', 'PAYMENT_NOT_AUTHORIZED', 409);
        }

        return new AuthorizationResult(
            paymentId: $payment['id'],
            amountMinor: (int) $payment['amount'],
            method: $payment['method'] ?? null,
            expiresAt: CarbonImmutable::createFromTimestamp((int) $payment['created_at'])
                ->addMinutes((int) config('payments.razorpay.manual_capture_expiry_minutes')),
        );
    }

    public function capture(EscrowTransaction $escrow): string
    {
        $paymentId = $escrow->gateway_payment_id
            ?? throw new EscrowException('No authorised payment to capture.', 'NO_PAYMENT');

        // Idempotent: Razorpay has no idempotency key on capture, so check state first.
        $payment = $this->api->get("/payments/{$paymentId}");
        if (($payment['status'] ?? null) === 'captured') {
            return $paymentId;
        }

        try {
            $this->api->post("/payments/{$paymentId}/capture", [
                'amount' => $escrow->gross_amount_minor,
                'currency' => $escrow->currency,
            ]);
        } catch (RazorpayException $e) {
            // A concurrent/earlier capture may have succeeded despite the error.
            if (($this->api->get("/payments/{$paymentId}")['status'] ?? null) !== 'captured') {
                throw $e;
            }
        }

        return $paymentId;
    }

    public function refund(EscrowTransaction $escrow, int $amountMinor, string $reason): string
    {
        $paymentId = (string) $escrow->gateway_payment_id;

        // No idempotency header on refunds: look for one we already created.
        $existing = $this->api->get("/payments/{$paymentId}/refunds")['items'] ?? [];
        foreach ($existing as $r) {
            // Same escrow, same amount and same reason: this exact refund already exists.
            // Matching on the escrow alone would swallow a second, different refund
            // (a returned deposit and then a cancellation refund, say).
            if (($r['notes']['escrow_reference'] ?? null) === $escrow->reference
                && (int) ($r['amount'] ?? -1) === $amountMinor
                && ($r['notes']['reason'] ?? null) === mb_substr($reason, 0, 250)
                && ($r['status'] ?? '') !== 'failed') {
                return $r['id'];
            }
        }

        $payoutOptions = app(PaymentManager::class)->payouts($escrow->payout_driver)->refundOptions($escrow);

        $refund = $this->api->post("/payments/{$paymentId}/refund", [
            'amount' => $amountMinor,
            'speed' => 'normal',
            'notes' => ['escrow_reference' => $escrow->reference, 'reason' => mb_substr($reason, 0, 250)],
            ...$payoutOptions,
        ]);

        return $refund['id'];
    }

    /**
     * Razorpay has no "cancel authorisation" call. An authorised payment that is
     * never captured is refunded automatically when the manual-capture expiry
     * passes, so voiding is a local state change only.
     */
    public function void(EscrowTransaction $escrow): void
    {
        Log::channel('escrow')->info('razorpay.void_local', [
            'escrow' => $escrow->reference,
            'payment' => $escrow->gateway_payment_id,
            'note' => 'Uncaptured authorisation will auto-refund at expiry',
        ]);
    }
}
