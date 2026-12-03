<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Resources\NotificationLogResource\Pages;
use App\Models\NotificationLog;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** Read-only: did each email, push and in-app message go out? */
class NotificationLogResource extends Resource
{
    private const STATUSES = ['sent' => 'Sent', 'failed' => 'Failed', 'sending' => 'Not finished', 'off' => 'Channel switched off'];

    protected static ?string $model = NotificationLog::class;

    protected static ?string $slug = 'delivery-log';

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationGroup = AdminNavigation::SUPPORT;

    protected static ?string $navigationLabel = 'Delivery log';

    protected static ?string $modelLabel = 'delivery';

    protected static ?string $pluralModelLabel = 'delivery log';

    protected static ?int $navigationSort = 60;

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
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime('j M, H:i')->sortable(),
                TextColumn::make('type')->label('Message')->searchable()
                    ->formatStateUsing(fn (string $state) => SentAlertResource::typeLabel($state)),
                TextColumn::make('recipient_key')->label('To')->searchable()
                    ->formatStateUsing(fn (NotificationLog $record) => $record->user?->name ?? str($record->recipient_key)->after(':'))
                    ->description(fn (NotificationLog $record) => $record->role),
                TextColumn::make('channel')->badge()->color('gray'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state) => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['sent' => 'success', 'failed' => 'danger', 'sending' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('attempts')->label('Tries')->alignCenter(),
                TextColumn::make('error')->limit(60)->tooltip(fn (NotificationLog $record) => $record->error)->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->options(self::STATUSES),
                SelectFilter::make('channel')->options(fn () => NotificationLog::query()->distinct()->pluck('channel', 'channel')),
                SelectFilter::make('role')->options(['guest' => 'Guest', 'host' => 'Host', 'admin' => 'Admin']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListNotificationLogs::route('/')];
    }
}
