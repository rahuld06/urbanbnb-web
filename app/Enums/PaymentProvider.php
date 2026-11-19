<?php

declare(strict_types=1);

namespace App\Enums;

/** Who collects the guest's money. */
enum PaymentProvider: string
{
    case Razorpay = 'razorpay';
}
