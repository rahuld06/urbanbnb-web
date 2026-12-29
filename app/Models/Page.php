<?php

declare(strict_types=1);

namespace App\Models;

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
