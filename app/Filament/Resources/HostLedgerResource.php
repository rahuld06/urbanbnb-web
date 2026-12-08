<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Enums\HostStatus;
use App\Filament\AdminNavigation;
use App\Filament\Resources\HostLedgerResource\Pages;
use App\Models\HostProfile;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;

/**
 * One row per host: bookings, money and properties at a glance. Read-only.
 * Totals come from escrow transactions (what guests actually paid) and are
 * worked out in the database; the period filter narrows them by payment date.
 */
class HostLedgerResource extends Resource
{
    protected static ?string $model = HostProfile::class;

    protected static ?string $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $navigationGroup = AdminNavigation::FINANCE;

    protected static ?string $navigationLabel = 'Host ledger';

    protected static ?string $modelLabel = 'host ledger row';

    protected static ?string $pluralModelLabel = 'Host ledger';

    protected static ?string $slug = 'host-ledger';

    protected static ?int $navigationSort = 15;

    /** Money for every host: super admins and finance only, like the Finance Desk. */
    public static function canViewAny(): bool
    {
        return auth()->user()?->canManageUsers() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user')
            ->whereHas('user', fn ($q) => $q->whereNull('users.deleted_at'));
    }

    public static function table(Table $table): Table
    {
        $rupees = fn ($state) => Number::currency(((int) $state) / 100, 'INR', 'en_IN');

        return $table
            ->defaultSort('gross_minor', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Host')->searchable()
                    ->description(fn (HostProfile $r) => $r->legal_name ?: $r->user?->email)
                    ->url(fn (HostProfile $r) => HostProfileResource::getUrl('view', ['record' => $r]))->color('primary'),
                TextColumn::make('status')->label('Host status')->badge()
                    ->formatStateUsing(fn ($state) => str($state->value)->headline()),
                TextColumn::make('activity')->label('Active')->badge()
                    ->state(fn (HostProfile $r) => $r->status === HostStatus::Approved && $r->user?->is_active && $r->live_listings > 0
                        ? 'Active' : 'Inactive')
                    ->color(fn (string $state) => $state === 'Active' ? 'success' : 'gray'),
                TextColumn::make('properties')->label('Properties')->alignEnd()->sortable()
                    ->description(fn (HostProfile $r) => $r->live_listings.' live'),
                TextColumn::make('rooms')->label('Rooms')->alignEnd()->sortable(),
                TextColumn::make('bookings')->label('Bookings')->alignEnd()->sortable(),
                TextColumn::make('gross_minor')->label('Gross revenue')->alignEnd()->sortable()->formatStateUsing($rupees),
                TextColumn::make('commission_minor')->label('Commission and fees')->alignEnd()->sortable()->formatStateUsing($rupees),
                TextColumn::make('commission_gst_minor')->label('GST on commission')->alignEnd()->sortable()->formatStateUsing($rupees),
                TextColumn::make('released_minor')->label('Payouts released')->alignEnd()->sortable()->formatStateUsing($rupees),
                TextColumn::make('held_minor')->label('Held in escrow')->alignEnd()->sortable()->formatStateUsing($rupees)
                    ->color(fn ($state) => (int) $state > 0 ? 'warning' : null),
            ])
            ->filters([
                Filter::make('period')
                    ->form([
                        DatePicker::make('from')->label('Paid from'),
                        DatePicker::make('until')->label('Paid until'),
                    ])
                    // Applied inside the totals (see Pages\ListHostLedger); the host list itself is not narrowed.
                    ->query(fn (Builder $query) => $query)
                    ->indicateUsing(fn (array $data) => array_values(array_filter([
                        filled($data['from'] ?? null) ? 'From '.$data['from'] : null,
                        filled($data['until'] ?? null) ? 'Until '.$data['until'] : null,
                    ]))),
                SelectFilter::make('status')->label('Host status')
                    ->options(collect(HostStatus::cases())->mapWithKeys(fn ($s) => [$s->value => str($s->value)->headline()->toString()])),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListHostLedger::route('/'),
        ];
    }
}
