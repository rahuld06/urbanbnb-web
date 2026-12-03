<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Enums\DisputeStatus;
use App\Filament\Resources\DisputeResource\Pages;
use App\Models\Dispute;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Number;

/** Dispute centre: evidence, the money at stake, and the four ways to close a case. */
class DisputeResource extends Resource
{
    protected static ?string $model = Dispute::class;

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationGroup = AdminNavigation::BOOKINGS;

    protected static ?string $navigationLabel = 'Disputes';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function getNavigationBadge(): ?string
    {
        $n = Dispute::query()->whereIn('status', [DisputeStatus::Open, DisputeStatus::UnderReview])->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('60s')
            ->defaultSort('created_at')
            ->modifyQueryUsing(fn ($query) => $query->with(['booking.listing', 'raisedBy', 'escrowTransaction']))
            ->recordUrl(fn (Dispute $record) => Pages\ReviewDispute::getUrl([$record]))
            ->columns([
                TextColumn::make('reference')->label('Case')->searchable()->weight('bold')
                    ->description(fn (Dispute $record) => $record->booking->reference),
                TextColumn::make('raisedBy.name')->label('Raised by')->searchable()
                    ->description(fn (Dispute $record) => str($record->source)->headline()),
                TextColumn::make('booking.listing.title')->label('Stay')->wrap()
                    ->description(fn (Dispute $record) => str($record->reason_code)->headline()),
                TextColumn::make('escrowTransaction.gross_amount_minor')->label('At stake')->alignEnd()
                    ->formatStateUsing(fn (?int $state) => Number::currency(($state ?? 0) / 100, 'INR', 'en_IN')),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (DisputeStatus $state) => str($state->value)->headline())
                    ->color(fn (DisputeStatus $state) => match ($state) {
                        DisputeStatus::Open => 'danger',
                        DisputeStatus::UnderReview => 'warning',
                        DisputeStatus::Withdrawn => 'gray',
                        default => 'success',
                    }),
                TextColumn::make('created_at')->label('Age')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(
                    collect(DisputeStatus::cases())->mapWithKeys(fn ($c) => [$c->value => str($c->value)->headline()])
                ),
            ])
            ->actions([
                Action::make('review')->label('Review')->icon('heroicon-o-eye')
                    ->url(fn (Dispute $record) => Pages\ReviewDispute::getUrl([$record])),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        $inr = fn (?int $state) => Number::currency(($state ?? 0) / 100, 'INR', 'en_IN');

        return $infolist->schema([
            Section::make('What the guest says')->schema([
                TextEntry::make('reason_code')->label('Reason')
                    ->formatStateUsing(fn (string $state) => str($state)->headline())->badge(),
                TextEntry::make('description')->label('')->prose()->columnSpanFull(),
                TextEntry::make('evidence')->label('Evidence files')
                    ->formatStateUsing(fn (?array $state) => $state
                        ? count($state).' '.str('file')->plural(count($state)).' uploaded'
                        : 'No files uploaded')
                    ->helperText('Files are stored privately. Use the download button in the header.')
                    ->columnSpanFull(),
            ]),

            Section::make('The booking')->columns(3)->schema([
                TextEntry::make('booking.reference')->label('Booking'),
                TextEntry::make('booking.listing.title')->label('Stay'),
                TextEntry::make('booking.host.name')->label('Host'),
                TextEntry::make('booking.check_in_date')->label('Check in')->date(),
                TextEntry::make('booking.checked_in_at')->label('Checked in at')->dateTime()->placeholder('Never scanned'),
                TextEntry::make('booking.status')->label('Booking status')->badge()
                    ->formatStateUsing(fn ($state) => str($state->value)->headline()),
            ]),

            Section::make('The money')->columns(3)->schema([
                TextEntry::make('escrowTransaction.reference')->label('Escrow'),
                TextEntry::make('escrowTransaction.status')->label('State')->badge()
                    ->formatStateUsing(fn ($state) => str($state->value)->headline()),
                TextEntry::make('escrowTransaction.gross_amount_minor')->label('Guest paid')->formatStateUsing($inr),
                TextEntry::make('escrowTransaction.host_payout_minor')->label('Host payout (original)')->formatStateUsing($inr),
                TextEntry::make('escrowTransaction.settlement_host_payout_minor')->label('Host payout (after settlement)')
                    ->formatStateUsing($inr)->placeholder('Unchanged'),
                TextEntry::make('escrowTransaction.refunded_amount_minor')->label('Refunded so far')->formatStateUsing($inr),
                TextEntry::make('escrowTransaction.frozen_reason')->label('Why funds are frozen')
                    ->placeholder('Not frozen')->columnSpanFull(),
            ]),

            Section::make('Outcome')->columns(3)->visible(fn (Dispute $record) => ! $record->status->isOpen())->schema([
                TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => str($state->value)->headline()),
                TextEntry::make('refund_amount_minor')->label('Refunded to guest')->formatStateUsing($inr),
                TextEntry::make('resolver.name')->label('Decided by'),
                TextEntry::make('resolved_at')->dateTime(),
                TextEntry::make('resolution_notes')->label('Notes')->prose()->columnSpanFull(),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDisputes::route('/'),
            'view' => Pages\ReviewDispute::route('/{record}'),
        ];
    }
}
