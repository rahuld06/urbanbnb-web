<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ListingPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Listing photos become WebP in the background, without losing or turning any. */
class WebpPhotosTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
    }

    /** Left half red, right half blue, with noise so WebP has something to save. */
    private function jpeg(int $w, int $h, int $orientation = 1): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, intdiv($w, 2) - 1, $h, 0xDD0000);
        imagefilledrectangle($im, intdiv($w, 2), 0, $w, $h, 0x0000DD);
        ob_start();
        imagejpeg($im, null, 100);
        $jpeg = (string) ob_get_clean();

        $tiff = "II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0);
        $app1 = "Exif\0\0".$tiff;

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
    }

    private function photo(string $path, string $bytes): ListingPhoto
    {
        Storage::disk('public')->put($path, $bytes);

        return $this->makeListing($this->makeHost())->photos()->create(['path' => $path, 'position' => 1])->refresh();
    }

    public function test_a_new_jpg_is_replaced_by_a_smaller_webp_no_wider_than_1920(): void
    {
        $jpeg = $this->jpeg(2400, 1200);
        $photo = $this->photo('listings/a/one.jpg', $jpeg);

        $this->assertSame('listings/a/one.webp', $photo->path);
        $webp = Storage::disk('public')->get($photo->path);
        $this->assertLessThan(strlen($jpeg), strlen($webp));
        [$w, $h, $type] = getimagesizefromstring($webp);
        $this->assertSame([1920, 960, IMAGETYPE_WEBP], [$w, $h, $type]);
        Storage::disk('public')->assertMissing('listings/a/one.jpg');
    }

    public function test_a_photo_with_camera_details_is_converted_even_if_it_grows(): void
    {
        // Heavy noise at the lowest JPG quality: the WebP comes out larger.
        $im = imagecreatetruecolor(300, 300);
        for ($i = 0; $i < 90000; $i++) {
            imagesetpixel($im, $i % 300, intdiv($i, 300), ($i * 2654435761) & 0xFFFFFF);
        }
        ob_start();
        imagejpeg($im, null, 1);
        $plain = (string) ob_get_clean();
        $this->assertSame('listings/a/plain.jpg', $this->photo('listings/a/plain.jpg', $plain)->path);

        $app1 = "Exif\0\0II*\0".pack('V', 8).pack('v', 0).pack('V', 0);
        $photo = $this->photo('listings/a/phone.jpg', "\xFF\xD8\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($plain, 2));
        $this->assertSame('listings/a/phone.webp', $photo->path);
        $this->assertStringNotContainsString('Exif', (string) Storage::disk('public')->get($photo->path));
    }

    /** @return array<string, array{int, string, string}> orientation, first and last corner */
    public static function turns(): array
    {
        return [
            'upside down' => [3, 'blue', 'red'],
            'turned right' => [6, 'red', 'blue'],
            'turned left' => [8, 'blue', 'red'],
            'mirrored and turned' => [5, 'red', 'blue'],
            'mirrored and turned the other way' => [7, 'blue', 'red'],
        ];
    }

    #[DataProvider('turns')]
    public function test_a_sideways_phone_photo_stays_the_right_way_up(int $orientation, string $first, string $last): void
    {
        $photo = $this->photo('listings/a/phone.jpg', $this->jpeg(400, 200, $orientation));
        $im = imagecreatefromstring(Storage::disk('public')->get($photo->path));
        $sideways = $orientation >= 5;

        $this->assertSame($sideways ? [200, 400] : [400, 200], [imagesx($im), imagesy($im)]);
        $colour = fn (int $x, int $y) => (imagecolorat($im, $x, $y) & 0xFF) > 0x80 ? 'blue' : 'red';
        $this->assertSame([$first, $last], [$colour(20, 20), $colour(imagesx($im) - 20, imagesy($im) - 20)]);
    }

    public function test_a_file_that_is_not_a_readable_image_is_left_alone(): void
    {
        $photo = $this->photo('listings/a/broken.jpg', 'not an image');

        $this->assertSame('listings/a/broken.jpg', $photo->path);
        Storage::disk('public')->assertExists('listings/a/broken.jpg');
    }

    public function test_the_command_converts_old_photos_and_keeps_the_originals_private(): void
    {
        Queue::fake();
        $jpeg = $this->jpeg(1200, 600);
        $photo = $this->photo('listings/a/old.jpg', $jpeg);
        $this->assertSame('listings/a/old.jpg', $photo->path);

        $this->artisan('photos:webp')->expectsOutput('1 converted, 0 left as they were.')->assertSuccessful();

        $this->assertSame('listings/a/old.webp', $photo->refresh()->path);
        Storage::disk('public')->assertMissing('listings/a/old.jpg');
        $this->assertSame($jpeg, Storage::disk('local')->get('photo-originals/listings/a/old.jpg'));

        $this->artisan('photos:webp')->expectsOutput('0 converted, 0 left as they were.')->assertSuccessful();
    }

    public function test_the_site_uses_the_built_stylesheet_not_the_browser_script(): void
    {
        $this->get('/help')->assertOk()
            ->assertSee('css/site.css?v=', false)
            ->assertDontSee('cdn.tailwindcss.com', false);
    }
}
