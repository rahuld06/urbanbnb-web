<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\ConvertPhotoToWebp;
use App\Models\ListingPhoto;
use Illuminate\Console\Command;

/** One-off for photos uploaded before the automatic conversion. Safe to run again. */
class ConvertPhotos extends Command
{
    protected $signature = 'photos:webp';

    protected $description = 'Convert existing listing photos to WebP, keeping the originals in private storage';

    public function handle(): int
    {
        $ids = ListingPhoto::query()->where('path', 'not like', '%.webp')->pluck('id');
        $ids->each(fn (int $id) => (new ConvertPhotoToWebp($id, archiveOn: 'local'))->handle());

        $left = ListingPhoto::query()->where('path', 'not like', '%.webp')->count();
        $this->info(($ids->count() - $left)." converted, {$left} left as they were.");

        return self::SUCCESS;
    }
}
