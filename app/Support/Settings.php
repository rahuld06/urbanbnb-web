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

        return self::stored()[$key] ?? ($configKey ? config($configKey) : null);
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

        $previous = self::get($key);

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
