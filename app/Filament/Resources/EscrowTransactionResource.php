<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Concerns\HasTabShortcuts;
use App\Enums\EscrowStatus;
use App\Filament\Resources\EscrowTransactionResource\Pages;
use App\Models\EscrowTransaction;
use App\Services\Escrow\EscrowService;
use App\Services\Payments\PaymentManager;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Throwable;

/** "Escrow Transaction Ledger" admin screen. Read-only except for audited override actions. */
class EscrowTransactionResource extends Resource
{
    use HasTabShortcuts;

    protected static ?string $model = EscrowTransaction::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-library';

    protected static ?string $navigationGroup = AdminNavigation::FINANCE;

    protected static ?string $navigationLabel = 'Escrow Ledger';

    protected static ?int $navigationSort = 30;

    protected static function tabShortcuts(): array
    {
        return [
            'refunded' => ['label' => 'Refunds', 'group' => AdminNavigation::BOOKINGS, 'icon' => 'heroicon-o-arrow-uturn-left', 'sort' => 40],
        ];
    }

    protected static ?string $recordTitleAttribute = 'reference';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['booking.listing', 'customer', 'host']))
            ->columns([
                TextColumn::make('reference')->label('Escrow ID')->searchable()->copyable()->weight('bold'),
                TextColumn::make('customer.name')->label('Guest')->searchable()
                    ->description(fn (EscrowTransaction $record) => 'Check-in: '.$record->booking->check_in_date->format('M j')),
                TextColumn::make('host.name')->label('Host')->searchable()
                    ->description(fn (EscrowTransaction $record) => $record->booking->listing->title),
                TextColumn::make('gross_amount_minor')->label('Escrow value')
                    ->formatStateUsing(fn (int $state, EscrowTransaction $record) => self::money($state, $record->currency))
                    ->description(fn (EscrowTransaction $record) => 'Commission '.self::money($record->platform_commission_minor, $record->currency))
                    ->alignEnd()->sortable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (EscrowStatus $state) => str($state->value)->headline())
                    ->color(fn (EscrowStatus $state) => match ($state) {
                        EscrowStatus::ReleasedToHost => 'success',
                        EscrowStatus::PayoutProcessing => 'info',
                        EscrowStatus::HeldInEscrow, EscrowStatus::Authorized => 'warning',
                        EscrowStatus::Disputed, EscrowStatus::Failed => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('release_eligible_at')->label('Release at')->dateTime('M j, H:i')->sortable(),
                TextColumn::make('payout_utr')->label('UTR')->copyable()->placeholder('—')
                    ->description(fn (EscrowTransaction $record) => trim(($record->payout_mode ?? '').' '.($record->payout_destination_label ?? '')))
                    ->toggleable(),
                TextColumn::make('gateway')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('failure_code')->label('Flag')->badge()->color('danger')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(
                    collect(EscrowStatus::cases())->mapWithKeys(fn ($c) => [$c->value => str($c->value)->headline()])
                ),
            ])
            ->actions([
                ViewAction::make(),
                Action::make('release')
                    ->label('Pay host now')
                    ->icon('heroicon-o-arrow-up-right')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription(fn (EscrowTransaction $record) => $record->payout_driver === \App\Enums\PayoutDriver::Manual
                        ? 'Moves '.self::money($record->payableToHostMinor(), $record->currency).' to "To pay" in Payouts now, before its release time. '
                            .'You then transfer it from the company bank and mark it as paid there.'
                        : 'Send '.self::money($record->host_payout_minor, $record->currency)
                            .' from the admin account to the host\'s verified bank/UPI. Bank payouts cannot be recalled.')
                    ->visible(fn (EscrowTransaction $record) => auth()->user()->canMoveMoney()
                        && $record->status->canTransitionTo(EscrowStatus::PayoutProcessing))
                    ->action(fn (EscrowTransaction $record) => self::run(fn () => app(EscrowService::class)->release($record, auth()->user()), 'Released')),
                Action::make('recheck')
                    ->label('Re-check payout')
                    ->icon('heroicon-o-arrow-path')
                    ->visible(fn (EscrowTransaction $record) => $record->status === EscrowStatus::PayoutProcessing)
                    ->action(fn (EscrowTransaction $record) => self::run(fn () => app(EscrowService::class)->syncPayout(
                        $record, app(PaymentManager::class)->payouts($record->payout_driver)->fetch($record)
                    ), 'Payout status refreshed')),
                Action::make('refund')
                    ->label('Issue refund')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->form([Textarea::make('reason')->required()->maxLength(450)])
                    ->requiresConfirmation()
                    ->visible(fn (EscrowTransaction $record) => auth()->user()->canMoveMoney()
                        && $record->status->canTransitionTo(EscrowStatus::RefundedToCustomer))
                    ->action(fn (EscrowTransaction $record, array $data) => self::run(fn () => app(EscrowService::class)->refund($record, $data['reason'], auth()->user()), 'Refunded')),
                Action::make('freeze')
                    ->label('Lock for review')
                    ->icon('heroicon-o-lock-closed')
                    ->color('info')
                    ->form([Textarea::make('reason')->required()->maxLength(450)])
                    ->visible(fn (EscrowTransaction $record) => auth()->user()->canModerate()
                        && $record->status->canTransitionTo(EscrowStatus::Disputed))
                    ->action(fn (EscrowTransaction $record, array $data) => self::run(fn () => app(EscrowService::class)->freeze($record, $data['reason'], auth()->user()), 'Locked')),
                Action::make('unfreeze')
                    ->label('Unlock (resolve for host)')
                    ->icon('heroicon-o-lock-open')
                    ->form([Textarea::make('note')->required()])
                    ->visible(fn (EscrowTransaction $record) => auth()->user()->canMoveMoney()
                        && $record->status === EscrowStatus::Disputed)
                    ->action(fn (EscrowTransaction $record, array $data) => self::run(fn () => app(EscrowService::class)->unfreeze($record, auth()->user(), $data['note']), 'Unlocked')),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Ledger allocation')->columns(2)->schema([
                TextEntry::make('gross_amount_minor')->label('Gross guest payment')->formatStateUsing(fn ($state, $record) => self::money($state, $record->currency)),
                TextEntry::make('guest_service_fee_minor')->label('Guest service fee')->formatStateUsing(fn ($state, $record) => self::money($state, $record->currency)),
                TextEntry::make('tax_minor')->label('GST collected (to pay to government)')
                    ->visible(fn (EscrowTransaction $record) => $record->tax_minor > 0)
                    ->formatStateUsing(fn ($state, $record) => self::money((int) $state, $record->currency)
                        .($record->room_gst_minor ? ' — of which on the stay '.self::money($record->room_gst_minor, $record->currency) : '')
                        .($record->tax_refunded_minor ? ' · handed back '.self::money($record->tax_refunded_minor, $record->currency) : '')),
                TextEntry::make('platform_commission_minor')->label('Platform commission')->formatStateUsing(fn ($state, $record) => '−'.self::money($state, $record->currency).' ('.($record->commission_rate_bps / 100).'%)'),
                TextEntry::make('host_payout_minor')->label('Net host disbursement')->weight('bold')->formatStateUsing(fn ($state, $record) => self::money($state, $record->currency)),
                TextEntry::make('gateway_order_id')->label('Order / intent')->copyable(),
                TextEntry::make('gateway_payment_id')->label('Payment')->copyable()->placeholder('—'),
                TextEntry::make('payout_reference')->label('Payout')->copyable()->placeholder('Not initiated'),
                TextEntry::make('payout_utr')->label('Bank UTR')->copyable()->placeholder('—'),
                TextEntry::make('payout_destination_label')->label('Paid to')->placeholder('—'),
                TextEntry::make('payout_mode')->label('Rail')->placeholder('—'),
                TextEntry::make('frozen_reason')->placeholder('—')->columnSpanFull(),
            ]),
            Section::make('Security deposit')->columns(4)
                ->visible(fn (EscrowTransaction $record) => $record->deposit_minor > 0)
                ->schema([
                    TextEntry::make('deposit_minor')->label('Deposit paid')
                        ->formatStateUsing(fn ($state, $record) => self::money((int) $state, $record->currency)),
                    TextEntry::make('deposit_status')->label('Status')->badge()
                        ->formatStateUsing(fn ($state) => SecurityDepositResource::statusLabel($state)),
                    TextEntry::make('deposit_returned_minor')->label('Returned to guest')
                        ->formatStateUsing(fn ($state, $record) => self::money((int) $state, $record->currency)),
                    TextEntry::make('deposit_awarded_minor')->label('Awarded to host')
                        ->formatStateUsing(fn ($state, $record) => self::money((int) $state, $record->currency)),
                ]),
            Section::make('Custody progression (hash-chained)')->schema([
                RepeatableEntry::make('events')->schema([
                    TextEntry::make('event')->badge(),
                    TextEntry::make('created_at')->dateTime(),
                    TextEntry::make('actor_type'),
                    TextEntry::make('note')->placeholder('—'),
                    TextEntry::make('hash')->label('Settlement proof')->limit(18)->copyable(),
                ])->columns(5),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEscrowTransactions::route('/'),
            'view' => Pages\ViewEscrowTransaction::route('/{record}'),
        ];
    }

    private static function money(int $minor, string $currency): string
    {
        return \Illuminate\Support\Number::currency($minor / 100, $currency, 'en_IN');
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
