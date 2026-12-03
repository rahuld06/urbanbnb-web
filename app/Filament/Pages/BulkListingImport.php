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
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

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
        'instant_book', 'amenities',
    ];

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
            'wifi|kitchen|heating|parking',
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

        if ($header === false || array_map('trim', $header) !== self::COLUMNS) {
            fclose($handle);
            $this->errors[] = 'The header row does not match the template. Download the template and use its columns unchanged.';

            return;
        }

        $created = 0;
        $line = 1;

        while (($row = fgetcsv($handle)) !== false) {
            $line++;

            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue; // blank line
            }

            $values = array_combine(self::COLUMNS, array_pad(array_slice($row, 0, count(self::COLUMNS)), count(self::COLUMNS), null));

            try {
                $this->createListing($values, (int) $state['host_id'], (bool) $state['submit_for_review']);
                $created++;
            } catch (Throwable $e) {
                $this->errors[] = "Line {$line}: ".$e->getMessage();
            }
        }

        fclose($handle);

        $this->summary = $created.' '.str('listing')->plural($created).' imported'
            .($this->errors === [] ? '.' : ', '.count($this->errors).' skipped.');

        Notification::make()
            ->title($this->summary)
            ->status($created > 0 ? 'success' : 'warning')
            ->send();
    }

    private function createListing(array $values, int $hostId, bool $submit): void
    {
        // Older import sheets still use the retired category names.
        if (isset($values['category']) && is_string($values['category'])) {
            $values['category'] = ListingCategory::RENAMED[trim($values['category'])] ?? trim($values['category']);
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
        ])->validate();

        DB::transaction(function () use ($data, $hostId, $submit) {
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
        });
    }
}
