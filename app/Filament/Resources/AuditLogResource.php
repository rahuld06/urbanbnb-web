<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Resources\AuditLogResource\Pages;
use App\Models\AuditLog;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Read-only by design. The model refuses edits and deletes outright. */
class AuditLogResource extends Resource
{
    protected static ?string $model = AuditLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationGroup = AdminNavigation::SETTINGS;

    protected static ?string $navigationLabel = 'Audit log';

    protected static ?int $navigationSort = 50;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    /** Super admins see everything; an auditor sees everything but cannot act. */
    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user?->canManageUsers() || $user?->canModerate() || false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('actor'))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M Y, H:i')->sortable()
                    ->description(fn (AuditLog $record) => $record->created_at->diffForHumans()),
                TextColumn::make('actor.name')->label('Who')->searchable()->placeholder('System')
                    ->description(fn (AuditLog $record) => $record->actor_role
                        ? str($record->actor_role)->headline()->toString() : null),
                TextColumn::make('action')->label('What')
                    ->formatStateUsing(fn (string $state, AuditLog $record) => $record->label())
                    ->badge()
                    ->color(fn (string $state) => match (true) {
                        str_contains($state, 'refunded'), str_contains($state, 'suspended'),
                        str_contains($state, 'rejected'), str_contains($state, 'hidden') => 'danger',
                        str_contains($state, 'released'), str_contains($state, 'approved') => 'success',
                        str_contains($state, 'settings') => 'warning',
                        default => 'gray',
                    })
                    ->searchable(),
                TextColumn::make('entity_label')->label('On')->limit(30)->searchable()
                    ->description(fn (AuditLog $record) => $record->entity_type
                        ? class_basename($record->entity_type) : null),
                TextColumn::make('reason')->limit(40)->wrap()->placeholder('—')->toggleable(),
                TextColumn::make('ip')->label('IP')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->options(fn () => AuditLog::query()->distinct()->orderBy('action')
                        ->pluck('action', 'action')->all())
                    ->searchable(),
                SelectFilter::make('actor_id')->label('Who')->relationship('actor', 'name')->searchable(),
                Filter::make('money')
                    ->label('Money movement only')
                    ->query(fn (Builder $query) => $query->where('action', 'like', 'escrow.%')),
            ])
            ->actions([
                Action::make('detail')
                    ->label('Detail')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (AuditLog $record) => $record->label())
                    ->modalContent(fn (AuditLog $record) => view('filament.partials.audit', ['entry' => $record]))
                    ->modalSubmitAction(false),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAuditLogs::route('/')];
    }
}
