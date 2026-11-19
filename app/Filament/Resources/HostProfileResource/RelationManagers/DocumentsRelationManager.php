<?php

declare(strict_types=1);

namespace App\Filament\Resources\HostProfileResource\RelationManagers;

use App\Enums\VerificationDocumentType;
use App\Enums\VerificationStatus;
use App\Models\VerificationDocument;
use App\Services\Verification\VerificationService;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Throwable;

/** Everything this host has sent us, reviewed without leaving their page. */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'verificationDocuments';

    protected static ?string $title = 'KYC documents';

    protected static ?string $icon = 'heroicon-o-identification';

    public function isReadOnly(): bool
    {
        return false;
    }

    public static function getBadge($ownerRecord, string $pageClass): ?string
    {
        $pending = $ownerRecord->verificationDocuments()->where('status', VerificationStatus::Pending)->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('original_name')
            ->defaultSort('created_at')
            ->emptyStateHeading('No documents sent yet')
            ->emptyStateDescription('The host has not uploaded anything, so the account cannot be approved.')
            ->columns([
                ImageColumn::make('preview')
                    ->label('')
                    ->state(fn (VerificationDocument $record) => $record->isImage()
                        ? route('admin.verification-file', $record)
                        : null)
                    ->height(56)
                    ->extraImgAttributes(['class' => 'rounded-lg object-cover']),

                TextColumn::make('type')
                    ->label('Document')
                    ->formatStateUsing(fn (VerificationDocumentType $state) => $state->label())
                    ->description(fn (VerificationDocument $record) => $record->type->isRequired() ? 'Required' : 'Optional')
                    ->weight('bold'),

                TextColumn::make('original_name')->label('File')
                    ->description(fn (VerificationDocument $record) => number_format($record->size_bytes / 1024).' KB')
                    ->limit(28),

                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (VerificationStatus $state) => $state->label())
                    ->color(fn (VerificationStatus $state) => match ($state) {
                        VerificationStatus::Approved => 'success',
                        VerificationStatus::Rejected => 'danger',
                        VerificationStatus::Pending => 'warning',
                    })
                    ->description(fn (VerificationDocument $record) => $record->rejection_reason),

                TextColumn::make('created_at')->label('Sent')->since(),

                TextColumn::make('reviewer.name')->label('Reviewed by')->placeholder('—')
                    ->description(fn (VerificationDocument $record) => $record->reviewed_at?->format('j M, H:i')),
            ])
            ->actions([
                Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-o-document-magnifying-glass')
                    ->color('gray')
                    ->url(fn (VerificationDocument $record) => route('admin.verification-file', $record))
                    ->openUrlInNewTab(),

                Action::make('verify')
                    ->label('Verify')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading(fn (VerificationDocument $record) => 'Verify '.$record->type->label().'?')
                    ->modalDescription('The matching check on this host is marked as passed.')
                    ->visible(fn (VerificationDocument $record) => auth()->user()->canModerate()
                        && $record->status !== VerificationStatus::Approved)
                    ->action(fn (VerificationDocument $record) => $this->run(
                        fn () => app(VerificationService::class)->approve($record, auth()->user()),
                        $record->type->label().' verified'
                    )),

                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->form([
                        Textarea::make('reason')
                            ->label('What is wrong with it?')
                            ->helperText('The host reads this word for word on their verification page.')
                            ->required()->minLength(10)->maxLength(500),
                    ])
                    ->visible(fn (VerificationDocument $record) => auth()->user()->canModerate()
                        && $record->status !== VerificationStatus::Rejected)
                    ->action(fn (VerificationDocument $record, array $data) => $this->run(
                        fn () => app(VerificationService::class)->reject($record, auth()->user(), $data['reason']),
                        'Sent back to the host'
                    )),
            ]);
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
            $this->dispatch('refreshHostProfile');
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Action failed')->body($e->getMessage())->danger()->send();
        }
    }
}
