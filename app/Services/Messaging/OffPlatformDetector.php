<?php

declare(strict_types=1);

namespace App\Services\Messaging;

/**
 * Spots attempts to move a conversation, or a payment, off the platform.
 *
 * It flags rather than blocks. Blocking looks decisive and is wrong often
 * enough to be worse than useless: "my flight is 6E 231, landing at 14:30"
 * contains digits that look like a phone number, and a guest asking a real
 * question should never be silently stopped.
 *
 * Flagged messages still send. An admin sees them, and the sender sees a
 * reminder that paying outside UrbanBNB voids their protection.
 */
final class OffPlatformDetector
{
    /** @return list<string> the reasons this message was flagged */
    public function inspect(string $body): array
    {
        $flags = [];
        $text = mb_strtolower($body);

        // Indian mobile numbers, with or without spacing tricks
        $digits = preg_replace('/[^\d]/', '', $body) ?? '';
        if (preg_match('/(?:\+?91[\s-]?)?[6-9]\d{9}/', preg_replace('/[\s.\-()]/', '', $body) ?? '')) {
            $flags[] = 'phone_number';
        }

        // Digits spelled out, a common way around a naive filter
        $spelled = ['zero', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine'];
        $spelledCount = 0;
        foreach ($spelled as $word) {
            $spelledCount += substr_count($text, $word);
        }
        if ($spelledCount >= 6) {
            $flags[] = 'spelled_number';
        }

        if (preg_match('/[\w.+-]+@[\w-]+\.[\w.]{2,}/', $body)) {
            $flags[] = 'email_address';
        }

        // UPI handles: name@okaxis, name@paytm and friends
        if (preg_match('/\b[\w.\-]{2,}@(ok[a-z]+|paytm|ybl|upi|apl|axl|ibl)\b/i', $body)) {
            $flags[] = 'upi_id';
        }

        $apps = ['whatsapp', 'whats app', 'telegram', 'signal app', 'instagram', 'messenger'];
        foreach ($apps as $app) {
            if (str_contains($text, $app)) {
                $flags[] = 'other_app';
                break;
            }
        }

        $payments = ['google pay', 'gpay', 'phonepe', 'paytm', 'bank transfer', 'neft', 'imps',
                     'cash on arrival', 'pay directly', 'pay me directly', 'outside the app',
                     'outside urbanbnb', 'avoid the fee', 'without the platform'];
        foreach ($payments as $phrase) {
            if (str_contains($text, $phrase)) {
                $flags[] = 'off_platform_payment';
                break;
            }
        }

        if (preg_match('#https?://(?!(?:www\.)?urbanbnb\.in)#i', $body)) {
            $flags[] = 'external_link';
        }

        return array_values(array_unique($flags));
    }

    /** What the sender is told when something is flagged. */
    public function warningFor(array $flags): ?string
    {
        if ($flags === []) {
            return null;
        }

        if (in_array('off_platform_payment', $flags, true) || in_array('upi_id', $flags, true)) {
            return 'Paying outside UrbanBNB removes every protection you have: no escrow, no refund '
                .'if the place is not as described, and no way for us to help. Keep the payment here.';
        }

        return 'Keep the conversation on UrbanBNB. If you move to another app we cannot see what was '
            .'agreed, which matters if anything goes wrong.';
    }
}
