<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListingPhoto extends Model
{
    protected $fillable = ['path', 'caption', 'position'];

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
