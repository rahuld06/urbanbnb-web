<?php

declare(strict_types=1);

namespace App\Models;

use App\Jobs\ConvertPhotoToWebp;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingPhoto extends Model
{
    protected $fillable = ['path', 'caption', 'position'];

    protected static function booted(): void
    {
        static::created(fn (self $photo) => ConvertPhotoToWebp::dispatch($photo->id)->afterCommit());
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
