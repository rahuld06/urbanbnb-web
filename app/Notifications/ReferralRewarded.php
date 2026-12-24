<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\HostReferral;
use App\Notifications\Concerns\ObserverAlert;
use App\Services\Notify\Alert;
use App\Services\Referrals\ReferralSummary;
use App\Support\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the referrer: a host they brought in is live, and the reward is in their balance. */
final class ReferralRewarded extends Notification implements ShouldQueue
{
    use ObserverAlert, Queueable;

    public function __construct(public readonly HostReferral $referral) {}

    public function toMail(object $notifiable): MailMessage
    {
        $alert = $this->toAlert($notifiable);

        return $this->hostMail($alert->title)
            ->from(Company::hostEmail(), 'UrbanBNB')
            ->greeting('Hi '.$notifiable->name)
            ->line($alert->body)
            ->line('We pay it to the payout account on your profile.')
            ->action('See my referrals', $alert->url);
    }

    public function toAlert(object $notifiable): Alert
    {
        $amount = $this->inr((int) round((float) $this->referral->reward_amount * 100));
        $host = ReferralSummary::mask((string) $this->referral->referredHost->name);

        return new Alert('referral_rewarded', 'You earned '.$amount,
            "The host you referred ({$host}) is verified and has a listing approved. {$amount} was added to your reward balance.",
            url: route($this->referral->referrer_role === 'partner' ? 'partner.dashboard' : 'host.referrals'));
    }
}
