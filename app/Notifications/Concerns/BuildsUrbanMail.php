<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Support\Company;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * One voice for every email: the company's real support details in the sign-off,
 * and money formatted the way it is on the site.
 */
trait BuildsUrbanMail
{
    protected function mail(string $subject): MailMessage
    {
        $support = Company::support();

        return (new MailMessage)
            ->subject($subject)
            ->salutation("— UrbanBNB\n{$support['email']} · {$support['phone']}");
    }

    protected function inr(int $minor): string
    {
        return '₹'.number_format($minor / 100, 2);
    }

    protected function dates(\App\Models\Booking $booking): string
    {
        return $booking->check_in_date->format('j M Y').' to '.$booking->check_out_date->format('j M Y');
    }
}
