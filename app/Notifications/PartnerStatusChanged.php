<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\PartnerStatus;
use App\Notifications\Concerns\ObserverAlert;
use App\Services\Notify\Alert;
use App\Support\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To a freelancer partner: under review, approved (with their code) or suspended. */
final class PartnerStatusChanged extends Notification implements ShouldQueue
{
    use ObserverAlert, Queueable;

    public function __construct(public readonly PartnerStatus $status, public readonly ?string $reason = null) {}

    public function toMail(object $notifiable): MailMessage
    {
        $alert = $this->toAlert($notifiable);
        $mail = $this->hostMail($alert->title)
            ->from(Company::hostEmail(), 'UrbanBNB')
            ->greeting('Hi '.$notifiable->name)
            ->line($alert->body);

        match ($this->status) {
            PartnerStatus::Pending => $mail->line('We check your PAN and payout details first. Your referral code starts working as soon as you are approved, and we email you then.'),
            PartnerStatus::Approved => $mail->line('**Your code:** '.$notifiable->referral_code)
                ->line('Share this link with homestay owners: '.url('/host').'?ref='.$notifiable->referral_code)
                ->line('You earn a reward for each host who is verified and gets a first listing approved, once our team confirms it.'),
            PartnerStatus::Suspended => $mail->line('**Why:** '.$this->reason),
        };

        return $mail->action('Open my partner dashboard', route('partner.dashboard'));
    }

    public function toAlert(object $notifiable): Alert
    {
        [$title, $body] = match ($this->status) {
            PartnerStatus::Pending => ['Your partner account is under review', 'Thank you for signing up as an UrbanBNB freelancer partner. Your account is under review.'],
            PartnerStatus::Approved => ['You are an approved UrbanBNB partner', 'Your partner account is approved and your referral code is active.'],
            PartnerStatus::Suspended => ['Your partner account is suspended', 'Your partner account is suspended and your referral code no longer works.'],
        };

        return new Alert('partner_'.$this->status->value, $title, $body, url: route('partner.dashboard'));
    }
}
