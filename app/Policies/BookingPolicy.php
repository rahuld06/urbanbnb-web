<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function viewAsCustomer(User $user, Booking $booking): bool
    {
        return $booking->customer_id === $user->id;
    }

    public function manageAsHost(User $user, Booking $booking): bool
    {
        return $booking->host_id === $user->id;
    }
}
