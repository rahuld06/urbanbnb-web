<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Enums\VerificationDocumentType;
use App\Enums\VerificationStatus;
use App\Filament\Resources\VerificationDocumentResource\Pages;
use App\Models\VerificationDocument;
use App\Services\Verification\VerificationService;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Throwable;

/** KYC queue: open each file, approve or reject, and the host's flags follow. */
class VerificationDocumentResource extends Resource
{
    protected static ?string $model = VerificationDocument::class;

    protected static ?string $slug = 'verification-documents';

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationGroup = AdminNavigation::PEOPLE;

    protected static ?string $navigationLabel = 'Verification Queue';

    protected static ?int $navigationSort = 20;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = VerificationDocument::query()->pending()->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    /** Deleted accounts keep their records but are not shown here. */
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->whereHas('user', fn ($q) => $q->whereNull('users.deleted_at'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at')
            ->modifyQueryUsing(fn ($query) => $query->with(['user.hostProfile', 'reviewer']))
            ->columns([
                TextColumn::make('user.name')->label('Person')->searchable()
                    ->description(fn (VerificationDocument $record) => $record->user->email)
                    ->url(fn (VerificationDocument $record) => $record->user->hostProfile
                        ? \App\Filament\Resources\HostProfileResource::getUrl('view', [$record->user->hostProfile])
                        : null)
                    ->color('primary'),
                TextColumn::make('type')->label('Document')->badge()
                    ->formatStateUsing(fn (VerificationDocumentType $state) => $state->label())
                    ->description(fn (VerificationDocument $record) => $record->original_name),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (VerificationStatus $state) => $state->label())
                    ->color(fn (VerificationStatus $state) => match ($state) {
                        VerificationStatus::Approved => 'success',
                        VerificationStatus::Rejected => 'danger',
                        VerificationStatus::Pending => 'warning',
                    }),
                TextColumn::make('user.hostProfile.status')->label('Host account')->badge()
                    ->formatStateUsing(fn ($state) => $state ? str($state->value)->headline() : '—'),
                TextColumn::make('where_taken')->label('Where taken')
                    ->state(fn (VerificationDocument $record) => $record->locationLabel())
                    ->description(fn (VerificationDocument $record) => $record->captured_at?->format('j M Y, H:i'))
                    ->url(fn (VerificationDocument $record) => $record->mapsUrl())->openUrlInNewTab()
                    ->color('primary')->placeholder('—')->toggleable(),
                TextColumn::make('created_at')->label('Waiting')->since()->sortable(),
                TextColumn::make('reviewer.name')->label('Reviewed by')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(VerificationStatus::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()]))
                    ->default(VerificationStatus::Pending->value),
                SelectFilter::make('type')
                    ->options(collect(VerificationDocumentType::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])),
            ])
            ->actions([
                Action::make('open')
                    ->label('Open file')
                    ->icon('heroicon-o-document-magnifying-glass')
                    ->color('gray')
                    ->url(fn (VerificationDocument $record) => route('admin.verification-file', $record))
                    ->openUrlInNewTab(),

                Action::make('approve')
                    ->label('Verify')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (VerificationDocument $record) => 'Confirms '.$record->type->label()
                        .' for '.$record->user->name.'. The matching verification flag is set automatically.')
                    ->visible(fn (VerificationDocument $record) => auth()->user()->canModerate()
                        && $record->status !== VerificationStatus::Approved)
                    ->form([Textarea::make('note')->label('Note (optional)')->maxLength(450)])
                    ->action(fn (VerificationDocument $record, array $data) => self::run(
                        fn () => app(VerificationService::class)->approve($record, auth()->user(), $data['note'] ?? null),
                        'Document verified'
                    )),

                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (VerificationDocument $record) => auth()->user()->canModerate()
                        && $record->status !== VerificationStatus::Rejected)
                    ->form([
                        Textarea::make('reason')
                            ->label('What is wrong with it?')
                            ->helperText('The host reads this word for word, then sends a new file.')
                            ->required()->minLength(10)->maxLength(500),
                    ])
                    ->action(fn (VerificationDocument $record, array $data) => self::run(
                        fn () => app(VerificationService::class)->reject($record, auth()->user(), $data['reason']),
                        'Sent back to the host'
                    )),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListVerificationDocuments::route('/')];
    }

    private static function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Action failed')->body($e->getMessage())->danger()->send();
        }
    }
}
