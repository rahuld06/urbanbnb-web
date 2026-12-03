<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Resources\GuestReviewResource\Pages;
use App\Models\GuestReview;
use App\Services\Reviews\GuestReviewService;
use App\Support\Audit;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * Hosts' reviews of guests. They build the guest rating other hosts see when
 * deciding on a booking request, so an unfair or abusive one needs a way out.
 * Hiding keeps the review on file, takes it out of the guest's rating and
 * records who hid it and why (the same rules as listing reviews).
 */
class GuestReviewResource extends Resource
{
    protected static ?string $model = GuestReview::class;

    protected static ?string $navigationIcon = 'heroicon-o-user-circle';

    protected static ?string $navigationGroup = AdminNavigation::SUPPORT;

    protected static ?string $navigationLabel = 'Reviews of guests';

    protected static ?string $modelLabel = 'review of a guest';

    protected static ?int $navigationSort = 40;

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
            ->modifyQueryUsing(fn ($query) => $query->with(['guest', 'host', 'booking.listing']))
            ->columns([
                TextColumn::make('guest.name')->label('Guest')->searchable()
                    ->description(fn (GuestReview $r) => $r->guest?->guest_rating_count
                        ? 'Guest rating '.number_format((float) $r->guest->guest_rating_avg, 2).' from '.$r->guest->guest_rating_count
                        : null),
                TextColumn::make('host.name')->label('Written by')->searchable()
                    ->description(fn (GuestReview $r) => $r->booking?->listing?->title),
                TextColumn::make('rating')->label('Stars')->alignCenter()->sortable()
                    ->color(fn (int $state) => $state <= 2 ? 'danger' : null),
                TextColumn::make('comment')->limit(70)->wrap(),
                IconColumn::make('would_host_again')->label('Host again')->boolean()->alignCenter(),
                IconColumn::make('private_feedback')->label('Private note')->alignCenter()
                    ->state(fn (GuestReview $r) => filled($r->private_feedback))->boolean()
                    ->trueIcon('heroicon-o-lock-closed')->falseIcon('heroicon-o-minus'),
                IconColumn::make('is_published')->label('Visible')->boolean(),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('rating')->options([5 => '5', 4 => '4', 3 => '3', 2 => '2', 1 => '1']),
                TernaryFilter::make('is_published')->label('Visible'),
                TernaryFilter::make('would_host_again')->label('Would host again'),
            ])
            ->actions([
                ViewAction::make()->label('Read'),

                Action::make('hide')
                    ->label('Hide')
                    ->icon('heroicon-o-eye-slash')
                    ->color('danger')
                    ->visible(fn (GuestReview $r) => auth()->user()->canModerate() && $r->is_published)
                    ->form([
                        Textarea::make('reason')
                            ->label('Why is it being hidden?')
                            ->helperText('Kept on the record. The guest\'s rating is recalculated without it.')
                            ->required()->minLength(10)->maxLength(300),
                    ])
                    ->action(function (GuestReview $record, array $data) {
                        app(GuestReviewService::class)->hide($record, auth()->user(), $data['reason']);
                        Audit::record('guest_review.hidden', $record, reason: $data['reason']);

                        Notification::make()->title('Hidden, and the guest\'s rating updated')->success()->send();
                    }),

                Action::make('restore')
                    ->label('Restore')
                    ->icon('heroicon-o-arrow-path')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (GuestReview $r) => auth()->user()->canModerate() && ! $r->is_published)
                    ->action(function (GuestReview $record) {
                        app(GuestReviewService::class)->restore($record);
                        Audit::record('guest_review.restored', $record);

                        Notification::make()->title('Review restored')->success()->send();
                    }),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Review')->columns(3)->schema([
                TextEntry::make('guest.name')->label('Guest'),
                TextEntry::make('host.name')->label('Written by'),
                TextEntry::make('booking.reference')->label('Booking')->copyable(),
                TextEntry::make('rating')->label('Overall')->suffix(' / 5'),
                TextEntry::make('cleanliness')->suffix(' / 5')->placeholder('—'),
                TextEntry::make('communication')->suffix(' / 5')->placeholder('—'),
                TextEntry::make('house_rules')->label('Respected the rules')->suffix(' / 5')->placeholder('—'),
                IconEntry::make('would_host_again')->label('Would host again')->boolean(),
                TextEntry::make('created_at')->label('Written')->dateTime('j M Y'),
                TextEntry::make('comment')->label('Public review')->columnSpanFull(),
                TextEntry::make('private_feedback')->label('Private note to UrbanBnB (never shown to the guest)')
                    ->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Moderation')->columns(2)
                ->visible(fn (GuestReview $r) => ! $r->is_published)
                ->schema([
                    TextEntry::make('hidden_reason')->label('Hidden because'),
                    TextEntry::make('hidden_by')->label('Hidden by')
                        ->formatStateUsing(fn ($state) => \App\Models\User::query()->find($state)?->name ?? '—'),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListGuestReviews::route('/')];
    }
}
