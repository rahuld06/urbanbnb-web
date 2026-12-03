<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Resources\PricingRuleResource\Pages;
use App\Models\Listing;
use App\Models\PricingRule;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PricingRuleResource extends Resource
{
    protected static ?string $model = PricingRule::class;

    protected static ?string $navigationIcon = 'heroicon-o-currency-rupee';

    protected static ?string $navigationGroup = AdminNavigation::PROPERTIES;

    protected static ?string $navigationLabel = 'Pricing rules';

    protected static ?int $navigationSort = 50;

    /** Rules decide what guests pay and hosts earn, so this is super admin only. */
    public static function canViewAny(): bool
    {
        return auth()->user()?->canManageUsers() ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Section::make('What it does')
                ->columns(2)
                ->schema([
                    TextInput::make('name')
                        ->required()->maxLength(120)->columnSpanFull()
                        ->helperText('Guests see this on the price breakdown, so write it for them: "Weekend rate", "Long stay discount".'),

                    Select::make('rule_type')
                        ->label('Trigger')
                        ->required()
                        ->live()
                        ->options([
                            'weekend' => 'Weekend nights (Friday and Saturday)',
                            'season' => 'A date range (season or holiday)',
                            'occupancy' => 'When the city is busy',
                            'last_minute' => 'Booked close to arrival',
                            'early_bird' => 'Booked well in advance',
                            'length_of_stay' => 'Long stays',
                        ]),

                    Select::make('adjustment_type')
                        ->label('Change by')
                        ->required()->live()
                        ->options(['percent' => 'A percentage', 'fixed' => 'A fixed amount'])
                        ->default('percent'),

                    TextInput::make('adjustment_bps')
                        ->label('Percentage')
                        ->numeric()->required()
                        ->suffix('%')
                        ->minValue(-50)->maxValue(100)
                        ->visible(fn (Get $get) => $get('adjustment_type') === 'percent')
                        ->formatStateUsing(fn (?int $state) => $state === null ? null : $state / 100)
                        ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100))
                        ->helperText('Negative for a discount. 20 means +20%, −15 means a 15% discount.'),

                    TextInput::make('adjustment_minor')
                        ->label('Amount per night')
                        ->numeric()->required()->prefix('₹')
                        ->visible(fn (Get $get) => $get('adjustment_type') === 'fixed')
                        ->formatStateUsing(fn (?int $state) => $state === null ? null : $state / 100)
                        ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100))
                        ->helperText('Negative for a discount.'),

                    TextInput::make('conditions.threshold')
                        ->label('City occupancy above')
                        ->numeric()->suffix('%')->minValue(1)->maxValue(100)->default(80)
                        ->visible(fn (Get $get) => $get('rule_type') === 'occupancy')
                        ->helperText('Measured across the next 30 nights in that city.'),

                    TextInput::make('conditions.days')
                        ->label(fn (Get $get) => $get('rule_type') === 'early_bird'
                            ? 'Booked more than this many days ahead'
                            : 'Booked within this many days of arrival')
                        ->numeric()->minValue(1)->maxValue(365)
                        ->visible(fn (Get $get) => in_array($get('rule_type'), ['last_minute', 'early_bird'], true)),

                    TextInput::make('conditions.nights')
                        ->label('Nights or more')
                        ->numeric()->minValue(2)->maxValue(90)->default(7)
                        ->visible(fn (Get $get) => $get('rule_type') === 'length_of_stay'),
                ]),

            Section::make('Where and when')
                ->columns(2)
                ->schema([
                    Select::make('scope')
                        ->required()->live()
                        ->options(['global' => 'Everywhere', 'city' => 'One city', 'listing' => 'One listing'])
                        ->default('global'),

                    Select::make('scope_value')
                        ->label('City')
                        ->options(fn () => Listing::query()->approved()->distinct()
                            ->orderBy('city')->pluck('city', 'city')->all())
                        ->searchable()
                        ->required(fn (Get $get) => $get('scope') === 'city')
                        ->visible(fn (Get $get) => $get('scope') === 'city'),

                    Select::make('listing_id')
                        ->label('Listing')
                        ->relationship('listing', 'title')
                        ->searchable()
                        ->required(fn (Get $get) => $get('scope') === 'listing')
                        ->visible(fn (Get $get) => $get('scope') === 'listing'),

                    DatePicker::make('effective_from')
                        ->helperText(fn (Get $get) => $get('rule_type') === 'season'
                            ? 'For a season this IS the rule: stays starting on or after this date.'
                            : 'Leave empty to start immediately.'),

                    DatePicker::make('effective_until')->after('effective_from'),

                    TextInput::make('priority')
                        ->numeric()->required()->default(100)->minValue(1)->maxValue(999)
                        ->helperText('Lower runs first. Rules stack, so a +20% then a −10% is not the same as the reverse.'),

                    Toggle::make('is_active')->default(true)->label('Active'),

                    Placeholder::make('guardrails')
                        ->label('Guard rails')
                        ->columnSpanFull()
                        ->content('Whatever these rules work out to, the final price is clamped to the global '
                            .'floor and ceiling and cannot stray far from the price the host set. A rule with a '
                            .'typo cannot sell a room for a rupee.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('priority')
            ->columns([
                TextColumn::make('priority')->label('#')->sortable()->alignCenter(),
                TextColumn::make('name')->searchable()
                    ->description(fn (PricingRule $record) => $record->describe()),
                TextColumn::make('rule_type')->label('Trigger')->badge()
                    ->formatStateUsing(fn (string $state) => str($state)->replace('_', ' ')->headline()),
                TextColumn::make('scope')->badge()
                    ->formatStateUsing(fn (string $state, PricingRule $record) => match ($state) {
                        'city' => $record->scope_value,
                        'listing' => $record->listing?->title ?? 'One listing',
                        default => 'Everywhere',
                    })
                    ->color(fn (string $state) => $state === 'global' ? 'warning' : 'gray'),
                TextColumn::make('effective_from')->label('From')->date('j M Y')->placeholder('—'),
                TextColumn::make('effective_until')->label('Until')->date('j M Y')->placeholder('—'),
                IconColumn::make('is_active')->label('On')->boolean(),
            ])
            ->filters([
                SelectFilter::make('rule_type')->options([
                    'weekend' => 'Weekend', 'season' => 'Season', 'occupancy' => 'Occupancy',
                    'last_minute' => 'Last minute', 'early_bird' => 'Early bird',
                    'length_of_stay' => 'Length of stay',
                ]),
                SelectFilter::make('scope')->options([
                    'global' => 'Everywhere', 'city' => 'City', 'listing' => 'Listing',
                ]),
            ])
            ->actions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPricingRules::route('/'),
            'create' => Pages\CreatePricingRule::route('/create'),
            'edit' => Pages\EditPricingRule::route('/{record}/edit'),
        ];
    }
}
