<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Platform settings with config files as the fallback. Values live in the
 * database so admins can change them without a deploy; reads are cached.
 *
 * Fee changes never affect money in flight: every booking snapshots its own
 * rates at checkout, and every invoice freezes the company details it was
 * issued with.
 */
final class Settings
{
    private const CACHE_KEY = 'platform.settings';

    /** key => [config fallback, type] */
    public const DEFINITIONS = [
        // Money and timings
        'guest_service_fee_bps' => ['escrow.guest_service_fee_bps', 'int'],
        'commission_rate_bps' => ['escrow.commission_rate_bps', 'int'],
        'release_delay_hours' => ['escrow.release_delay_hours', 'int'],
        'release_after' => ['escrow.release_after', 'string'],
        'host_response_window_hours' => ['escrow.host_response_window_hours', 'int'],
        'manual_review_threshold_minor' => ['escrow.manual_review_threshold_minor', 'int'],
        'min_listing_photos' => ['listings.min_photos', 'int'],
        'fee_gst_bps' => ['company.invoice.fee_gst_bps', 'int'],

        // Referral rewards, in whole rupees. Copied onto each referral at sign-up.
        'partner_reward_inr' => ['urbanbnb.referrals.partner.reward_inr', 'int'],
        'host_reward_inr' => ['urbanbnb.referrals.host.reward_inr', 'int'],

        // Rules for stays and hosts
        'problem_report_hours' => ['escrow.problem_report_hours', 'int'],
        'deposit_claim_hours' => ['cancellation.deposit_claim_window_hours', 'int'],
        'payout_change_hold_hours' => ['payments.destination_change_cooldown_hours', 'int'],
        // Cancellation policies. Bookings already made keep their own copy.
        'cancel_flexible_full_hours' => ['cancellation.editable.flexible.full_hours', 'int'],
        'cancel_flexible_part_hours' => ['cancellation.editable.flexible.part_hours', 'int'],
        'cancel_flexible_part_percent' => ['cancellation.editable.flexible.part_percent', 'int'],
        'cancel_moderate_full_hours' => ['cancellation.editable.moderate.full_hours', 'int'],
        'cancel_moderate_part_hours' => ['cancellation.editable.moderate.part_hours', 'int'],
        'cancel_moderate_part_percent' => ['cancellation.editable.moderate.part_percent', 'int'],
        'cancel_strict_full_hours' => ['cancellation.editable.strict.full_hours', 'int'],
        'cancel_strict_part_hours' => ['cancellation.editable.strict.part_hours', 'int'],
        'cancel_strict_part_percent' => ['cancellation.editable.strict.part_percent', 'int'],
        'review_window_days' => ['listings.review_window_days', 'int'],
        'signup_min_photos' => ['listings.signup_min_photos', 'int'],

        // GST added on top of the guest's price (off until confirmed; see config/escrow.php).
        'gst_on_top_enabled' => ['escrow.gst.enabled', 'int'],
        'gst_room_exempt_upto_minor' => ['escrow.gst.room_exempt_upto_minor', 'int'],
        'gst_room_mid_upto_minor' => ['escrow.gst.room_mid_upto_minor', 'int'],
        'gst_room_mid_bps' => ['escrow.gst.room_mid_bps', 'int'],
        'gst_room_high_bps' => ['escrow.gst.room_high_bps', 'int'],
        'gst_commission_payer' => ['escrow.gst.commission_payer', 'string'],
        'gst_tcs_bps' => ['escrow.gst.tcs_bps', 'int'],

        // Dynamic pricing. Disabled by default: the host's own price is used
        // until somebody deliberately turns the engine on.
        'pricing_engine_enabled' => ['pricing.enabled', 'int'],
        'pricing_global_min_minor' => ['pricing.global_min_minor', 'int'],
        'pricing_global_max_minor' => ['pricing.global_max_minor', 'int'],
        'pricing_min_percent_of_base' => ['pricing.min_percent_of_base', 'int'],
        'pricing_max_percent_of_base' => ['pricing.max_percent_of_base', 'int'],

        // 'testing' or 'live'. Decides whether the warning banner shows.
        'site_mode' => ['site.mode', 'string'],

        // How customers reach us
        'support_phone' => ['company.support.phone', 'string'],
        'support_whatsapp' => ['company.support.whatsapp', 'string'],
        'guest_support_email' => ['urbanbnb.support.guest_email', 'string'],
        'host_support_email' => ['urbanbnb.support.host_email', 'string'],
        'support_hours' => ['company.support.hours', 'string'],

        // Shown at /grievance-officer
        'grievance_name' => ['company.grievance.name', 'string'],
        'grievance_designation' => ['company.grievance.designation', 'string'],
        'grievance_email' => ['company.grievance.email', 'string'],
        'grievance_phone' => ['company.grievance.phone', 'string'],

        // Told when a payout fails or the health check finds a problem
        'alert_email' => ['escrow.admin_alert_email', 'string'],

        // Turns "Coming soon" in the footer into a Google Play link
        'guest_app_on_play' => ['apps.guest.on_play', 'int'],
        'host_app_on_play' => ['apps.host.on_play', 'int'],

        // Printed on invoices
        'company_legal_name' => ['company.legal_name', 'string'],
        'company_address' => ['company.address', 'string'],
        'company_gstin' => ['company.gstin', 'string'],
        'company_pan' => ['company.pan', 'string'],
        'company_cin' => ['company.cin', 'string'],
    ];

    public static function get(string $key): int
    {
        return (int) self::value($key);
    }

    public static function text(string $key): ?string
    {
        $value = self::value($key);

        return $value === null || $value === '' ? null : (string) $value;
    }

    public static function value(string $key): int|string|null
    {
        [$configKey] = self::DEFINITIONS[$key] ?? [null];
        $value = self::stored()[$key] ?? ($configKey ? config($configKey) : null);

        // Some config files hold a true/false or a decimal.
        return is_bool($value) || is_float($value) ? (int) $value : $value;
    }

    /** A rate held in basis points, as people write it: 500 is "5", 50 is "0.5". */
    public static function percent(string $key): string
    {
        return rtrim(rtrim(number_format(self::get($key) / 100, 2), '0'), '.');
    }

    /** @return array<string, int|string> only the stored overrides */
    public static function stored(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => PlatformSetting::query()
            ->pluck('value', 'key')
            ->map(fn ($v) => is_array($v) ? ($v['value'] ?? null) : $v)
            ->filter(fn ($v) => $v !== null)
            ->all());
    }

    /** @return array<string, int|string|null> every setting, stored value or config default */
    public static function current(): array
    {
        return collect(self::DEFINITIONS)
            ->map(fn (array $definition, string $key) => self::value($key))
            ->all();
    }

    public static function set(string $key, int|string|null $value, ?int $userId = null): void
    {
        abort_unless(array_key_exists($key, self::DEFINITIONS), 500, "Unknown setting {$key}");

        [, $type] = self::DEFINITIONS[$key];
        $clean = $type === 'int' ? (int) $value : (is_string($value) ? trim($value) : $value);

        $previous = self::value($key);

        PlatformSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => ['value' => $clean], 'updated_by' => $userId],
        );

        // Fee and commission changes decide what hosts earn, so they are logged.
        if ($previous !== $clean) {
            Audit::record('settings.changed', label: $key,
                old: [$key => $previous], new: [$key => $clean]);
        }

        Cache::forget(self::CACHE_KEY);
    }

    /** True when the site should tell everyone it is not real yet. */
    public static function isTesting(): bool
    {
        return self::text('site_mode') !== 'live';
    }
}
