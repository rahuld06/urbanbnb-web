<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Notifications\Concerns\ObserverAlert;
use App\Services\Notify\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the host: the request they declined, or let run out, is closed. (Guest and team are told elsewhere.) */
final class HostBookingOutcome extends Notification implements ShouldQueue
{
    use ObserverAlert, Queueable;

    public function __construct(public readonly Booking $booking, public readonly BookingStatus $outcome) {}

    public function toMail(object $notifiable): MailMessage
    {
        $alert = $this->toAlert($notifiable);

        return $this->hostMail($alert->title)
            ->greeting($alert->title)
            ->line($alert->body)
            ->line('**Stay:** '.$this->booking->listing->title)
            ->line('**Dates:** '.$this->dates($this->booking))
            ->action('Open requests', $alert->url);
    }

    public function toAlert(object $notifiable): Alert
    {
        $declined = $this->outcome === BookingStatus::Declined;

        return new Alert('booking_'.$this->outcome->value,
            ($declined ? 'Request declined · ' : 'Request expired · ').$this->booking->reference,
            $declined ? 'You declined this request. The guest is not charged and the dates are free again.'
                : 'You did not answer in time, so the request closed. The guest is not charged and the dates are free again.',
            url: route('host.requests'));
    }
}
