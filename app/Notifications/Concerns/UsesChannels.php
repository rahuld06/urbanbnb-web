<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\Notify\Alert;

/**
 * Adds push, SMS and WhatsApp to a notification, and honours what the person
 * has switched off.
 *
 * The in-app (database) copy is always kept. Email is dropped when the person
 * has turned that category off. A notification using this trait must provide
 * toAlert().
 */
trait UsesChannels
{
    /**
     * @param list<string> $base  the channels it always had (mail, database)
     * @param list<string> $short which of push|sms|whatsapp this message may use
     * @param string|null  $pref  a ProfileController::OPTIONAL_EMAILS key that can switch the email off
     * @return list<string>
     */
    protected function channelsFor(object $notifiable, array $base, array $short = ['push'], ?string $pref = null): array
    {
        if (! $notifiable instanceof User) {
            return $base;
        }

        $channels = $base;

        // Phone sign-ups without a real email yet: nothing to send mail to.
        if ($notifiable->needsEmail()) {
            $channels = array_values(array_diff($channels, ['mail']));
        }

        if ($pref !== null && ! $notifiable->wants($pref)) {
            $channels = array_values(array_diff($channels, ['mail']));
        }

        // A person who has muted the category hears nothing on the short channels either.
        if ($pref !== null && ! $notifiable->wants($pref)) {
            return $channels;
        }

        if (in_array('push', $short, true) && $notifiable->wantsChannel('push') && $notifiable->deviceTokens()->exists()) {
            $channels[] = PushChannel::class;
        }

        $reachable = $notifiable->phone && $notifiable->is_phone_verified;

        if (in_array('sms', $short, true) && $reachable && $notifiable->wantsChannel('sms')) {
            $channels[] = SmsChannel::class;
        }

        if (in_array('whatsapp', $short, true) && $notifiable->reachableOnWhatsApp()) {
            $channels[] = WhatsAppChannel::class;
        }

        return $channels;
    }

    abstract public function toAlert(object $notifiable): Alert;
}
