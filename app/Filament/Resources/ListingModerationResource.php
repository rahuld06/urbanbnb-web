<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Concerns\HasTabShortcuts;
use App\Enums\ListingStatus;
use App\Filament\Resources\ListingModerationResource\Pages;
use App\Filament\Resources\ListingModerationResource\RelationManagers;
use App\Models\Listing;
use App\Notifications\ListingReviewed;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section as FormSection;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Textarea as FormTextarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Number;

/** Review queue: open a listing, check it, then approve or reject with a reason. */
class ListingModerationResource extends Resource
{
    use HasTabShortcuts;

    protected static ?string $model = Listing::class;

    protected static ?string $slug = 'listing-moderation';

    protected static ?string $navigationIcon = 'heroicon-o-home-modern';

    protected static ?string $navigationGroup = AdminNavigation::PROPERTIES;

    protected static ?string $navigationLabel = 'Pending approvals';

    protected static ?int $navigationSort = 10;

    protected static function tabShortcuts(): array
    {
        return [
            'live' => ['label' => 'Live listings', 'group' => AdminNavigation::PROPERTIES, 'icon' => 'heroicon-o-check-badge', 'sort' => 20],
            'all' => ['label' => 'All listings', 'group' => AdminNavigation::PROPERTIES, 'icon' => 'heroicon-o-queue-list', 'sort' => 30],
        ];
    }

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationBadge(): ?string
    {
        $n = Listing::query()->where('status', ListingStatus::PendingApproval)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['host.hostProfile', 'photos']))
            ->defaultSort('submitted_at', 'desc')
            ->recordUrl(fn (Listing $record) => Pages\ReviewListing::getUrl([$record]))
            ->columns([
                ImageColumn::make('photos.path')->label('Photos')->disk('public')->stacked()->limit(3)->circular(false),
                TextColumn::make('title')->searchable()->wrap()
                    ->description(fn (Listing $record) => str($record->description)->limit(70)),
                TextColumn::make('host.name')->label('Host')
                    ->description(fn (Listing $record) => $record->host->is_identity_verified ? 'KYC verified' : 'KYC incomplete'),
                TextColumn::make('city')->searchable()->description(fn (Listing $record) => $record->locality),
                TextColumn::make('nightly_price_minor')->label('Nightly')
                    ->formatStateUsing(fn (int $state) => Number::currency($state / 100, 'INR', 'en_IN')),
                TextColumn::make('photos_count')->label('Photos')->counts('photos')->alignCenter(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (ListingStatus $state) => match ($state) {
                        ListingStatus::Draft => 'Draft',
                        ListingStatus::PendingApproval => 'Waiting',
                        ListingStatus::Approved => 'Live',
                        ListingStatus::Rejected => 'Sent back',
                        ListingStatus::Archived => 'Archived',
                    })
                    ->color(fn (ListingStatus $state) => match ($state) {
                        ListingStatus::Approved => 'success',
                        ListingStatus::PendingApproval => 'warning',
                        ListingStatus::Rejected => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('submitted_at')->label('Submitted')->since()->sortable()
                    ->placeholder('Never submitted'),
                TextColumn::make('approved_at')->label('Published')->since()->sortable()
                    ->placeholder('—')->toggleable(),
            ])
            ->bulkActions([
                BulkAction::make('approveSelected')
                    ->label('Approve selected')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('Every selected listing goes live immediately.')
                    ->visible(fn () => auth()->user()->canModerate())
                    ->action(function (Collection $records) {
                        $records->each->forceFill([
                            'status' => ListingStatus::Approved,
                            'approved_at' => now(),
                            'moderated_by' => auth()->id(),
                            'rejection_reason' => null,
                        ])->each->save();

                        Notification::make()->title($records->count().' listings published')->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),

                BulkAction::make('rejectSelected')
                    ->label('Send selected back')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->form([
                        Textarea::make('reason')->label('Reason, sent to every selected host')
                            ->required()->minLength(10)->maxLength(500),
                    ])
                    ->visible(fn () => auth()->user()->canModerate())
                    ->action(function (Collection $records, array $data) {
                        $records->each->forceFill([
                            'status' => ListingStatus::Rejected,
                            'rejection_reason' => $data['reason'],
                            'moderated_by' => auth()->id(),
                        ])->each->save();

                        Notification::make()->title($records->count().' listings sent back')->success()->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->filters([
                \Filament\Tables\Filters\SelectFilter::make('city')
                    ->options(fn () => Listing::query()->distinct()->orderBy('city')->pluck('city', 'city')->all())
                    ->searchable(),
                \Filament\Tables\Filters\SelectFilter::make('host_id')
                    ->label('Host')
                    ->relationship('host', 'name')
                    ->searchable(),
            ])
            ->actions([
                Action::make('review')->label('Review')->icon('heroicon-o-eye')
                    ->url(fn (Listing $record) => Pages\ReviewListing::getUrl([$record])),
                \Filament\Tables\Actions\EditAction::make()
                    ->visible(fn () => auth()->user()->canModerate()),
                self::approveAction(),
                self::rejectAction(),
                self::unpublishAction(),
            ]);
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')
            ->label('Approve')
            ->visible(fn (Listing $record) => auth()->user()->canModerate() && $record->status !== ListingStatus::Approved)
            ->color('success')
            ->icon('heroicon-o-check')
            ->requiresConfirmation()
            ->modalHeading('Publish this listing?')
            ->modalDescription('It becomes bookable immediately and appears in search.')
            ->action(function (Listing $record) {
                $record->forceFill([
                    'status' => ListingStatus::Approved,
                    'approved_at' => now(),
                    'moderated_by' => auth()->id(),
                    'rejection_reason' => null,
                ])->save();

                $record->host->notify(new ListingReviewed($record, approved: true));
                \App\Support\Audit::record('listing.approved', $record);

                Notification::make()->title('Listing published')->success()->send();
            });
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label('Reject')
            ->visible(fn (Listing $record) => auth()->user()->canModerate() && $record->status !== ListingStatus::Rejected)
            ->color('danger')
            ->icon('heroicon-o-x-mark')
            ->form([
                Textarea::make('reason')
                    ->label('What does the host need to change?')
                    ->helperText('The host sees this word for word on their listing page.')
                    ->required()
                    ->minLength(10)
                    ->maxLength(500),
            ])
            ->action(function (Listing $record, array $data) {
                $record->forceFill([
                    'status' => ListingStatus::Rejected,
                    'rejection_reason' => $data['reason'],
                    'moderated_by' => auth()->id(),
                ])->save();

                $record->host->notify(new ListingReviewed($record, approved: false, reason: $data['reason']));
                \App\Support\Audit::record('listing.rejected', $record, reason: $data['reason']);

                Notification::make()->title('Sent back to the host')->success()->send();
            });
    }

    /**
     * Takes a live listing off the site. Existing bookings are untouched: a
     * guest who has already paid keeps their stay, and the host keeps the
     * payout. Only new bookings are prevented.
     */
    public static function unpublishAction(): Action
    {
        return Action::make('unpublish')
            ->label('Unpublish')
            ->icon('heroicon-o-eye-slash')
            ->color('warning')
            ->visible(fn (Listing $record) => auth()->user()->canModerate()
                && $record->status === ListingStatus::Approved)
            ->form([
                Textarea::make('reason')
                    ->label('Why is it coming down?')
                    ->helperText('The host reads this. Existing bookings are not affected.')
                    ->required()->minLength(10)->maxLength(500),
            ])
            ->requiresConfirmation()
            ->modalHeading('Take this listing off the site?')
            ->modalDescription('It stops appearing in search immediately. Bookings already made still stand.')
            ->action(function (Listing $record, array $data) {
                $record->forceFill([
                    'status' => ListingStatus::Rejected,
                    'rejection_reason' => $data['reason'],
                    'moderated_by' => auth()->id(),
                ])->save();

                $record->host->notify(new ListingReviewed($record, approved: false, reason: $data['reason']));
                \App\Support\Audit::record('listing.unpublished', $record, reason: $data['reason']);

                Notification::make()->title('Listing unpublished')->success()->send();
            });
    }

    /**
     * Admin edit. Deliberately does not include status: publishing, rejecting
     * and unpublishing stay as actions, so every status change carries a reason
     * and an email to the host.
     *
     * Price changes never affect existing bookings, because each booking
     * snapshots its own rates at checkout.
     */
    public static function form(Form $form): Form
    {
        $rupees = fn (TextInput $field) => $field
            ->numeric()
            ->prefix('₹')
            ->formatStateUsing(fn (?int $state) => $state === null ? null : $state / 100)
            ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100));

        return $form->schema([
            FormSection::make('About the place')->columns(2)->schema([
                TextInput::make('title')->required()->minLength(10)->maxLength(160)->columnSpanFull(),
                FormTextarea::make('description')->required()->minLength(40)->maxLength(5000)->rows(5)->columnSpanFull(),
                Select::make('category')
                    ->options(fn () => \App\Enums\ListingCategory::options())
                    ->required(),
                Placeholder::make('host_name')
                    ->label('Host')
                    ->content(fn (?Listing $record) => $record?->host?->name ?? '—')
                    ->helperText('Moving a listing to another host changes who gets paid, so it is not editable here.'),
            ]),

            FormSection::make('Where it is')->columns(3)->schema([
                TextInput::make('address_line1')->label('Address')->required()->columnSpan(2),
                TextInput::make('address_line2')->label('Flat or floor'),
                TextInput::make('locality')->label('Area'),
                TextInput::make('city')->required(),
                TextInput::make('state'),
                TextInput::make('postal_code')->label('PIN'),
                TextInput::make('latitude')->numeric()->required()->minValue(-90)->maxValue(90),
                TextInput::make('longitude')->numeric()->required()->minValue(-180)->maxValue(180),
            ]),

            FormSection::make('Space and amenities')->columns(4)->schema([
                TextInput::make('max_guests')->label('Guests')->numeric()->required()->minValue(1)->maxValue(50),
                TextInput::make('bedrooms')->numeric()->minValue(0)->maxValue(50),
                TextInput::make('beds')->numeric()->minValue(1)->maxValue(100),
                TextInput::make('bathrooms')->numeric()->step(0.5)->minValue(0.5)->maxValue(50),
                CheckboxList::make('amenities')
                    ->options(fn () => config('listings.amenities'))
                    ->columns(4)
                    ->columnSpanFull(),
            ]),

            FormSection::make('Price and rules')
                ->description('Existing bookings keep the rates they were made with.')
                ->columns(3)
                ->schema([
                    $rupees(TextInput::make('nightly_price_minor')->label('Per night')->required()),
                    $rupees(TextInput::make('cleaning_fee_minor')->label('Cleaning fee')),
                    $rupees(TextInput::make('security_deposit_minor')->label('Deposit')),
                    TimePicker::make('check_in_time')->label('Check in')->seconds(false),
                    TimePicker::make('check_out_time')->label('Check out')->seconds(false),
                    Toggle::make('instant_book')->label('Books instantly')
                        ->helperText('Off: the host has '.\App\Support\Settings::get('host_response_window_hours').' hours to accept each request.'),
                    TextInput::make('min_nights')->numeric()->minValue(1)->maxValue(365),
                    TextInput::make('max_nights')->numeric()->minValue(1)->maxValue(365),
                    TextInput::make('base_guests')->label('Guests included in the price')
                        ->helperText('Empty = no extra-guest charge.')
                        ->numeric()->minValue(1)->maxValue(50),
                    $rupees(TextInput::make('extra_guest_fee_minor')->label('Per extra guest, per night')),
                    Select::make('cancellation_policy')->label('Cancellation policy')
                        ->options(fn () => collect(\App\Services\Cancellation\CancellationTiers::all())->map(fn ($p) => $p['label']))
                        ->helperText('Applies to new bookings only.')
                        ->required(),
                ]),

            FormSection::make('House rules')
                ->description('What guests agree to when they book.')
                ->columns(3)
                ->schema([
                    Toggle::make('pets_allowed')->label('Pets allowed'),
                    Toggle::make('smoking_allowed')->label('Smoking allowed'),
                    Toggle::make('parties_allowed')->label('Parties or events allowed'),
                    TimePicker::make('quiet_hours_start')->label('Quiet hours from')->seconds(false),
                    TimePicker::make('quiet_hours_end')->label('Quiet hours until')->seconds(false),
                    FormTextarea::make('house_rules')->label('Other rules')->rows(4)->maxLength(2000)->columnSpanFull(),
                    FormTextarea::make('guidebook')->label('Guidebook (private)')->rows(5)->maxLength(3000)->columnSpanFull()
                        ->helperText('Wi-Fi, door code, parking. Sent to the guest only after the booking is confirmed.'),
                ]),
        ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        $inr = fn (?int $state) => $state === null ? '—' : Number::currency($state / 100, 'INR', 'en_IN');

        return $infolist->schema([
            Section::make('Photos')
                ->description(fn (Listing $record) => $record->photos->count().' uploaded')
                ->schema([
                    ImageEntry::make('photos.path')->label('')->disk('public')->height(160)->columnSpanFull()
                        ->visible(fn (Listing $record) => $record->photos->isNotEmpty()),
                    TextEntry::make('photos_missing')->label('')->columnSpanFull()
                        ->state('No photos uploaded. Guests cannot judge the place, so this is a fair reason to send it back.')
                        ->color('danger')
                        ->visible(fn (Listing $record) => $record->photos->isEmpty()),
                ]),

            Section::make('The place')->columns(2)->schema([
                TextEntry::make('title')->weight('bold')->columnSpanFull(),
                TextEntry::make('description')->columnSpanFull()->prose(),
                TextEntry::make('category')->formatStateUsing(fn ($state) => $state->label()),
                TextEntry::make('max_guests')->label('Sleeps'),
                TextEntry::make('bedrooms'),
                TextEntry::make('bathrooms'),
                TextEntry::make('amenities')->badge()
                    ->formatStateUsing(fn ($state) => str($state)->headline())
                    ->placeholder('None listed')->columnSpanFull(),
            ]),

            Section::make('Location')->columns(2)->schema([
                TextEntry::make('address_line1')->label('Address')
                    ->formatStateUsing(fn (Listing $record) => $record->fullAddress())->columnSpanFull(),
                TextEntry::make('latitude')->label('Map')
                    ->formatStateUsing(fn (Listing $record) => 'Open in Google Maps')
                    ->url(fn (Listing $record) => $record->directionsUrl(true))
                    ->openUrlInNewTab()
                    ->color('primary'),
                TextEntry::make('timezone'),
            ]),

            Section::make('Price and rules')->columns(3)->schema([
                TextEntry::make('nightly_price_minor')->label('Per night')->formatStateUsing($inr),
                TextEntry::make('cleaning_fee_minor')->label('Cleaning')->formatStateUsing($inr),
                TextEntry::make('security_deposit_minor')->label('Deposit')->formatStateUsing($inr),
                TextEntry::make('check_in_time')->label('Check-in'),
                TextEntry::make('check_out_time')->label('Check-out'),
                TextEntry::make('instant_book')->label('Instant book')
                    ->formatStateUsing(fn (bool $state) => $state ? 'Yes' : 'No, host approves each request'),
                TextEntry::make('extra_guest_fee_minor')->label('Extra guests')
                    ->formatStateUsing(fn ($state, Listing $record) => ($record->base_guests && $state > 0)
                        ? $inr($state).' per guest per night above '.$record->base_guests
                        : 'No extra-guest charge'),
                TextEntry::make('cancellation_policy')->label('Cancellation')
                    ->formatStateUsing(fn ($state) => \App\Services\Cancellation\CancellationTiers::find($state)['label'])
                    ->helperText(fn (Listing $record) => \App\Services\Cancellation\CancellationTiers::find($record->cancellation_policy)['summary']),
                TextEntry::make('min_nights')->label('Stay length')
                    ->formatStateUsing(fn ($state, Listing $record) => 'Min '.($record->min_nights ?? 1)
                        .($record->max_nights ? ', max '.$record->max_nights : '').' nights'),
            ]),

            Section::make('House rules guests agree to')->columns(4)->schema([
                TextEntry::make('pets_allowed')->label('Pets')->formatStateUsing(fn ($state) => $state ? 'Allowed' : 'Not allowed'),
                TextEntry::make('smoking_allowed')->label('Smoking')->formatStateUsing(fn ($state) => $state ? 'Allowed' : 'Not allowed'),
                TextEntry::make('parties_allowed')->label('Parties')->formatStateUsing(fn ($state) => $state ? 'Allowed' : 'Not allowed'),
                TextEntry::make('quiet_hours_start')->label('Quiet hours')
                    ->formatStateUsing(fn ($state, Listing $record) => $record->quiet_hours_start && $record->quiet_hours_end
                        ? substr((string) $record->quiet_hours_start, 0, 5).'–'.substr((string) $record->quiet_hours_end, 0, 5)
                        : '—')
                    ->placeholder('—'),
                TextEntry::make('house_rules')->label('Other rules')->placeholder('None written')->columnSpanFull(),
                TextEntry::make('guidebook')->label('Guidebook (sent after confirmation)')->placeholder('None written')->columnSpanFull(),
            ]),

            Section::make('Rooms booked separately')
                ->description('If any are active, guests choose a room instead of booking the whole place.')
                ->visible(fn (Listing $record) => $record->units()->exists())
                ->schema([
                    \Filament\Infolists\Components\RepeatableEntry::make('units')->label('')->columns(5)->schema([
                        TextEntry::make('name')->weight('bold'),
                        TextEntry::make('max_guests')->label('Sleeps'),
                        TextEntry::make('bedrooms')->label('Bedrooms'),
                        TextEntry::make('nightly_price_minor')->label('Per night')
                            ->formatStateUsing(fn ($state) => $state ? $inr((int) $state) : 'Listing price'),
                        TextEntry::make('is_active')->label('Bookable')->badge()
                            ->formatStateUsing(fn ($state) => $state ? 'Yes' : 'Hidden')
                            ->color(fn ($state) => $state ? 'success' : 'gray'),
                    ]),
                ]),

            Section::make('Host')->columns(3)->schema([
                TextEntry::make('host.name')->label('Name'),
                TextEntry::make('host.email')->label('Email')->copyable(),
                TextEntry::make('host.hostProfile.status')->label('Host status')->badge()
                    ->formatStateUsing(fn ($state) => str($state->value)->headline()),
                TextEntry::make('host.is_identity_verified')->label('Identity')
                    ->formatStateUsing(fn (bool $state) => $state ? 'Verified' : 'Not verified')
                    ->color(fn (bool $state) => $state ? 'success' : 'danger'),
                TextEntry::make('host.hostProfile.is_bank_mandate_verified')->label('Payout account')
                    ->formatStateUsing(fn (?bool $state) => $state ? 'Verified' : 'Not verified')
                    ->color(fn (?bool $state) => $state ? 'success' : 'danger'),
                TextEntry::make('host.hostProfile.gstin')->label('GSTIN')->placeholder('Not provided'),
            ]),
        ]);
    }

    /*
    | ListingPolicy exists for the host-facing side: it lets a host edit only
    | their own listing, and only while it is a draft or has been sent back.
    | Filament would otherwise apply that policy to staff, who never own the
    | listing, and silently hide every action.
    |
    | Admin permissions come from the admin role instead.
    */
    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function canView(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return auth()->user()?->canModerate() ?? false;
    }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        // Listings are unpublished, never deleted: bookings reference them.
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getRelations(): array
    {
        return [RelationManagers\PhotosRelationManager::class, RelationManagers\UnitsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPendingListings::route('/'),
            'view' => Pages\ReviewListing::route('/{record}'),
            'edit' => Pages\EditListing::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
