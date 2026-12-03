<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Enums\InvoiceType;
use App\Filament\Resources\InvoiceResource\Pages;
use App\Models\Invoice;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Number;

/** Every document issued, in one register. Read-only by design. */
class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationGroup = AdminNavigation::FINANCE;

    protected static ?string $navigationLabel = 'Invoices & GST';

    protected static ?int $navigationSort = 40;

    protected static ?string $recordTitleAttribute = 'number';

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
            ->defaultSort('issued_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'booking']))
            ->columns([
                TextColumn::make('number')->label('Number')->searchable()->copyable()->weight('bold'),
                TextColumn::make('type')->badge()
                    ->formatStateUsing(fn (InvoiceType $state) => $state->label())
                    ->color(fn (InvoiceType $state) => match ($state) {
                        InvoiceType::BookingInvoice => 'success',
                        InvoiceType::CreditNote => 'danger',
                        InvoiceType::PayoutStatement => 'info',
                    }),
                TextColumn::make('user.name')->label('Issued to')->searchable()
                    ->description(fn (Invoice $record) => $record->booking?->reference),
                TextColumn::make('total_minor')->label('Amount')->alignEnd()
                    ->formatStateUsing(fn (int $state, Invoice $record) => Number::currency($state / 100, $record->currency, 'en_IN')),
                TextColumn::make('fee_minor')->label('Our fee')->alignEnd()->toggleable()
                    ->formatStateUsing(fn (int $state, Invoice $record) => Number::currency($state / 100, $record->currency, 'en_IN')),
                TextColumn::make('financial_year')->label('FY')->toggleable(),
                TextColumn::make('issued_at')->label('Issued')->dateTime('j M Y, H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->options(collect(InvoiceType::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])),
                SelectFilter::make('financial_year')
                    ->options(fn () => Invoice::query()->distinct()->orderByDesc('financial_year')
                        ->pluck('financial_year', 'financial_year')->all()),
            ])
            ->actions([
                Action::make('open')->label('Open')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Invoice $record) => route('invoices.show', $record))
                    ->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListInvoices::route('/')];
    }
}
