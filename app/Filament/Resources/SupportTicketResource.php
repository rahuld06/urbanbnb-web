<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Enums\TicketCategory;
use App\Enums\TicketStatus;
use App\Filament\Resources\SupportTicketResource\Pages;
use App\Models\SupportTicket;
use App\Services\Support\TicketService;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SupportTicketResource extends Resource
{
    protected static ?string $model = SupportTicket::class;

    protected static ?string $navigationIcon = 'heroicon-o-lifebuoy';

    protected static ?string $navigationGroup = AdminNavigation::SUPPORT;

    protected static ?string $navigationLabel = 'Support tickets';

    protected static ?int $navigationSort = 10;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    /** The badge counts what is waiting on us, not what exists. */
    public static function getNavigationBadge(): ?string
    {
        $n = SupportTicket::query()->where('awaiting_staff', true)
            ->whereNotIn('status', [TicketStatus::Resolved, TicketStatus::Closed])
            ->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function table(Table $table): Table
    {
        return $table
            // Urgent first, then whoever has waited longest.
            ->defaultSort('last_reply_at')
            ->modifyQueryUsing(fn ($query) => $query->with(['user', 'booking', 'assignee']))
            ->columns([
                TextColumn::make('reference')->label('Ticket')->searchable()
                    ->description(fn (SupportTicket $record) => $record->created_at->diffForHumans()),
                TextColumn::make('priority')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'urgent' => 'danger', 'high' => 'warning', default => 'gray',
                    }),
                TextColumn::make('subject')->limit(34)->searchable()->wrap()
                    ->description(fn (SupportTicket $record) => $record->category->label()),
                TextColumn::make('user.name')->label('From')->searchable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (TicketStatus $state) => $state->label())
                    ->color(fn (TicketStatus $state) => $state->color()),
                TextColumn::make('awaiting_staff')->label('Waiting on')
                    ->formatStateUsing(fn (bool $state) => $state ? 'Us' : 'Them')
                    ->badge()->color(fn (bool $state) => $state ? 'warning' : 'gray'),
                TextColumn::make('assignee.name')->label('Assigned')->placeholder('—')->toggleable(),
                TextColumn::make('last_reply_at')->label('Last reply')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(TicketStatus::cases())
                        ->mapWithKeys(fn (TicketStatus $case) => [$case->value => $case->label()])->all()),
                SelectFilter::make('category')
                    ->options(collect(TicketCategory::cases())
                        ->mapWithKeys(fn (TicketCategory $case) => [$case->value => $case->label()])->all()),
                SelectFilter::make('priority')->options([
                    'urgent' => 'Urgent', 'high' => 'High', 'normal' => 'Normal',
                ]),
            ])
            ->actions([
                Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (SupportTicket $record) => Pages\ViewTicket::getUrl([$record])),

                Action::make('reply')
                    ->label('Reply')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('primary')
                    ->form([
                        Textarea::make('body')->label('Your reply')->required()->rows(5)->minLength(2),
                        Checkbox::make('internal')
                            ->label('Internal note')
                            ->helperText('Kept on the ticket for staff. The customer never sees it.'),
                        Select::make('status')
                            ->label('Set status')
                            ->options(collect(TicketStatus::cases())
                                ->mapWithKeys(fn (TicketStatus $case) => [$case->value => $case->label()])->all()),
                    ])
                    ->action(function (SupportTicket $record, array $data) {
                        $tickets = app(TicketService::class);

                        $tickets->reply(
                            $record,
                            auth()->user(),
                            $data['body'],
                            isStaff: true,
                            isInternal: (bool) ($data['internal'] ?? false),
                        );

                        if (! empty($data['status'])) {
                            $tickets->setStatus($record, TicketStatus::from($data['status']), auth()->user());
                        }

                        Notification::make()->title('Reply sent')->success()->send();
                    }),

                Action::make('assign')
                    ->label('Assign to me')
                    ->icon('heroicon-o-user')
                    ->color('gray')
                    ->visible(fn (SupportTicket $record) => $record->assigned_to !== auth()->id())
                    ->action(function (SupportTicket $record) {
                        $record->forceFill([
                            'assigned_to' => auth()->id(),
                            'status' => $record->status === TicketStatus::Open
                                ? TicketStatus::Assigned
                                : $record->status,
                        ])->save();

                        Notification::make()->title('Assigned to you')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTickets::route('/'),
            'view' => Pages\ViewTicket::route('/{record}'),
        ];
    }
}
