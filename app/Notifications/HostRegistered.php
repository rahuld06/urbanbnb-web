<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\HostProfile;
use App\Notifications\Concerns\ObserverAlert;
use App\Services\Notify\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Someone applied to host: "under review" to them, "please review" to the team. */
final class HostRegistered extends Notification implements ShouldQueue
{
    use ObserverAlert, Queueable;

    /** @param string $audience host|admin */
    public function __construct(public readonly HostProfile $profile, public readonly string $audience) {}

    public function toMail(object $notifiable): MailMessage
    {
        $user = $this->profile->user;

        if ($this->audience === 'host') {
            return $this->hostMail('Your host registration is under review')
                ->greeting('Welcome, '.$user->name)
                ->line('We have your host application and our team is checking it. You will hear from us by email.')
                ->line('You can send any missing documents while you wait.')
                ->action('See my documents', url('/host/verification'));
        }

        return $this->mail('New host to review: '.$this->profile->display_name)
            ->greeting('New host registration')
            ->line('**Name:** '.$user->name)
            ->line('**Email:** '.($user->needsEmail() ? 'not given yet' : $user->email))
            ->line('**Phone:** '.($user->phone ?? 'not given'))
            ->line('**City:** '.($this->profile->residence_city ?? 'not given'))
            ->line('Check the documents, then approve or reject. You will be asked to sign in if you are not already.')
            ->action('Review this host', $this->link());
    }

    public function toAlert(object $notifiable): Alert
    {
        return $this->audience === 'host'
            ? new Alert('host_registered', 'Registration under review', 'We have your host application and are checking it.', url: url('/host/verification'))
            : new Alert('host_registered', 'New host to review', $this->profile->display_name.' applied to host.', url: $this->link());
    }

    private function link(): string
    {
        return route('admin.quick.host', $this->profile->id);
    }
}
