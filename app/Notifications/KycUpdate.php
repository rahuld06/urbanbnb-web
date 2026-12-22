<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Booking;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Notifications\Concerns\ObserverAlert;
use App\Services\Notify\Alert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A guest's ID was submitted, approved or rejected. The facts are copied in
 * when the alert is made, because a new upload deletes the earlier document.
 * The file is never attached, and its link needs an admin sign-in.
 * (A rejected guest is told by VerificationDocumentRejected, not from here.)
 */
final class KycUpdate extends Notification implements ShouldQueue
{
    use ObserverAlert, Queueable;

    private int $documentId;

    private string $guest;

    private string $guestEmail;

    private string $document;

    private ?string $reviewer;

    private ?string $reason;

    private ?string $reference;

    /**
     * @param string $event submitted|approved|rejected
     * @param string $audience guest|host|admin
     */
    public function __construct(VerificationDocument $doc, public readonly string $event, public readonly string $audience, ?Booking $booking = null)
    {
        $doc->loadMissing(['user', 'reviewer']);
        $this->documentId = $doc->id;
        $this->guest = $doc->user->name;
        $this->guestEmail = $doc->user->needsEmail() ? 'no email yet' : $doc->user->email;
        $this->document = $doc->type->label();
        $this->reviewer = $doc->reviewer?->name;
        $this->reason = $doc->rejection_reason;
        $this->reference = $booking?->reference;
    }

    public function via(object $notifiable): array
    {
        // The record of a decision goes to the team by email only.
        if (! $notifiable instanceof User || ($this->audience === 'admin' && $this->event !== 'submitted')) {
            return ['mail'];
        }

        return $this->channelsFor($notifiable, ['mail', 'database'], ['push']);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $alert = $this->toAlert($notifiable);
        $mail = $this->{$this->audience === 'host' ? 'hostMail' : 'mail'}($alert->title)->greeting($alert->title)->line($alert->body);

        if ($this->audience === 'admin') {
            $mail->line('**Guest:** '.$this->guest.' · '.$this->guestEmail)->line('**Document:** '.$this->document);
            if ($this->event === 'submitted') {
                $mail->priority(1)->line('The ID is only visible after signing in as an admin.');
            } else {
                $mail->line('**Decided by:** '.($this->reviewer ?? 'unknown'));
                if ($this->event === 'rejected') {
                    $mail->line('**Reason:** '.($this->reason ?? 'none given'));
                }
            }
        }

        return $mail->action(match ($this->audience) {
            'admin' => $this->event === 'submitted' ? 'Review this ID' : 'Open the record',
            'host' => 'Open bookings',
            default => 'Find a stay',
        }, $alert->url);
    }

    public function toAlert(object $notifiable): Alert
    {
        [$title, $body] = match ([$this->event, $this->audience]) {
            ['submitted', 'admin'] => ['Guest ID to check', $this->guest.' uploaded: '.$this->document.'.'],
            ['submitted', 'host'] => ['Guest ID submitted', $this->guest.' sent their ID for booking '.$this->reference.'. Our team is checking it.'],
            ['approved', 'guest'] => ['Your ID is approved', 'Accepted: '.$this->document.'. You are verified.'],
            ['approved', 'admin'] => ['ID approved: '.$this->guest, 'Approved: '.$this->document.'.'],
            ['rejected', 'admin'] => ['ID rejected: '.$this->guest, 'Rejected: '.$this->document.'.'],
        };

        return new Alert('kyc_'.$this->event, $title, $body, url: match ($this->audience) {
            'admin' => route('admin.quick.kyc', $this->documentId),
            'host' => route('host.requests'),
            default => route('home'),
        });
    }
}
