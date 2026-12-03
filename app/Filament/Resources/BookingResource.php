<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Concerns\HasTabShortcuts;
use App\Enums\BookingStatus;
use App\Filament\Resources\BookingResource\Pages;
use App\Models\Booking;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Booking lookup for support.
 *
 * Read-only on purpose. Money moves through the escrow screens, where each
 * action carries a reason and a notification; a second path that quietly
 * changed a booking would make both trails unreliable.
 */
class BookingResource extends Resource
{
    use HasTabShortcuts;

    protected static ?string $model = Booking::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = AdminNavigation::BOOKINGS;

    protected static ?string $navigationLabel = 'All bookings';

    protected static ?int $navigationSort = 10;

    protected static function tabShortcuts(): array
    {
        return [
            'door_checks' => ['label' => 'Check-in / check-out log', 'group' => AdminNavigation::BOOKINGS, 'icon' => 'heroicon-o-qr-code', 'sort' => 20],
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['listing:id,title,city', 'customer:id,name,email', 'host:id,name', 'escrowTransaction']))
            ->columns([
                TextColumn::make('reference')->label('Booking')->searchable()
                    ->description(fn (Booking $record) => $record->created_at->diffForHumans()),
                TextColumn::make('listing.title')->label('Place')->limit(26)->searchable()
                    ->description(fn (Booking $record) => $record->listing?->city),
                TextColumn::make('customer.name')->label('Guest')->searchable()
                    ->description(fn (Booking $record) => $record->customer?->email),
                TextColumn::make('host.name')->label('Host')->searchable()->toggleable(),
                TextColumn::make('check_in_date')->label('Stay')->date('j M')->sortable()
                    ->description(fn (Booking $record) => 'to '.$record->check_out_date->format('j M Y')),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (BookingStatus $state) => str($state->value)->replace('_', ' ')->headline())
                    ->color(fn (BookingStatus $state) => match ($state) {
                        BookingStatus::Completed, BookingStatus::CheckedIn, BookingStatus::Confirmed => 'success',
                        BookingStatus::Cancelled, BookingStatus::Declined, BookingStatus::Expired => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('total_price_minor')->label('Total')
                    ->formatStateUsing(fn (int $state) => '₹'.number_format($state / 100, 2))
                    ->alignEnd()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(BookingStatus::cases())
                        ->mapWithKeys(fn (BookingStatus $case) => [
                            $case->value => str($case->value)->replace('_', ' ')->headline()->toString(),
                        ])->all()),
                Filter::make('upcoming')
                    ->label('Checking in soon')
                    ->query(fn (Builder $query) => $query
                        ->whereBetween('check_in_date', [now(), now()->addDays(7)])
                        ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Requested])),
                Filter::make('money_held')
                    ->label('Money still held')
                    ->query(fn (Builder $query) => $query->whereHas('escrowTransaction',
                        fn (Builder $escrow) => $escrow->whereIn('status', ['held_in_escrow', 'authorized']))),
            ])
            ->actions([
                Action::make('timeline')
                    ->label('Timeline')
                    ->icon('heroicon-o-clock')
                    ->url(fn (Booking $record) => Pages\ViewBooking::getUrl([$record])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBookings::route('/'),
            'view' => Pages\ViewBooking::route('/{record}'),
        ];
    }
}
