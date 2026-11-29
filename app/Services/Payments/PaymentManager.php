<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Contracts\Payments\PaymentGateway;
use App\Contracts\Payments\PayoutGateway;
use App\Enums\PaymentProvider;
use App\Enums\PayoutDriver;
use App\Services\Payments\Gateways\RazorpayGateway;
use App\Services\Payments\Payouts\RazorpayRoutePayoutGateway;
use App\Services\Payments\Payouts\RazorpayXPayoutGateway;
use App\Services\Payments\Razorpay\RazorpayClient;
use Illuminate\Contracts\Container\Container;
use LogicException;

/**
 * Resolves drivers. Each escrow row remembers the gateway and payout driver it
 * was created with, so changing .env never strands in-flight money.
 */
final class PaymentManager
{
    public function __construct(private readonly Container $app) {}

    public function defaultProvider(): PaymentProvider
    {
        return PaymentProvider::from((string) config('payments.gateway'));
    }

    public function defaultPayoutDriver(): PayoutDriver
    {
        $driver = PayoutDriver::from((string) config('payments.payout_driver'));

        if ($driver->provider() !== $this->defaultProvider()) {
            throw new LogicException("Payout driver {$driver->value} cannot pay out {$this->defaultProvider()->value} collections.");
        }

        return $driver;
    }

    public function gateway(PaymentProvider|string|null $provider = null): PaymentGateway
    {
        $provider = $provider instanceof PaymentProvider ? $provider
            : ($provider ? PaymentProvider::from($provider) : $this->defaultProvider());

        return match ($provider) {
            PaymentProvider::Razorpay => new RazorpayGateway(RazorpayClient::payments()),
        };
    }

    public function payouts(PayoutDriver|string|null $driver = null): PayoutGateway
    {
        $driver = $driver instanceof PayoutDriver ? $driver
            : ($driver ? PayoutDriver::from($driver) : $this->defaultPayoutDriver());

        return match ($driver) {
            PayoutDriver::RazorpayX => new RazorpayXPayoutGateway(RazorpayClient::payouts()),
            PayoutDriver::RazorpayRoute => new RazorpayRoutePayoutGateway(RazorpayClient::payments()),
            PayoutDriver::Manual => new \App\Services\Payments\Payouts\ManualPayoutGateway(),
        };
    }
}
