<?php

use App\Enums\PayoutDriver;
use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Models\HostProfile;
use App\Models\User;
use App\Services\Payments\Data\PayoutResult;
use App\Services\Payments\PaymentManager;
use App\Services\Payments\Payouts\RazorpayXPayoutGateway;
use App\Services\Payments\Razorpay\RazorpayClient;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'payments.gateway' => 'razorpay',
        'payments.payout_driver' => 'razorpayx',
        'payments.razorpay.key_secret' => 'rzp_secret',
        'payments.razorpayx.key_id' => 'rzpx_key',
        'payments.razorpayx.key_secret' => 'rzpx_secret',
        'payments.razorpayx.account_number' => '7878780080316316',
        'payments.require_bank_validation' => true,
    ]);
});

/** In-memory escrow with relations, no database needed. */
function fakeEscrow(int $payoutMinor, string $method = 'bank_account'): EscrowTransaction
{
    $profile = (new HostProfile)->forceFill([
        'razorpayx_fund_account_id' => 'fa_123',
        'bank_validated_at' => now(),
        'payout_method' => $method,
        'bank_name' => 'HDFC Bank',
        'bank_account_last4' => '4401',
        'vpa_masked' => 'ra****@okhdfc',
    ]);
    $host = (new User)->setRelation('hostProfile', $profile);
    $booking = (new Booking)->forceFill(['reference' => 'UB-TEST0001']);

    return (new EscrowTransaction)->forceFill([
        'reference' => 'ESC-8840-IN',
        'currency' => 'INR',
        'host_payout_minor' => $payoutMinor,
        'platform_commission_minor' => 151_500,
    ])->setRelation('host', $host)->setRelation('booking', $booking);
}

it('verifies Razorpay checkout signatures', function () {
    $sig = hash_hmac('sha256', 'order_1|pay_1', 'rzp_secret');

    expect(RazorpayClient::verifyPaymentSignature('order_1', 'pay_1', $sig))->toBeTrue()
        ->and(RazorpayClient::verifyPaymentSignature('order_1', 'pay_2', $sig))->toBeFalse();
});

it('rejects webhooks without a valid signature', function () {
    expect(RazorpayClient::verifyWebhookSignature('{"a":1}', 'bad', 'whsec'))->toBeFalse()
        ->and(RazorpayClient::verifyWebhookSignature('{"a":1}', hash_hmac('sha256', '{"a":1}', 'whsec'), 'whsec'))->toBeTrue()
        ->and(RazorpayClient::verifyWebhookSignature('{"a":1}', 'x', ''))->toBeFalse();
});

it('pays hosts from the admin RazorpayX account over IMPS with an idempotency key', function () {
    Http::fake(['api.razorpay.com/v1/payouts' => Http::response([
        'id' => 'pout_1', 'status' => 'processing', 'mode' => 'IMPS', 'fund_account_id' => 'fa_123',
    ])]);

    $result = app(PaymentManager::class)->payouts(PayoutDriver::RazorpayX)
        ->initiate(fakeEscrow(2_878_500), 'payout-ESC-8840-IN-1');

    expect($result->state)->toBe(PayoutResult::PROCESSING)
        ->and($result->destinationLabel)->toBe('HDFC ****4401');

    Http::assertSent(fn ($req) => $req->url() === 'https://api.razorpay.com/v1/payouts'
        && $req->hasHeader('X-Payout-Idempotency', 'payout-ESC-8840-IN-1')
        && $req['account_number'] === '7878780080316316'   // admin account is debited
        && $req['fund_account_id'] === 'fa_123'
        && $req['amount'] === 2_878_500
        && $req['mode'] === 'IMPS'
        && $req['reference_id'] === 'ESC-8840-IN');
});

it('switches to NEFT above the IMPS limit and UPI for VPA hosts', function () {
    Http::fake(['*' => Http::response(['id' => 'pout_2', 'status' => 'queued'])]);
    $driver = app(PaymentManager::class)->payouts(PayoutDriver::RazorpayX);

    $driver->initiate(fakeEscrow(60_000_000), 'k1');
    $driver->initiate(fakeEscrow(10_000, 'vpa'), 'k2');

    $modes = collect(Http::recorded())->map(fn ($pair) => $pair[0]['mode'])->all();
    expect($modes)->toBe(['NEFT', 'UPI']);
});

it('maps payout webhooks to escrow outcomes', function () {
    $x = new RazorpayXPayoutGateway(RazorpayClient::payouts());

    expect($x->map(['id' => 'p', 'status' => 'processed', 'utr' => 'UTR993041'])->isProcessed())->toBeTrue()
        ->and($x->map(['id' => 'p', 'status' => 'processed', 'utr' => 'UTR993041'])->utr)->toBe('UTR993041')
        ->and($x->map(['id' => 'p', 'status' => 'reversed'])->isFailed())->toBeTrue()
        ->and($x->map(['id' => 'p', 'status' => 'queued'])->state)->toBe(PayoutResult::PROCESSING);
});

it('refuses hosts whose bank account is not penny-drop verified', function () {
    $escrow = fakeEscrow(1_000);
    $escrow->host->hostProfile->bank_validated_at = null;

    expect(app(PaymentManager::class)->payouts(PayoutDriver::RazorpayX)->isReady($escrow->host->hostProfile))->toBeFalse();
});

it('rejects an unknown payout driver', function () {
    config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'stripe_connect']);

    app(PaymentManager::class)->defaultPayoutDriver();
})->throws(ValueError::class);
