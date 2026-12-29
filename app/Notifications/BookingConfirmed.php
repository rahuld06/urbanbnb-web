<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Booking;
use App\Notifications\Concerns\BuildsUrbanMail;
use App\Notifications\Concerns\UsesChannels;
use App\Services\Notify\Alert;
use App\Support\ArrivalGuide;
use App\Support\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the guest, once the host has accepted and the money is captured. */
final class BookingConfirmed extends Notification implements ShouldQueue
{
    use UsesChannels, BuildsUrbanMail, Queueable;

    public function __construct(public readonly Booking $booking) {}

    public function via(object $notifiable): array
    {
        return $this->channelsFor($notifiable, ['mail', 'database'], ['push', 'sms', 'whatsapp']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $listing = $this->booking->listing;
        $support = Company::support();
        $cityGuide = ArrivalGuide::cityGuide($listing);

        return $this->mail('Confirmed: '.$listing->title)
            ->greeting('Your stay is confirmed')
            ->line($listing->title.' in '.$listing->city.' is booked for '.$this->dates($this->booking).'.')
            ->line('**Address:** '.$listing->fullAddress().' ([directions]('.$listing->directionsUrl(true).'))')
            ->line('**Contact:** '.$support['phone'].' ('.$support['hours'].')')
            // Text the host wrote stays in the chat, so it cannot put links in our email.
            ->line('**House rules:** '.implode('. ', ArrivalGuide::rules($listing)).'. '
                .'Your host\'s own rules and guidebook are in [your messages]('.route('messages').').')
            ->when($cityGuide, fn ($mail) => $mail->line('**City guide:** ['.$cityGuide->title.']('.route('page', $cityGuide).')'))
            ->line('**Total paid:** '.$this->inr($this->booking->total_price_minor))
            ->line('We are holding that money. The host is paid '.\App\Support\PayoutTiming::after().'. '
                .'If anything is wrong, tell us within '.\App\Support\Settings::get('problem_report_hours').' hours of check-in and we hold the payout.')
            ->line('Your check-in code is on your trips page. Show it to the host on arrival.')
            ->action('View your trip', url('/trips'));
    }

    public function toAlert(object $notifiable): Alert
    {
        return new Alert(
            key: 'booking_confirmed',
            title: 'Booking confirmed',
            body: $this->booking->listing->title.', '.$this->dates($this->booking).'. Reference '.$this->booking->reference.'.',
            vars: [$this->booking->listing->title, $this->dates($this->booking), $this->booking->reference],
            url: route('trips'),
        );
    }

    public function toArray(object $notifiable): array
    {
        return [
            'reference' => $this->booking->reference,
            'title' => 'Booking confirmed',
            'body' => $this->booking->listing->title.' · '.$this->dates($this->booking),
        ];
    }
}
