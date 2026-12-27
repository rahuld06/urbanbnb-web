<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Phone numbers, emails, links and map positions inside free text. A guest gets
 * these from a host only once the booking is confirmed and paid.
 */
final class ContactDetails
{
    public const HIDDEN = '[hidden until your booking is confirmed]';

    private const PATTERNS = [
        // Links, except our own
        '~(?:https?://|www\.)(?!(?:www\.)?urbanbnb\.in(?:[/\s?#]|$))\S+~iu',
        '~\b(?:wa\.me|t\.me|maps\.app\.goo\.gl|goo\.gl|instagram\.com|facebook\.com)/\S+~iu',
        // Emails and UPI handles
        '~[\w.+-]+\s?@\s?[\w-]+(?:\.[\w-]+)*~u',
        // Map positions: 25.5729, 91.8968
        '~-?\d{1,3}\.\d{3,}\s*,\s*-?\d{1,3}\.\d{3,}~u',
        // Indian mobiles, however they are spaced; then any +country number; then landlines
        '~(?<!\d)(?:(?:\+|00)?91[\s.()-]*|0)?[6-9६-९৬-৯](?:[\s.()-]*\d){9}(?!\d)~u',
        '~\+\d(?:[\s.()-]*\d){7,14}~u',
        '~(?<!\d)0\d{2,4}[\s-]?\d{6,8}(?!\d)~u',
        // Numbers spelled out
        '~\b(?:(?:zero|one|two|three|four|five|six|seven|eight|nine|double|triple)\b[\s,.-]*){6,}~iu',
    ];

    public static function hide(string $text): string
    {
        return preg_replace(self::PATTERNS, self::HIDDEN, $text) ?? self::HIDDEN;
    }

    public static function in(string $text): bool
    {
        return self::hide($text) !== $text;
    }
}
