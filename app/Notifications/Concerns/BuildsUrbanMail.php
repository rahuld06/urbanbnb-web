<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Support\Company;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * One voice for every email: the company's real support details in the sign-off,
 * and money formatted the way it is on the site.
 */
trait BuildsUrbanMail
{
    protected function mail(string $subject, ?string $inbox = null): MailMessage
    {
        $inbox = e($inbox ?? Company::guestEmail());
        $phone = e(Company::support()['phone']);

        return (new MailMessage)
            ->subject($subject)
            ->salutation(new HtmlString("— UrbanBNB<br>\n<a href=\"mailto:{$inbox}\">{$inbox}</a> · {$phone}"));
    }

    /** Emails to hosts and freelancer partners sign off with their own inbox. */
    protected function hostMail(string $subject): MailMessage
    {
        return $this->mail($subject, Company::hostEmail());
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
