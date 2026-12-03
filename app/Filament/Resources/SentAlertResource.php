<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Resources\SentAlertResource\Pages;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Every alert keeps an in-app copy (the bell in the website and apps), whatever
 * else it went out by. This read-only list answers "were they told?": what was
 * sent, to whom, when, and whether they opened it.
 */
class SentAlertResource extends Resource
{
    protected static ?string $model = DatabaseNotification::class;

    protected static ?string $slug = 'sent-alerts';

    protected static ?string $navigationIcon = 'heroicon-o-bell-alert';

    protected static ?string $navigationGroup = AdminNavigation::SUPPORT;

    protected static ?string $navigationLabel = 'Sent alerts';

    protected static ?string $modelLabel = 'alert';

    protected static ?int $navigationSort = 50;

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
            ->modifyQueryUsing(fn ($query) => $query->where('notifiable_type', User::class)->with('notifiable'))
            ->columns([
                TextColumn::make('created_at')->label('Sent')->dateTime('j M, H:i')->sortable()
                    ->description(fn (DatabaseNotification $n) => $n->created_at?->diffForHumans()),
                TextColumn::make('notifiable.name')->label('To')
                    ->description(fn (DatabaseNotification $n) => $n->notifiable?->email)
                    ->searchable(query: fn ($query, string $search) => $query->whereHasMorph('notifiable', [User::class],
                        fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))),
                TextColumn::make('type')->label('Alert')->badge()
                    ->formatStateUsing(fn (string $state) => self::typeLabel($state)),
                TextColumn::make('title')->label('Message')->wrap()
                    ->state(fn (DatabaseNotification $n) => trim(($n->data['title'] ?? '').' '.($n->data['body'] ?? '')) ?: '—')
                    ->limit(90),
                TextColumn::make('reference')->label('About')->copyable()->placeholder('—')
                    ->state(fn (DatabaseNotification $n) => $n->data['reference'] ?? $n->data['booking'] ?? null),
                IconColumn::make('read_at')->label('Opened')->boolean()
                    ->state(fn (DatabaseNotification $n) => $n->read_at !== null),
            ])
            ->filters([
                SelectFilter::make('type')->label('Alert')
                    ->options(fn () => DatabaseNotification::query()->distinct()->pluck('type')
                        ->mapWithKeys(fn ($t) => [$t => self::typeLabel($t)])),
                TernaryFilter::make('read_at')->label('Opened')->nullable(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSentAlerts::route('/')];
    }

    /** App\Notifications\BookingConfirmed → "Booking confirmed". */
    public static function typeLabel(string $class): string
    {
        return ucfirst(strtolower(str(class_basename($class))->headline()->toString()));
    }
}
