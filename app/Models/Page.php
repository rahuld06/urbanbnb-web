<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Cancellation\CancellationTiers;
use App\Support\PayoutTiming;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Page extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_published' => 'boolean', 'needs_legal_review' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Codes an admin can write in a page; each shows the current setting. */
    public const CODES = [
        '[payout_time]' => 'when hosts are paid',
        '[reply_hours]' => 'hours a host has to answer',
        '[problem_hours]' => 'hours to report a problem',
        '[bank_pause_hours]' => 'payout pause after a bank change',
        '[commission]' => 'host commission, %',
        '[guest_fee]' => 'guest service fee, %',
        '[cancellation_rules]' => 'the list of cancellation policies',
    ];

    /** The page's text with its codes replaced by the admin settings. */
    public function filled(string $column = 'body'): string
    {
        $text = (string) $this->{$column};
        if (! str_contains($text, '[')) {
            return $text;
        }

        $rules = '<ul>'.collect(CancellationTiers::all())
            ->map(fn (array $t) => '<li><strong>'.e($t['label']).':</strong> '.e($t['summary']).'</li>')->implode('').'</ul>';

        return strtr($text, [
            '<p>[cancellation_rules]</p>' => $rules,
            '[cancellation_rules]' => $rules,
            '[payout_time]' => PayoutTiming::afterShort(),
            '[reply_hours]' => (string) Settings::get('host_response_window_hours'),
            '[problem_hours]' => (string) Settings::get('problem_report_hours'),
            '[bank_pause_hours]' => (string) Settings::get('payout_change_hold_hours'),
            '[commission]' => Settings::percent('commission_rate_bps').'%',
            '[guest_fee]' => Settings::percent('guest_service_fee_bps').'%',
        ]);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /** Published city guides that no footer group lists already. */
    public static function cityGuides(): \Illuminate\Support\Collection
    {
        return static::query()->published()->where(fn (Builder $q) => $q->whereNull('footer_group')->orWhere('footer_group', 'none'))
            ->where('slug', 'like', 'city-guide-%')->orderBy('title')->get(['slug', 'title']);
    }

    /** Grouped for the footer, in display order. */
    public static function footerGroups(): array
    {
        return static::query()
            ->published()
            ->whereIn('footer_group', ['support', 'hosting', 'company', 'legal'])
            ->orderBy('position')
            ->get(['slug', 'title', 'footer_group'])
            ->groupBy('footer_group')
            ->all();
    }
}
