<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\BuildsUrbanMail;
use App\Notifications\Concerns\UsesChannels;
use App\Services\Notify\Alert;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\InteractsWithQueue;

/**
 * To the host, the moment a guest has paid. This is the most important email we
 * send: the request expires on its own, so a host who misses it loses the
 * booking without ever knowing it existed.
 */
final class BookingRequestReceived extends Notification implements ShouldQueue
{
    use UsesChannels, BuildsUrbanMail, InteractsWithQueue, \Illuminate\Bus\Queueable;

    public function __construct(public readonly Booking $booking) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, ['mail', 'database'], ['push', 'sms', 'whatsapp']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $escrow = $this->booking->escrowTransaction;
        $deadline = $this->booking->host_response_due_at;

        return $this->hostMail('New booking request: '.$this->booking->listing->title)
            ->greeting('You have a booking request')
            ->line(($this->booking->customer->name ?? 'A guest').' has paid for '
                .$this->booking->nights.' nights at '.$this->booking->listing->title.'.')
            ->line('**Dates:** '.$this->dates($this->booking))
            ->line('**Guests:** '.$this->booking->guests_count)
            ->line('**You receive:** '.$this->inr($escrow?->host_payout_minor ?? 0).' after our commission')
            ->line($deadline
                ? '**Answer by '.$deadline->format('j M, g:ia').'.** After that the request expires and the guest is refunded in full.'
                : 'Please answer within '.\App\Support\Settings::get('host_response_window_hours').' hours.')
            ->action('Open booking requests', url('/host/requests'));
    }

    public function toAlert(object $notifiable): Alert
    {
        return new Alert(
            key: 'booking_request',
            title: 'New booking request',
            body: $this->booking->listing->title.', '.$this->dates($this->booking).'. Please respond within '.\App\Support\Settings::get('host_response_window_hours').' hours.',
            vars: [$this->booking->listing->title, $this->dates($this->booking)],
            url: route('host.requests'),
        );
    }

    public function toArray(object $notifiable): array
    {
        return [
            'reference' => $this->booking->reference,
            'title' => 'New booking request',
            'body' => $this->booking->listing->title.' · '.$this->dates($this->booking),
        ];
    }
}
