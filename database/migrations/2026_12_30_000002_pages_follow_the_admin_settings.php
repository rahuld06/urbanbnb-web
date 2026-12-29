<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fixed numbers in the written pages become codes such as [reply_hours], which
 * Page::filled() replaces with the admin settings. The refund wording now says
 * that it depends on the stay's policy. Only text that still has our old
 * sentences changes.
 */
return new class extends Migration
{
    private const CHANGES = [
        ['how-urbanbnb-protection-works', 'body', 'until the stay has actually started.</p>', 'until after your stay.</p>'],
        ['how-urbanbnb-protection-works', 'body', 'The host confirms within 24 hours.', 'The host confirms within [reply_hours] hours.'],
        ['how-urbanbnb-protection-works', 'body', 'which starts a 24-hour window.', 'which confirms you arrived.'],
        ['how-urbanbnb-protection-works', 'body', 'Twenty-four hours after check-out, the money moves to their verified bank account, minus our fee.', 'The money moves to their verified bank account [payout_time], minus our fee.'],
        ['how-urbanbnb-protection-works', 'body', 'Tell us within that 24-hour window.', 'Tell us within [problem_hours] hours of check-in.'],
        ['cancellation-options', 'excerpt', 'Cancel any time before you check in and the full amount comes back to you.', 'Cancel any time before you check in. What comes back depends on the policy shown on the stay.'],
        ['cancellation-options', 'body', '<p>Cancel from your <strong>Trips</strong> page and you get everything back, including our fee. Because the money has been sitting with us rather than with the host, there is nothing to claw back.</p>', '<p>Cancel from your <strong>Trips</strong> page. Before you confirm, it shows exactly how much comes back. That depends on the cancellation policy the host chose, which is shown on the stay before you book:</p>'."\n".'<p>[cancellation_rules]</p>'."\n".'<p>A full refund includes our fee. On a partial refund our fee is not returned. A security deposit always comes back in full.</p>'],
        ['cancellation-options', 'body', 'the payment is refunded to the card or account you paid from.', 'your refund goes to the card or account you paid from.'],
        ['cancellation-options', 'body', 'raise an issue instead within 24 hours of arriving.', 'raise an issue instead within [problem_hours] hours of check-in.'],
        ['cancellation-options', 'body', 'A request expires after 24 hours.', 'A request expires after [reply_hours] hours.'],
        ['how-and-when-you-get-paid', 'excerpt', 'Twenty-four hours after your guest checks out, straight to your bank account.', 'Released [payout_time], straight to your bank account.'],
        ['how-and-when-you-get-paid', 'body', 'Twenty-four hours after they check out, we send your share to the bank account or UPI ID you registered.', 'Your share is released [payout_time] and goes to the bank account or UPI ID you registered.'],
        ['how-and-when-you-get-paid', 'body', '</strong> within 24 hours of check-in.', '</strong> within [problem_hours] hours of check-in.'],
        ['how-and-when-you-get-paid', 'body', 'Payouts pause for 72 hours,', 'Payouts pause for [bank_pause_hours] hours,'],
        ['hosting-responsibly', 'body', 'Answer booking requests within 24 hours,', 'Answer booking requests within [reply_hours] hours,'],
        ['about-us', 'body', 'the host is paid 24 hours after check-out.', 'the host is paid [payout_time].'],
        ['terms', 'body', 'release it to the host 24 hours after check-out.', 'release it to the host [payout_time].'],
        ['terms', 'body', 'A guest may cancel any time before check-in for a full refund. Once checked in, cancellation is replaced by raising an issue within 24 hours.', 'A guest may cancel any time before check-in. The refund follows the cancellation policy shown on the stay when it was booked. Once checked in, cancellation is replaced by raising an issue within [problem_hours] hours.'],
        ['terms', 'body', 'Raise an issue within 24 hours of checking in', 'Raise an issue within [problem_hours] hours of checking in'],
    ];

    public function up(): void
    {
        foreach (self::CHANGES as [$slug, $column, $old, $new]) {
            $this->swap($slug, $column, $old, $new);
        }
    }

    public function down(): void
    {
        foreach (self::CHANGES as [$slug, $column, $old, $new]) {
            $this->swap($slug, $column, $new, $old);
        }
    }

    private function swap(string $slug, string $column, string $from, string $to): void
    {
        $text = DB::table('pages')->where('slug', $slug)->value($column);
        $text = is_string($text) ? str_replace("\r\n", "\n", $text) : $text;

        if (is_string($text) && str_contains($text, $from)) {
            DB::table('pages')->where('slug', $slug)->update([$column => str_replace($from, $to, $text), 'updated_at' => now()]);
        }
    }
};
