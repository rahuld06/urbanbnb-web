<?php

declare(strict_types=1);

namespace App\Enums;

/** How held money reaches the host. */
enum PayoutDriver: string
{
    /** Funds settle into the ADMIN bank account; RazorpayX pays hosts from it (IMPS/NEFT/UPI). */
    case RazorpayX = 'razorpayx';

    /** Funds stay in Razorpay's nodal account as an on-hold Route transfer until release. */
    case RazorpayRoute = 'razorpay_route';

    public function provider(): PaymentProvider
    {
        return match ($this) {
            self::RazorpayX, self::RazorpayRoute => PaymentProvider::Razorpay,
        };
    }
}
