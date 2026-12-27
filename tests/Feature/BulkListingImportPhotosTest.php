<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Filament\Pages\BulkListingImport;
use App\Models\Listing;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;
use ZipArchive;

/** Bulk listing import with a ZIP of photos named in the CSV's photos column. */
final class BulkListingImportPhotosTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->host = $this->makeHost();
    }

    private function row(string $title, string $photos, string $category = 'cabin'): array
    {
        return [$title, str_repeat('A calm stone cottage above the valley. ', 2), $category, 'Pine Hollow Road',
            'Laitumkhrah', 'Shillong', 'Meghalaya', '793003', '25.5744', '91.8930', '4', '2', '2', '1',
            '4200', '800', '1', '30', 'no', 'wifi|kitchen', $photos];
    }

    private function csv(array $rows, array $header = BulkListingImport::COLUMNS): UploadedFile
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, $header);
        foreach ($rows as $r) {
            fputcsv($out, array_slice($r, 0, count($header)));
        }
        rewind($out);

        return UploadedFile::fake()->createWithContent('listings.csv', stream_get_contents($out));
    }

    private function image(int $width, string $type = 'jpg'): string
    {
        $im = imagecreatetruecolor($width, (int) ($width * 0.66));
        imagefill($im, 0, 0, imagecolorallocate($im, 30, 90, 60));
        ob_start();
        $type === 'png' ? imagepng($im) : imagejpeg($im, null, 80);

        return (string) ob_get_clean();
    }

    /** @param array<string, string> $files */
    private function zip(array $files): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($files as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }
        $zip->close();

        return UploadedFile::fake()->createWithContent('photos.zip', (string) file_get_contents($path));
    }

    public function test_photos_from_the_zip_are_attached_in_order_and_bad_rows_are_skipped(): void
    {
        $page = Livewire::test(BulkListingImport::class)
            ->fillForm([
                'host_id' => $this->host->id,
                'submit_for_review' => true,
                'file' => $this->csv([
                    $this->row('Pine Hollow Cottage with valley view', 'pine-1.jpg|Pine-2.PNG'),
                    $this->row('Tiny photo cottage that should fail', 'small.jpg'),
                    $this->row('Missing photo cottage that should fail', 'nowhere.jpg'),
                    $this->row('Not a photo cottage that should fail', 'notes.jpg'),
                    $this->row('Cottage without any photos listed', ''),
                ]),
                'photos_zip' => $this->zip([
                    'trip/pine-1.jpg' => $this->image(1600),
                    'trip/pine-2.png' => $this->image(1200, 'png'),
                    'small.jpg' => $this->image(640),
                    'notes.jpg' => 'just some text',
                    '__MACOSX/trip/._pine-1.jpg' => 'mac junk',
                ]),
            ])
            ->call('import');

        $this->assertSame(2, Listing::query()->count());

        $pine = Listing::query()->where('title', 'Pine Hollow Cottage with valley view')->firstOrFail();
        $photos = $pine->photos()->orderBy('position')->get();
        $this->assertSame([1, 2], $photos->pluck('position')->all());
        // Converted to WebP on the way in; the widths show the order was kept.
        $widths = $photos->map(fn ($p) => getimagesizefromstring(Storage::disk('public')->get($p->path))[0]);
        $this->assertSame([1600, 1200], $widths->all());
        $this->assertStringEndsWith('.webp', $photos[0]->path);
        Storage::disk('public')->assertExists($photos->pluck('path')->all());
        $this->assertSame(0, Listing::query()->where('title', 'Cottage without any photos listed')->firstOrFail()->photos()->count());

        $errors = implode("\n", $page->get('errors'));
        $this->assertStringContainsString('small.jpg is 640 px wide', $errors);
        $this->assertStringContainsString('nowhere.jpg is not in the ZIP', $errors);
        $this->assertStringContainsString('notes.jpg is not a JPG, PNG or WEBP photo', $errors);
        // Only the good listing's two photos were written.
        $this->assertCount(2, Storage::disk('public')->allFiles());
    }

    public function test_categories_written_the_everyday_way_are_understood(): void
    {
        $rows = [];
        foreach (['Cabins & cottages', 'Homestay', ' Private Villa ', 'tea-estate', 'COTTAGE', 'Treehouse'] as $i => $category) {
            $rows[] = $this->row("Category check cottage number {$i}", '', $category);
        }

        $page = Livewire::test(BulkListingImport::class)
            ->fillForm(['host_id' => $this->host->id, 'file' => $this->csv($rows)])
            ->call('import');

        $this->assertSame(['cabin', 'homestay', 'private_villa', 'tea_estate', 'cabin'],
            Listing::query()->orderBy('id')->get()->map(fn ($l) => $l->category->value ?? $l->category)->all());
        $errors = implode("\n", $page->get('errors'));
        $this->assertStringContainsString('"Treehouse" is not a category. Use one of: homestay,', $errors);
    }

    public function test_photo_names_without_extension_match_the_zip(): void
    {
        $page = Livewire::test(BulkListingImport::class)
            ->fillForm([
                'host_id' => $this->host->id,
                'file' => $this->csv([
                    $this->row('Sunlight Homestays Divine Grace in Malki', 'SUNLIGHT HOMESTAYS|SUNLIGHT HOMESTAYS1', 'City apartments'),
                    $this->row('Cottage whose photo name is ambiguous', 'twin'),
                ]),
                'photos_zip' => $this->zip([
                    'Sunlight/SUNLIGHT HOMESTAYS.jpg' => $this->image(1600),
                    'Sunlight/SUNLIGHT HOMESTAYS1.png' => $this->image(1200, 'png'),
                    'twin.jpg' => $this->image(1200),
                    'twin.png' => $this->image(1200, 'png'),
                ]),
            ])
            ->call('import');

        $listing = Listing::query()->sole();
        $this->assertSame('city_apartment', $listing->category->value ?? $listing->category);
        $this->assertSame(2, $listing->photos()->count());
        $this->assertStringContainsString('more than one file called twin', implode("\n", $page->get('errors')));
    }

    public function test_importing_the_same_sheet_again_does_not_make_copies(): void
    {
        $sheet = fn () => $this->csv([$this->row('Sunlight Homestays Divine Grace', '')]);

        Livewire::test(BulkListingImport::class)->fillForm(['host_id' => $this->host->id, 'file' => $sheet()])->call('import');
        $again = Livewire::test(BulkListingImport::class)
            ->fillForm(['host_id' => $this->host->id, 'file' => $this->csv([$this->row('  sunlight homestays divine grace ', '')])])
            ->call('import');

        $this->assertSame(1, Listing::query()->count());
        $this->assertStringContainsString('already has a listing called', implode("\n", $again->get('errors')));

        // An archived copy does not block a fresh import.
        Listing::query()->update(['status' => 'archived']);
        Livewire::test(BulkListingImport::class)->fillForm(['host_id' => $this->host->id, 'file' => $sheet()])->call('import');
        $this->assertSame(2, Listing::query()->count());
    }

    public function test_a_zip_that_no_row_uses_is_pointed_out(): void
    {
        $page = Livewire::test(BulkListingImport::class)
            ->fillForm([
                'host_id' => $this->host->id,
                'file' => $this->csv([$this->row('Cottage whose sheet names no photos', '')]),
                'photos_zip' => $this->zip(['a.jpg' => $this->image(1200)]),
            ])
            ->call('import');

        $this->assertStringContainsString('The photos ZIP was not used', (string) $page->get('summary'));
    }

    public function test_old_files_without_a_photos_column_still_import(): void
    {
        Livewire::test(BulkListingImport::class)
            ->fillForm([
                'host_id' => $this->host->id,
                'file' => $this->csv([$this->row('Old format cottage on the pine slope', '')], BulkListingImport::COLUMNS_WITHOUT_PHOTOS),
            ])
            ->call('import');

        $this->assertSame(1, Listing::query()->count());
    }

    public function test_photos_named_without_a_zip_skip_the_row(): void
    {
        $page = Livewire::test(BulkListingImport::class)
            ->fillForm([
                'host_id' => $this->host->id,
                'file' => $this->csv([$this->row('Cottage that names photos but has no zip', 'a.jpg')]),
            ])
            ->call('import');

        $this->assertSame(0, Listing::query()->count());
        $this->assertStringContainsString('no ZIP was uploaded', implode("\n", $page->get('errors')));
    }

    public function test_a_zip_with_two_files_of_the_same_name_is_refused(): void
    {
        $page = Livewire::test(BulkListingImport::class)
            ->fillForm([
                'host_id' => $this->host->id,
                'file' => $this->csv([$this->row('Cottage in a zip with a clash in it', 'a.jpg')]),
                'photos_zip' => $this->zip(['one/a.jpg' => $this->image(1200), 'two/a.jpg' => $this->image(1200)]),
            ])
            ->call('import');

        $this->assertSame(0, Listing::query()->count());
        $this->assertStringContainsString('more than one file called a.jpg', implode("\n", $page->get('errors')));
    }
}
