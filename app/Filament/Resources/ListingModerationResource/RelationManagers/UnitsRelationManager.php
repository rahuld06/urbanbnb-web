<?php

declare(strict_types=1);

namespace App\Filament\Resources\ListingModerationResource\RelationManagers;

use App\Models\ListingUnit;
use App\Support\Audit;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Number;

/**
 * Rooms a host lets separately. Admins can correct details or hide a room;
 * hosts add rooms themselves on the website. Rooms are never deleted here,
 * because past bookings point at them.
 */
class UnitsRelationManager extends RelationManager
{
    protected static string $relationship = 'units';

    protected static ?string $title = 'Rooms';

    public function isReadOnly(): bool
    {
        return ! (auth()->user()?->canModerate() ?? false);
    }

    public function form(Form $form): Form
    {
        return $form->columns(3)->schema([
            TextInput::make('name')->required()->maxLength(120)->columnSpan(2),
            Toggle::make('is_active')->label('Bookable'),
            Textarea::make('description')->maxLength(500)->rows(2)->columnSpanFull(),
            TextInput::make('max_guests')->label('Sleeps')->numeric()->required()->minValue(1)->maxValue(20),
            TextInput::make('bedrooms')->numeric()->required()->minValue(0)->maxValue(10),
            TextInput::make('beds')->numeric()->required()->minValue(1)->maxValue(20),
            TextInput::make('nightly_price_minor')->label('Per night')
                ->helperText('Empty = the listing\'s nightly price.')
                ->numeric()->prefix('₹')->minValue(0)
                ->formatStateUsing(fn (?int $state) => $state === null ? null : $state / 100)
                ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round(((float) $state) * 100)),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->weight('bold')->description(fn (ListingUnit $r) => $r->description),
                TextColumn::make('max_guests')->label('Sleeps')->alignCenter(),
                TextColumn::make('bedrooms')->alignCenter(),
                TextColumn::make('beds')->alignCenter(),
                TextColumn::make('nightly_price_minor')->label('Per night')->alignEnd()
                    ->formatStateUsing(fn (?int $state) => $state ? Number::currency($state / 100, 'INR', 'en_IN') : null)
                    ->placeholder('Listing price'),
                IconColumn::make('is_active')->label('Bookable')->boolean(),
            ])
            ->actions([
                EditAction::make()->after(fn (ListingUnit $record) => Audit::record('listing_unit.edited', $record,
                    label: $record->listing->title.' · '.$record->name)),
            ]);
    }
}
