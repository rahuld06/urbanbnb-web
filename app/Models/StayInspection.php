<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/** The guest's room check at check-in, or the host's inspection at check-out. */
class StayInspection extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['checklist' => 'array', 'photos' => 'array', 'all_ok' => 'boolean'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** Items answered "no". */
    public function problems(): array
    {
        return array_values(array_map(fn ($i) => $i['label'], array_filter($this->checklist ?? [], fn ($i) => ! ($i['ok'] ?? false))));
    }

    /** @return list<string> two-hour links to the photos */
    public function photoUrls(): array
    {
        return array_map(
            fn (int $i) => URL::temporarySignedRoute('signed.inspection-photo', now()->addHours(2), ['inspection' => $this->id, 'index' => $i]),
            array_keys($this->photos ?? []),
        );
    }

    public function present(): array
    {
        return [
            'kind' => $this->kind,
            'by' => $this->user?->name,
            'all_ok' => $this->all_ok,
            'checklist' => $this->checklist,
            'notes' => $this->notes,
            'photos' => $this->photoUrls(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
