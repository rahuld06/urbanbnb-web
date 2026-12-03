<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Resources\ReviewResource\Pages;
use App\Models\Review;
use App\Services\Reviews\ReviewService;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Review moderation. Hiding takes a review out of the public average too. */
class ReviewResource extends Resource
{
    protected static ?string $model = Review::class;

    protected static ?string $navigationIcon = 'heroicon-o-star';

    protected static ?string $navigationGroup = AdminNavigation::SUPPORT;

    protected static ?string $navigationLabel = 'Reviews of stays';

    protected static ?int $navigationSort = 30;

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
            ->modifyQueryUsing(fn ($query) => $query->with(['listing', 'author', 'host']))
            ->columns([
                TextColumn::make('rating')->label('★')
                    ->formatStateUsing(fn (int $state) => str_repeat('★', $state))
                    ->color(fn (int $state) => $state >= 4 ? 'success' : ($state <= 2 ? 'danger' : 'warning')),
                TextColumn::make('listing.title')->label('Stay')->searchable()->limit(28)
                    ->description(fn (Review $record) => $record->listing?->city),
                TextColumn::make('author.name')->label('Guest')->searchable(),
                TextColumn::make('comment')->limit(60)->wrap()
                    ->description(fn (Review $record) => $record->host_reply ? 'Host replied' : null),
                IconColumn::make('is_published')->label('Visible')->boolean(),
                TextColumn::make('created_at')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('rating')->options([5 => '5', 4 => '4', 3 => '3', 2 => '2', 1 => '1']),
                TernaryFilter::make('is_published')->label('Visible'),
            ])
            ->actions([
                Action::make('view')
                    ->label('Read')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (Review $record) => $record->listing->title)
                    ->modalContent(fn (Review $record) => view('filament.partials.review', ['review' => $record]))
                    ->modalSubmitAction(false),

                Action::make('hide')
                    ->label('Hide')
                    ->icon('heroicon-o-eye-slash')
                    ->color('danger')
                    ->visible(fn (Review $record) => auth()->user()->canModerate() && $record->is_published)
                    ->form([
                        Textarea::make('reason')
                            ->label('Why is it being hidden?')
                            ->helperText('Kept on the record. The listing\'s rating is recalculated without it.')
                            ->required()->minLength(10)->maxLength(300),
                    ])
                    ->action(function (Review $record, array $data) {
                        app(ReviewService::class)->hide($record, auth()->user(), $data['reason']);
                        \App\Support\Audit::record('review.hidden', $record, reason: $data['reason']);

                        Notification::make()->title('Review hidden and rating updated')->success()->send();
                    }),

                Action::make('restore')
                    ->label('Restore')
                    ->icon('heroicon-o-arrow-path')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Review $record) => auth()->user()->canModerate() && ! $record->is_published)
                    ->action(function (Review $record) {
                        app(ReviewService::class)->restore($record);
                        \App\Support\Audit::record('review.restored', $record);

                        Notification::make()->title('Review restored')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListReviews::route('/')];
    }
}
