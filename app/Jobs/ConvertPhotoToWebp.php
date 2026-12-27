<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ListingPhoto;
use GdImage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Turns an uploaded JPG or PNG listing photo into a smaller WebP.
 *
 * Runs in the background, so the upload itself stays quick and the original is
 * shown until the WebP is ready. A photo that cannot be converted is left as is.
 */
final class ConvertPhotoToWebp implements ShouldQueue
{
    use Queueable;

    private const MAX_WIDTH = 1920;

    private const QUALITY = 80;

    /** @param string|null $archiveOn private disk to keep the original on; null deletes it */
    public function __construct(public int $photoId, public ?string $archiveOn = null) {}

    public function handle(): void
    {
        $photo = ListingPhoto::query()->find($this->photoId);
        $disk = Storage::disk('public');

        if ($photo === null || ! preg_match('/\.(jpe?g|png)$/i', $photo->path) || ! $disk->exists($photo->path)) {
            return;
        }

        $old = $photo->path;
        $original = (string) $disk->get($old);
        $webp = $this->webp($original);

        // A phone photo's Exif can hold the exact location, so those are converted even if the file grows.
        if ($webp === null || (strlen($webp) >= strlen($original) && ! str_contains($original, 'Exif'))) {
            return;
        }

        $new = preg_replace('/\.\w+$/', '.webp', $old);

        if (! $disk->put($new, $webp)) {
            return;
        }

        // Only if nobody removed the photo while we were converting it.
        if (! ListingPhoto::query()->whereKey($photo->id)->where('path', $old)->update(['path' => $new])) {
            $disk->delete($new);

            return;
        }

        if ($this->archiveOn === null || Storage::disk($this->archiveOn)->put("photo-originals/{$old}", $original)) {
            $disk->delete($old);
        }
    }

    private function webp(string $bytes): ?string
    {
        $image = @imagecreatefromstring($bytes);

        if (! $image instanceof GdImage) {
            return null;
        }

        imagepalettetotruecolor($image);
        $image = $this->upright($image, $bytes);

        if (imagesx($image) > self::MAX_WIDTH) {
            $image = imagescale($image, self::MAX_WIDTH, -1, IMG_BICUBIC);
        }

        imagealphablending($image, false);
        imagesavealpha($image, true);

        ob_start();
        $ok = imagewebp($image, null, self::QUALITY);
        $webp = (string) ob_get_clean();

        return $ok && $webp !== '' ? $webp : null;
    }

    /** Phones store a sideways photo plus a "turn it" note, which WebP output would lose. */
    private function upright(GdImage $image, string $bytes): GdImage
    {
        $exif = [];

        if (str_starts_with($bytes, "\xFF\xD8") && function_exists('exif_read_data')) {
            $stream = fopen('php://memory', 'r+b');
            fwrite($stream, $bytes);
            rewind($stream);
            $exif = @exif_read_data($stream) ?: [];
            fclose($stream);
        }

        $orientation = (int) ($exif['Orientation'] ?? 1);

        if (in_array($orientation, [2, 5, 7, 4], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }

        // Counter-clockwise degrees; 5 and 7 have been mirrored above.
        $angle = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$orientation] ?? 0;

        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }
}
