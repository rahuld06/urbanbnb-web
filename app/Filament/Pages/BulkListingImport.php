<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\AdminNavigation;
use App\Enums\HostStatus;
use App\Enums\ListingCategory;
use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use ZipArchive;

/**
 * Bulk import of listings from a CSV, for onboarding a property manager with
 * many places at once. Rows are validated one by one: good rows are created,
 * bad rows are reported with the line number and left out.
 */
class BulkListingImport extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?string $navigationGroup = AdminNavigation::PROPERTIES;

    protected static ?string $navigationLabel = 'Bulk import listings';

    protected static ?int $navigationSort = 60;

    protected static string $view = 'filament.pages.bulk-listing-import';

    public ?array $data = [];

    /** @var list<string> */
    public array $errors = [];

    public ?string $summary = null;

    /** The header row the file must have, in this order. */
    public const COLUMNS = [
        'title', 'description', 'category', 'address_line1', 'locality', 'city', 'state',
        'postal_code', 'latitude', 'longitude', 'max_guests', 'bedrooms', 'beds', 'bathrooms',
        'nightly_price_rupees', 'cleaning_fee_rupees', 'min_nights', 'max_nights',
        'instant_book', 'amenities', 'photos',
    ];

    /** Files older than the photos column: the same without it, still accepted. */
    public const COLUMNS_WITHOUT_PHOTOS = [
        'title', 'description', 'category', 'address_line1', 'locality', 'city', 'state',
        'postal_code', 'latitude', 'longitude', 'max_guests', 'bedrooms', 'beds', 'bathrooms',
        'nightly_price_rupees', 'cleaning_fee_rupees', 'min_nights', 'max_nights',
        'instant_book', 'amenities',
    ];

    /** Same rules as a host's own photo upload. */
    public const PHOTO_MAX_BYTES = 10 * 1024 * 1024;

    public const PHOTO_MIN_WIDTH = 1024;

    public const PHOTOS_PER_LISTING = 30;

    private const PHOTO_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    /** @var array<string, int> lower-case file name => index in the ZIP */
    private array $zipIndex = [];

    /** @var array<string, int|null> lower-case name without extension => index; null when two files share it */
    private array $zipStems = [];

    private ?ZipArchive $zip = null;

    private ?string $zipCopy = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->canModerate() ?? false;
    }

    public function mount(): void
    {
        $this->form->fill(['submit_for_review' => true]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('Who owns these places')
                    ->schema([
                        Select::make('host_id')
                            ->label('Host')
                            ->options(fn () => User::query()
                                ->whereHas('hostProfile', fn ($query) => $query->where('status', HostStatus::Approved))
                                ->orderBy('name')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->required()
                            ->helperText('Only approved hosts appear here. Every imported listing belongs to them.'),
                        Toggle::make('submit_for_review')
                            ->label('Send straight to the approval queue')
                            ->helperText('Off: saved as drafts for the host to finish and submit themselves.'),
                    ]),

                Section::make('The file')
                    ->description('CSV with a header row. Download the template below to get the columns right.')
                    ->schema([
                        FileUpload::make('file')
                            ->label('CSV file')
                            ->acceptedFileTypes(['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'])
                            ->storeFiles(false)
                            ->required(),
                        FileUpload::make('photos_zip')
                            ->label('Photos (ZIP, optional)')
                            ->helperText('One ZIP with every photo, up to 100 MB. In the CSV\'s photos column, list each '
                                .'listing\'s file names separated by | (e.g. pine-1.jpg|pine-2.jpg; the .jpg ending may be left off). The first is the cover. '
                                .'JPG, PNG or WEBP, at least 1024 px wide, 10 MB each at most.')
                            ->acceptedFileTypes(['application/zip', 'application/x-zip-compressed', 'application/x-zip', 'multipart/x-zip'])
                            ->maxSize(102400)
                            ->storeFiles(false),
                    ]),
            ]);
    }

    /** Streams a ready-to-fill template with one example row. */
    public function downloadTemplate()
    {
        $example = [
            'Pine Hollow Cottage with valley view',
            'A two-bedroom stone cottage on the pine slope, with a living room looking down the valley.',
            'cabin', 'Pine Hollow, Dhankheti Road', 'Laitumkhrah', 'Shillong', 'Meghalaya', '793003',
            '25.5744', '91.8930', '5', '2', '3', '2', '5200', '1200', '1', '30', 'no',
            'wifi|kitchen|heating|parking', 'pine-1.jpg|pine-2.jpg|pine-3.jpg',
        ];

        return response()->streamDownload(function () use ($example) {
            $out = fopen('php://output', 'wb');
            fputcsv($out, self::COLUMNS);
            fputcsv($out, $example);
            fclose($out);
        }, 'urbanbnb-listing-import-template.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(): void
    {
        $state = $this->form->getState();
        $this->errors = [];
        $this->summary = null;

        $handle = fopen($state['file']->getRealPath(), 'rb');
        $header = fgetcsv($handle);

        $header = $header === false ? false : array_map(fn ($h) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)), $header);
        $columns = match ($header) {
            self::COLUMNS => self::COLUMNS,
            self::COLUMNS_WITHOUT_PHOTOS => self::COLUMNS_WITHOUT_PHOTOS,
            default => null,
        };

        if ($columns === null) {
            fclose($handle);
            $this->errors[] = 'The header row does not match the template. Download the template and use its columns unchanged.';

            return;
        }

        if (! empty($state['photos_zip']) && ($error = $this->openZip($state['photos_zip']->getRealPath())) !== null) {
            fclose($handle);
            $this->errors[] = $error;

            return;
        }

        $created = 0;
        $line = 1;
        $photosNamed = false;

        while (($row = fgetcsv($handle)) !== false) {
            $line++;

            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue; // blank line
            }

            $values = array_combine($columns, array_pad(array_slice($row, 0, count($columns)), count($columns), null));
            $photosNamed = $photosNamed || trim((string) ($values['photos'] ?? '')) !== '';

            try {
                $this->createListing($values, (int) $state['host_id'], (bool) $state['submit_for_review']);
                $created++;
            } catch (Throwable $e) {
                $this->errors[] = "Line {$line}: ".$e->getMessage();
            }
        }

        fclose($handle);
        $zipUnused = $this->zip !== null && ! $photosNamed;
        $this->zip?->close();
        $this->zip = null;
        $this->zipIndex = [];
        $this->zipStems = [];
        if ($this->zipCopy !== null) {
            @unlink($this->zipCopy);
            $this->zipCopy = null;
        }

        $this->summary = $created.' '.str('listing')->plural($created).' imported'
            .($this->errors === [] ? '.' : ', '.count($this->errors).' skipped.')
            .($zipUnused ? ' The photos ZIP was not used: no row lists photo names in the photos column.' : '');

        Notification::make()
            ->title($this->summary)
            ->status($created > 0 ? 'success' : 'warning')
            ->send();
    }

    private function createListing(array $values, int $hostId, bool $submit): void
    {
        // Accept the category as people write it ("Cabins & cottages", "Homestay"),
        // and old sheets' retired names.
        if (isset($values['category']) && is_string($values['category'])) {
            $values['category'] = ListingCategory::fromImport($values['category'])?->value ?? trim($values['category']);
        }

        $data = Validator::make($values, [
            'title' => ['required', 'string', 'min:10', 'max:160'],
            'description' => ['required', 'string', 'min:40', 'max:5000'],
            'category' => ['required', 'string', 'in:'.implode(',', array_column(ListingCategory::cases(), 'value'))],
            'address_line1' => ['required', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'max_guests' => ['required', 'integer', 'min:1', 'max:50'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:50'],
            'beds' => ['nullable', 'integer', 'min:1', 'max:100'],
            'bathrooms' => ['nullable', 'numeric', 'min:0.5', 'max:50'],
            'nightly_price_rupees' => ['required', 'numeric', 'min:100', 'max:1000000'],
            'cleaning_fee_rupees' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'min_nights' => ['nullable', 'integer', 'min:1', 'max:365'],
            'max_nights' => ['nullable', 'integer', 'min:1', 'max:365'],
            'instant_book' => ['nullable', 'string'],
            'amenities' => ['nullable', 'string'],
        ], [
            'category.in' => '"'.$values['category'].'" is not a category. Use one of: '
                .implode(', ', array_column(ListingCategory::cases(), 'value')).'.',
        ])->validate();

        // Importing the same sheet twice must not make a second copy.
        $same = Listing::query()->where('host_id', $hostId)
            ->where('status', '!=', ListingStatus::Archived)
            ->whereRaw('LOWER(TRIM(title)) = ?', [mb_strtolower(trim($data['title']))])
            ->exists();
        if ($same) {
            throw ValidationException::withMessages(['title' => 'This host already has a listing called "'
                .trim($data['title']).'". Skipped so it is not added twice; edit the existing one instead.']);
        }

        // Every photo is checked before anything is saved, so a bad photo
        // skips the whole row instead of leaving a half-made listing.
        $photos = $this->photosFor((string) ($values['photos'] ?? ''));
        $stored = [];

        try {
            DB::transaction(function () use ($data, $hostId, $submit, $photos, &$stored) {
                $listing = new Listing([
                    'title' => $data['title'],
                    'description' => $data['description'],
                    'category' => $data['category'],
                    'address_line1' => $data['address_line1'],
                    'locality' => $data['locality'] ?: null,
                    'city' => $data['city'],
                    'state' => $data['state'] ?: null,
                    'country_code' => 'IN',
                    'postal_code' => $data['postal_code'] ?: null,
                    'latitude' => (float) $data['latitude'],
                    'longitude' => (float) $data['longitude'],
                    'timezone' => 'Asia/Kolkata',
                    'max_guests' => (int) $data['max_guests'],
                    'bedrooms' => (int) ($data['bedrooms'] ?: 1),
                    'beds' => (int) ($data['beds'] ?: 1),
                    'bathrooms' => (float) ($data['bathrooms'] ?: 1),
                    'amenities' => collect(explode('|', (string) $data['amenities']))
                        ->map(fn ($a) => trim($a))->filter()
                        ->intersect(array_keys(config('listings.amenities')))->values()->all(),
                    'currency' => 'INR',
                    'nightly_price_minor' => (int) round(((float) $data['nightly_price_rupees']) * 100),
                    'cleaning_fee_minor' => (int) round(((float) ($data['cleaning_fee_rupees'] ?: 0)) * 100),
                    'min_nights' => (int) ($data['min_nights'] ?: 1),
                    'max_nights' => (int) ($data['max_nights'] ?: 30),
                    'instant_book' => in_array(strtolower(trim((string) $data['instant_book'])), ['1', 'yes', 'true'], true),
                ]);

                $listing->slug = Str::slug($data['title']).'-'.Str::lower(Str::random(6));
                $listing->host_id = $hostId;
                $listing->status = $submit ? ListingStatus::PendingApproval : ListingStatus::Draft;
                $listing->submitted_at = $submit ? now() : null;
                $listing->save();

                foreach ($photos as $position => [$zipIndex, $ext]) {
                    $path = "listings/{$listing->public_id}/".Str::uuid().'.'.$ext;
                    Storage::disk('public')->put($path, (string) $this->zip->getFromIndex($zipIndex));
                    $stored[] = $path;
                    $listing->photos()->create(['path' => $path, 'position' => $position + 1]);
                }
            });
        } catch (Throwable $e) {
            Storage::disk('public')->delete($stored);

            throw $e;
        }
    }

    /** @return string|null why the ZIP cannot be used */
    private function openZip(string $path): ?string
    {
        // Opened from a short temporary copy: the upload's own path can be too
        // long for the ZIP library on some systems (Windows' 260-character limit).
        $this->zipCopy = (string) tempnam(sys_get_temp_dir(), 'bulkzip');
        copy($path, $this->zipCopy);

        $zip = new ZipArchive();
        if ($zip->open($this->zipCopy, ZipArchive::RDONLY) !== true) {
            @unlink($this->zipCopy);
            $this->zipCopy = null;

            return 'The photos file is not a ZIP that can be opened.';
        }

        $index = [];
        $dupes = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (str_ends_with($name, '/') || str_contains($name, '__MACOSX/') || str_starts_with(basename($name), '.')) {
                continue;
            }
            $key = strtolower(basename($name));
            isset($index[$key]) ? $dupes[] = basename($name) : $index[$key] = $i;
        }

        if ($dupes !== []) {
            $zip->close();
            @unlink($this->zipCopy);
            $this->zipCopy = null;

            return 'The ZIP has more than one file called '.implode(', ', array_unique($dupes)).'. Give each photo its own name.';
        }

        $this->zip = $zip;
        $this->zipIndex = $index;
        // Lets the sheet say "pine-1" for pine-1.jpg, as spreadsheets often do.
        foreach ($index as $key => $i) {
            $stem = pathinfo($key, PATHINFO_FILENAME);
            $this->zipStems[$stem] = array_key_exists($stem, $this->zipStems) ? null : $i;
        }

        return null;
    }

    /**
     * The row's photos, read from the ZIP and checked.
     *
     * Only the ZIP position is kept, not the bytes, so a listing with many
     * large photos never holds them all in memory at once.
     *
     * @return list<array{0: int, 1: string}> [index in the ZIP, extension], cover first
     */
    private function photosFor(string $cell): array
    {
        $names = collect(explode('|', $cell))->map(fn ($n) => trim($n))->filter()->values();

        if ($names->isEmpty()) {
            return [];
        }
        if ($this->zip === null) {
            throw ValidationException::withMessages(['photos' => 'Photos are listed but no ZIP was uploaded.']);
        }
        if ($names->count() > self::PHOTOS_PER_LISTING) {
            throw ValidationException::withMessages(['photos' => 'At most '.self::PHOTOS_PER_LISTING.' photos per listing.']);
        }

        return $names->map(function (string $name) {
            $key = strtolower(basename($name));
            $i = $this->zipIndex[$key] ?? $this->zipStems[$key] ?? null;
            if ($i === null) {
                throw ValidationException::withMessages(['photos' => array_key_exists($key, $this->zipStems)
                    ? "The ZIP has more than one file called {$name} (with different endings). Write the full name, e.g. {$name}.jpg."
                    : "{$name} is not in the ZIP."]);
            }
            // Size from the ZIP's own index, before anything is unpacked.
            if (($this->zip->statIndex($i)['size'] ?? PHP_INT_MAX) > self::PHOTO_MAX_BYTES) {
                throw ValidationException::withMessages(['photos' => "{$name} is over 10 MB."]);
            }

            $bytes = (string) $this->zip->getFromIndex($i);
            $info = @getimagesizefromstring($bytes);
            unset($bytes);
            $ext = $info ? (self::PHOTO_TYPES[$info[2]] ?? null) : null;

            if ($ext === null) {
                throw ValidationException::withMessages(['photos' => "{$name} is not a JPG, PNG or WEBP photo."]);
            }
            if ($info[0] < self::PHOTO_MIN_WIDTH) {
                throw ValidationException::withMessages(['photos' => "{$name} is {$info[0]} px wide; photos need at least ".self::PHOTO_MIN_WIDTH.' px.']);
            }

            return [$i, $ext];
        })->all();
    }
}
