<?php

namespace App\Filament\Resources\DisputeResource\Pages;

use App\Filament\Resources\DisputeResource;
use App\Models\Dispute;
use App\Services\Disputes\DisputeResolutionService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Number;
use Throwable;

class ReviewDispute extends ViewRecord
{
    protected static string $resource = DisputeResource::class;

    public function getTitle(): string
    {
        return 'Case '.$this->record->reference;
    }

    protected function getHeaderActions(): array
    {
        /** @var Dispute $dispute */
        $dispute = $this->record;
        $open = fn () => $this->record->status->isOpen();
        $canDecide = fn () => auth()->user()->canModerate();
        $canMoveMoney = fn () => auth()->user()->canMoveMoney();
        $tx = $dispute->escrowTransaction;

        return [
            Action::make('evidence')
                ->label('Evidence')
                ->icon('heroicon-o-paper-clip')
                ->color('gray')
                ->visible(fn () => filled($this->record->evidence))
                ->modalHeading('Files the guest uploaded')
                ->modalContent(fn () => view('filament.partials.dispute-evidence', [
                    'files' => collect($this->record->evidence ?? [])->map(fn (string $path) => [
                        'name' => basename($path),
                        'url' => Storage::disk('local')->exists($path)
                            ? route('admin.dispute-evidence', ['dispute' => $this->record->getKey(), 'file' => basename($path)])
                            : null,
                    ]),
                ]))
                ->modalSubmitAction(false),

            Action::make('take')
                ->label('Take this case')
                ->icon('heroicon-o-hand-raised')
                ->visible(fn () => $open() && $canDecide() && $this->record->status->value === 'open')
                ->action(fn (DisputeResolutionService $service) => $this->run(
                    fn () => $service->takeCase($this->record, auth()->user()), 'Case assigned to you'
                )),

            ActionGroup::make([
                Action::make('resolveForHost')
                    ->label('Decide for the host')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->form([
                        Placeholder::make('effect')->label('What happens')
                            ->content('The hold is lifted and the host is paid '
                                .Number::currency(($tx?->payableToHostMinor() ?? 0) / 100, 'INR', 'en_IN')
                                .' on the normal schedule.'),
                        Textarea::make('notes')->label('Why')->required()->minLength(10)->maxLength(2000),
                    ])
                    ->action(fn (array $data, DisputeResolutionService $service) => $this->run(
                        fn () => $service->resolveForHost($this->record, auth()->user(), $data['notes']),
                        'Closed in the host\'s favour'
                    )),

                Action::make('resolveForGuest')
                    ->label('Refund the guest in full')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->form([
                        Placeholder::make('effect')->label('What happens')
                            ->content('The full '.Number::currency(($tx?->gross_amount_minor ?? 0) / 100, 'INR', 'en_IN')
                                .' goes back to the guest. The host is paid nothing.'),
                        Textarea::make('notes')->label('Why')->required()->minLength(10)->maxLength(2000),
                    ])
                    ->action(fn (array $data, DisputeResolutionService $service) => $this->run(
                        fn () => $service->resolveForGuest($this->record, auth()->user(), $data['notes']),
                        'Guest refunded in full'
                    )),

                Action::make('resolveSplit')
                    ->label('Split it')
                    ->icon('heroicon-o-scissors')
                    ->color('warning')
                    ->visible(fn () => $tx !== null
                        && app(\App\Services\Payments\PaymentManager::class)
                            ->payouts($tx->payout_driver)->supportsPartialRefund())
                    ->form([
                        TextInput::make('refund_rupees')
                            ->label('Refund to the guest (₹)')
                            ->numeric()->required()->minValue(1)
                            ->maxValue((int) floor((($tx?->payableToHostMinor() ?? 0) - 1) / 100))
                            ->helperText('The host receives the rest. Must be less than the host payout.'),
                        Textarea::make('notes')->label('Why')->required()->minLength(10)->maxLength(2000),
                    ])
                    ->action(fn (array $data, DisputeResolutionService $service) => $this->run(
                        fn () => $service->resolveSplit($this->record, auth()->user(),
                            (int) round(((float) $data['refund_rupees']) * 100), $data['notes']),
                        'Settled in part'
                    )),

                Action::make('withdraw')
                    ->label('No case to answer')
                    ->icon('heroicon-o-x-circle')
                    ->color('gray')
                    ->form([Textarea::make('notes')->label('Why')->required()->minLength(10)->maxLength(2000)])
                    ->action(fn (array $data, DisputeResolutionService $service) => $this->run(
                        fn () => $service->withdraw($this->record, auth()->user(), $data['notes']), 'Case withdrawn'
                    )),
            ])
                ->label('Close this case')
                ->button()
                ->color('primary')
                ->visible(fn () => $open() && $canDecide() && $canMoveMoney()),
        ];
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
            $this->redirect(DisputeResource::getUrl());
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Could not close the case')->body($e->getMessage())->danger()->send();
        }
    }
}
