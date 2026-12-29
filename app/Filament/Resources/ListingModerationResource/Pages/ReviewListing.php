<?php

namespace App\Filament\Resources\ListingModerationResource\Pages;

use App\Enums\ListingStatus;
use App\Filament\Resources\ListingModerationResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;

class ReviewListing extends ViewRecord
{
    protected static string $resource = ListingModerationResource::class;

    public function getTitle(): string
    {
        return 'Review: '.$this->record->title;
    }

    protected function getHeaderActions(): array
    {
        $pending = fn () => auth()->user()->canModerate() && $this->record->status === ListingStatus::PendingApproval;

        return [
            Action::make('approve')
                ->label('Approve and publish')
                ->color('success')
                ->icon('heroicon-o-check')
                ->requiresConfirmation()
                ->modalDescription('It becomes bookable immediately and appears in search.')
                ->visible($pending)
                ->action(function () {
                    $this->record->forceFill([
                        'status' => ListingStatus::Approved,
                        'approved_at' => now(),
                        'moderated_by' => auth()->id(),
                        'rejection_reason' => null,
                    ])->save();

                    $this->record->host->notify(
                        new \App\Notifications\ListingReviewed($this->record, approved: true),
                    );

                    $this->redirect(ListingModerationResource::getUrl());
                }),

            Action::make('reject')
                ->label('Send back to host')
                ->color('danger')
                ->icon('heroicon-o-x-mark')
                ->form([
                    \Filament\Forms\Components\Textarea::make('reason')
                        ->label('What does the host need to change?')
                        ->helperText('The host sees this word for word on their listing page.')
                        ->required()->minLength(10)->maxLength(500),
                ])
                ->visible($pending)
                ->action(function (array $data) {
                    $this->record->forceFill([
                        'status' => ListingStatus::Rejected,
                        'rejection_reason' => $data['reason'],
                        'moderated_by' => auth()->id(),
                    ])->save();

                    $this->record->host->notify(new \App\Notifications\ListingReviewed(
                        $this->record, approved: false, reason: $data['reason'],
                    ));

                    $this->redirect(ListingModerationResource::getUrl());
                }),

            Action::make('preview')
                ->label('Open public page')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn () => url('/stays/'.$this->record->public_id))
                ->openUrlInNewTab(),
        ];
    }
}
