<?php

namespace App\Filament\Resources\HostProfileResource\Pages;

use App\Enums\HostStatus;
use App\Filament\Resources\HostProfileResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ViewRecord;

class ReviewHostProfile extends ViewRecord
{
    protected static string $resource = HostProfileResource::class;

    public function getTitle(): string
    {
        return 'Review host: '.$this->record->display_name;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->label('Approve host')
                ->color('success')
                ->icon('heroicon-o-check')
                ->requiresConfirmation()
                ->modalDescription('They can then create listings and receive payouts.')
                ->disabled(fn () => ! app(\App\Services\Verification\VerificationService::class)->isComplete($this->record->user))
                ->tooltip(fn () => app(\App\Services\Verification\VerificationService::class)->isComplete($this->record->user)
                    ? null
                    : 'Still needed: '.implode(', ', app(\App\Services\Verification\VerificationService::class)->missing($this->record->user)))
                ->visible(fn () => $this->record->status !== HostStatus::Approved)
                ->action(function () {
                    $this->record->forceFill([
                        'status' => HostStatus::Approved,
                        'reviewed_by' => auth()->id(),
                        'reviewed_at' => now(),
                        'rejection_reason' => null,
                    ])->save();

                    $this->record->user->notify(new \App\Notifications\HostApplicationReviewed(approved: true));

                    $this->redirect(HostProfileResource::getUrl());
                }),

            Action::make('reject')
                ->label('Reject')
                ->color('danger')
                ->icon('heroicon-o-x-mark')
                ->form([
                    Textarea::make('reason')->label('Why?')
                        ->helperText('The host sees this on their application page.')
                        ->required()->minLength(10)->maxLength(500),
                ])
                ->visible(fn () => $this->record->status === HostStatus::PendingReview)
                ->action(function (array $data) {
                    $this->record->forceFill([
                        'status' => HostStatus::Rejected,
                        'reviewed_by' => auth()->id(),
                        'reviewed_at' => now(),
                        'rejection_reason' => $data['reason'],
                    ])->save();

                    $this->record->user->notify(new \App\Notifications\HostApplicationReviewed(
                        approved: false, reason: $data['reason'],
                    ));

                    $this->redirect(HostProfileResource::getUrl());
                }),
        ];
    }
}
