<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Webhooks;

use App\Enums\EscrowStatus;
use App\Http\Controllers\Controller;
use App\Models\EscrowTransaction;
use App\Services\BookingService;
use App\Services\Escrow\EscrowService;
use App\Services\Payments\Gateways\RazorpayGateway;
use App\Services\Payments\Payouts\RazorpayXPayoutGateway;
use App\Services\Payments\Razorpay\PayoutBeneficiaryService;
use App\Services\Payments\Razorpay\RazorpayClient;
use App\Services\Payments\Razorpay\RouteAccountService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Two endpoints because RazorpayX webhooks are configured (and signed) separately
 * from payment-gateway webhooks.
 *
 *   POST /api/razorpay/webhook     payment.*, refund.*, payment.dispute.*, transfer.*,
 *                                  product.route.*, account.* (hosts' Route linked accounts)
 *   POST /api/razorpay/x-webhook   payout.*, fund_account.validation.*
 */
class RazorpayWebhookController extends Controller
{
    use RecordsWebhookEvents;

    public function __construct(
        private readonly EscrowService $escrow,
        private readonly BookingService $bookings,
    ) {}

    public function payments(Request $request): Response
    {
        return $this->receive($request, 'razorpay', (string) config('payments.razorpay.webhook_secret'));
    }

    public function payouts(Request $request): Response
    {
        return $this->receive($request, 'razorpayx', (string) config('payments.razorpayx.webhook_secret'));
    }

    private function receive(Request $request, string $provider, string $secret): Response
    {
        $raw = $request->getContent();

        if (! RazorpayClient::verifyWebhookSignature($raw, (string) $request->header('X-Razorpay-Signature'), $secret)) {
            return response('Invalid signature', 400);
        }

        $body = json_decode($raw, true) ?: [];
        $event = (string) ($body['event'] ?? '');
        // Razorpay sends a unique id per event; fall back to a body hash.
        $eventId = (string) ($request->header('X-Razorpay-Event-Id') ?: hash('sha256', $raw));

        return $this->processOnce($provider, $eventId, $event, $body, fn () => $this->route($event, $body['payload'] ?? []));
    }

    private function route(string $event, array $payload): void
    {
        match (true) {
            $event === 'payment.authorized' => $this->onAuthorized($payload['payment']['entity']),
            $event === 'payment.failed' => Log::channel('escrow')->info('razorpay.payment_failed', [
                'payment' => $payload['payment']['entity']['id'] ?? null,
                'reason' => $payload['payment']['entity']['error_description'] ?? null,
            ]),
            str_starts_with($event, 'payment.dispute.created') => $this->onChargeback($payload['dispute']['entity'] ?? []),
            str_starts_with($event, 'payout.') => $this->onPayout($payload['payout']['entity']),
            str_starts_with($event, 'fund_account.validation.') => PayoutBeneficiaryService::make()
                ->applyValidation($payload['fund_account.validation']['entity'] ?? $payload['fund_account_validation']['entity'] ?? []),
            str_starts_with($event, 'product.route.'), str_starts_with($event, 'account.')
                => RouteAccountService::applyWebhook($event, $payload),
            str_starts_with($event, 'refund.') => Log::channel('escrow')->info("razorpay.{$event}", [
                'refund' => $payload['refund']['entity']['id'] ?? null,
            ]),
            default => Log::channel('escrow')->debug('razorpay.unhandled', ['event' => $event]),
        };
    }

    private function onAuthorized(array $payment): void
    {
        $tx = EscrowTransaction::query()->where('gateway_order_id', $payment['order_id'] ?? '')->first();
        if (! $tx || $tx->status !== EscrowStatus::AwaitingPayment) {
            return;
        }

        $auth = (new RazorpayGateway(RazorpayClient::payments()))->authorizationFromPayment($payment, $tx);

        $this->bookings->handleAuthorized($tx, $auth);
    }

    private function onChargeback(array $dispute): void
    {
        $tx = EscrowTransaction::query()->where('gateway_payment_id', $dispute['payment_id'] ?? '')->first();

        if ($tx && $tx->status->canTransitionTo(EscrowStatus::Disputed) && $tx->status !== EscrowStatus::PayoutProcessing) {
            $this->escrow->freeze($tx, "Card/UPI dispute {$dispute['id']}", actorType: 'gateway');
        }
        Log::channel('escrow')->warning('razorpay.chargeback', ['dispute' => $dispute['id'] ?? null, 'escrow' => $tx?->reference]);
    }

    private function onPayout(array $payout): void
    {
        $tx = EscrowTransaction::query()
            ->where('payout_reference', $payout['id'])
            ->orWhere('reference', $payout['reference_id'] ?? '__none__')
            ->with('host.hostProfile')
            ->first();

        if (! $tx) {
            Log::channel('escrow')->warning('razorpayx.unknown_payout', ['payout' => $payout['id']]);

            return;
        }

        $result = (new RazorpayXPayoutGateway(RazorpayClient::payouts()))->map($payout, $tx->host->hostProfile);
        $this->escrow->syncPayout($tx, $result);
    }
}
