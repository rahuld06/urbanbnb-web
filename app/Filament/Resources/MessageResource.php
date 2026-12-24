<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Resources\MessageResource\Pages;
use App\Models\Message;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;

/**
 * Messages that tripped a safety rule, and the conversations around them.
 *
 * Read-only: staff investigating a dispute need to see what was agreed, but
 * nobody should be able to edit what someone said.
 */
class MessageResource extends Resource
{
    protected static ?string $model = Message::class;

    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationGroup = AdminNavigation::SUPPORT;

    protected static ?string $navigationLabel = 'Flagged messages';

    protected static ?int $navigationSort = 20;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->canModerate() ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Message::query()->whereNotNull('flags')->where('created_at', '>=', now()->subDays(7))->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->whereNotNull('flags')
                ->with(['sender', 'thread.listing', 'thread.booking']))
            ->columns([
                TextColumn::make('created_at')->label('When')->since()->sortable(),
                TextColumn::make('sender.name')->label('Sent by')->searchable()->placeholder('Arrival guide (host text)')
                    ->description(fn (Message $record) => in_array($record->sender_id, [null, $record->thread?->host_id], true)
                        ? 'Host' : 'Guest'),
                TextColumn::make('thread.listing.title')->label('Stay')->limit(26)
                    ->description(fn (Message $record) => $record->thread?->booking?->reference),
                TextColumn::make('flags')->label('Why flagged')->badge()
                    ->formatStateUsing(fn ($state) => str($state)->headline())
                    ->color('danger'),
                TextColumn::make('body')->label('Message')->limit(70)->wrap(),
            ])
            ->filters([
                Filter::make('payment')
                    ->label('Off-platform payment only')
                    ->query(fn ($query) => $query->whereJsonContains('flags', 'off_platform_payment')),
            ])
            ->actions([
                Action::make('thread')
                    ->label('Read the conversation')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (Message $record) => $record->thread?->listing?->title ?? 'Conversation')
                    ->modalContent(fn (Message $record) => view('filament.partials.thread', [
                        'thread' => $record->thread?->load('messages.sender'),
                        'highlight' => $record->id,
                    ]))
                    ->modalSubmitAction(false),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListMessages::route('/')];
    }
}
