<?php

declare(strict_types=1);

namespace App\Services\Notify;

/**
 * What a notification wants to say on the short channels, independent of how
 * any provider wants it formatted.
 */
final readonly class Alert
{
    /**
     * @param string       $key   template key shared by SMS and WhatsApp ("booking_confirmed")
     * @param string       $title push title
     * @param string       $body  push body, and the plain text used by the log drivers and Twilio
     * @param list<string> $vars  ordered values for registered SMS / WhatsApp templates
     * @param string|null  $url   where tapping the push should land
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $body,
        public array $vars = [],
        public ?string $url = null,
    ) {}
}
