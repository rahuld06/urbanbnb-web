<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Enums\EscrowStatus;
use App\Enums\PayoutDriver;
use App\Services\Payments\Data\PayoutResult;
use App\Services\Payments\Payouts\ManualPayoutGateway;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use App\Filament\Resources\PayoutResource\Pages;
use App\Models\EscrowTransaction;
use App\Services\Escrow\EscrowService;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Number;
use Throwable;

/**
 * Payouts: one line per paid booking, showing where every rupee goes and
 * whether the host's share is still held. "Hold payout" freezes it (same as
 * "Lock for review" in the Escrow Ledger) so the hourly release job skips it.
 */
class PayoutResource extends Resource
{
    protected static ?string $model = EscrowTransaction::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = AdminNavigation::FINANCE;

    protected static ?string $navigationLabel = 'Host payouts';

    protected static ?string $modelLabel = 'payout';

    protected static ?string $slug = 'payouts';

    protected static ?int $navigationSort = 20;

    /** Money has been taken from the guest from these states on. */
    public const PAID_STATES = [
        EscrowStatus::HeldInEscrow, EscrowStatus::Disputed, EscrowStatus::PayoutProcessing,
        EscrowStatus::ReleasedToHost, EscrowStatus::RefundedToCustomer, EscrowStatus::Failed,
    ];

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereIn('status', self::PAID_STATES)
            ->whereNotNull('held_at')
            ->with(['booking', 'host.hostProfile']);
    }

    /** ON_HOLD, DISPUTED, TO_PAY (manual) / RELEASING, RELEASED, REFUNDED, FAILED */
    public static function holdStatus(EscrowTransaction $e): string
    {
        return match ($e->status) {
            EscrowStatus::HeldInEscrow => 'ON_HOLD',
            EscrowStatus::Disputed => 'DISPUTED',
            EscrowStatus::PayoutProcessing => $e->payout_driver === PayoutDriver::Manual ? 'TO_PAY' : 'RELEASING',
            EscrowStatus::ReleasedToHost => 'RELEASED',
            EscrowStatus::RefundedToCustomer => 'REFUNDED',
            default => 'FAILED',
        };
    }

    public static function table(Table $table): Table
    {
        $money = fn (int $minor, EscrowTransaction $e) => Number::currency($minor / 100, strtoupper($e->currency), 'en_IN');

        return $table
            ->defaultSort('held_at', 'desc')
            ->columns([
                TextColumn::make('booking.reference')->label('Booking')->copyable()
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('booking', fn ($q) => $q->where('reference', 'like', "%{$search}%")))
                    ->description(fn (EscrowTransaction $e) => $e->host?->name),
                TextColumn::make('gross_amount_minor')->label('Total paid')->alignEnd()->sortable()
                    ->formatStateUsing(fn (int $state, EscrowTransaction $e) => $money($state, $e))
                    ->description(fn (EscrowTransaction $e) => $e->deposit_minor ? 'incl. deposit '.$money($e->deposit_minor, $e) : null),
                TextColumn::make('admin_commission')->label('Admin commission')->alignEnd()
                    ->state(fn (EscrowTransaction $e) => $e->guest_service_fee_minor + $e->platform_commission_minor)
                    ->formatStateUsing(fn (int $state, EscrowTransaction $e) => $money($state, $e))
                    ->description(fn (EscrowTransaction $e) => 'Guest fee '.$money($e->guest_service_fee_minor, $e)
                        .' + host '.$money($e->platform_commission_minor, $e)),
                TextColumn::make('tax_minor')->label('GST collected')->alignEnd()
                    ->formatStateUsing(fn (int $state, EscrowTransaction $e) => $money($state, $e))
                    ->description(fn (EscrowTransaction $e) => collect([
                        $e->room_gst_minor ? 'room '.$money($e->room_gst_minor, $e) : null,
                        $e->commission_gst_minor ? 'on commission '.$money($e->commission_gst_minor, $e) : null,
                        $e->tcs_minor ? 'TCS '.$money($e->tcs_minor, $e) : null,
                    ])->filter()->implode(' · ') ?: null),
                TextColumn::make('host_payout_minor')->label('Host net payout')->alignEnd()
                    ->state(fn (EscrowTransaction $e) => $e->payableToHostMinor())
                    ->formatStateUsing(fn (int $state, EscrowTransaction $e) => $money($state, $e))
                    ->description(fn (EscrowTransaction $e) => $e->room_gst_to_host_minor
                        ? 'incl. room GST '.$money($e->room_gst_to_host_minor, $e) : null),
                TextColumn::make('hold_status')->label('Hold status')->badge()
                    ->state(fn (EscrowTransaction $e) => self::holdStatus($e))
                    ->color(fn (string $state) => match ($state) {
                        'RELEASED' => 'success',
                        'TO_PAY' => 'info',
                        'ON_HOLD', 'RELEASING' => 'warning',
                        'REFUNDED' => 'gray',
                        default => 'danger',
                    })
                    ->description(fn (EscrowTransaction $e) => match ($e->status) {
                        EscrowStatus::HeldInEscrow => $e->release_eligible_at ? 'Releases '.$e->release_eligible_at->timezone('Asia/Kolkata')->format('j M, H:i') : null,
                        EscrowStatus::ReleasedToHost => trim($e->released_at?->timezone('Asia/Kolkata')->format('j M, H:i')
                            .($e->payout_utr ? ' · UTR '.$e->payout_utr : '')),
                        EscrowStatus::PayoutProcessing => $e->payout_driver === PayoutDriver::Manual ? 'Transfer from the company bank, then mark as paid' : null,
                        default => null,
                    }),
                TextColumn::make('payout_reference')->label('Transfer / payout')->copyable()->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('hold')->label('Hold status')
                    ->options([
                        EscrowStatus::HeldInEscrow->value => 'ON_HOLD',
                        EscrowStatus::Disputed->value => 'DISPUTED',
                        EscrowStatus::PayoutProcessing->value => 'TO_PAY / RELEASING',
                        EscrowStatus::ReleasedToHost->value => 'RELEASED',
                        EscrowStatus::RefundedToCustomer->value => 'REFUNDED',
                        EscrowStatus::Failed->value => 'FAILED',
                    ])
                    ->query(fn (Builder $query, array $data) => $data['value'] ? $query->where('status', $data['value']) : $query),
            ])
            ->actions([
                // Manual payouts: the admin has transferred the money and records the bank reference.
                Action::make('markPaid')
                    ->label('Mark as paid')
                    ->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (EscrowTransaction $e) => auth()->user()->canMoveMoney()
                        && $e->status === EscrowStatus::PayoutProcessing
                        && $e->payout_driver === PayoutDriver::Manual)
                    ->modalHeading(fn (EscrowTransaction $e) => 'Pay '.Number::currency($e->payableToHostMinor() / 100, strtoupper($e->currency), 'en_IN')
                        .' to '.($e->host?->name ?? 'the host'))
                    ->form(fn (EscrowTransaction $e) => [
                        Placeholder::make('to')->label('Transfer to')
                            ->content(function () use ($e) {
                                $profile = $e->host?->hostProfile;
                                if (! $profile) {
                                    return 'No payout details on file.';
                                }
                                \App\Support\Audit::record('host.bank_details_viewed', $profile, label: $e->reference);

                                return collect(ManualPayoutGateway::transferDetails($profile))
                                    ->map(fn ($v, $k) => "{$k}: {$v}")->implode(' · ');
                            }),
                        TextInput::make('utr')->label('UTR / bank reference')->required()->minLength(6)->maxLength(40)
                            ->helperText('From your bank app after the IMPS/NEFT/UPI transfer.'),
                        DatePicker::make('paid_on')->label('Paid on')->default(now())->maxDate(now())->required(),
                    ])
                    ->action(fn (EscrowTransaction $e, array $data) => self::run(
                        fn () => self::markPaid($e, (string) $data['utr'], (string) $data['paid_on']),
                        'Marked as paid. The host has been told.')),
                Action::make('hold')
                    ->label('Hold / freeze payout')
                    ->icon('heroicon-o-hand-raised')->color('danger')
                    ->form([Textarea::make('reason')->label('Why (e.g. guest reported an issue)')->required()->maxLength(450)])
                    ->visible(fn (EscrowTransaction $e) => auth()->user()->canModerate()
                        && $e->status->canTransitionTo(EscrowStatus::Disputed))
                    ->action(fn (EscrowTransaction $e, array $data) => self::run(
                        fn () => app(EscrowService::class)->freeze($e, $data['reason'], auth()->user()),
                        'Payout frozen. It will not be released until someone unfreezes it.')),
                Action::make('unhold')
                    ->label('Unfreeze')
                    ->icon('heroicon-o-lock-open')->color('gray')
                    ->form([Textarea::make('note')->required()])
                    ->visible(fn (EscrowTransaction $e) => auth()->user()->canMoveMoney() && $e->status === EscrowStatus::Disputed)
                    ->action(fn (EscrowTransaction $e, array $data) => self::run(
                        fn () => app(EscrowService::class)->unfreeze($e, auth()->user(), $data['note']), 'Unfrozen')),
                Action::make('ledger')->label('Details')->icon('heroicon-o-eye')->color('gray')
                    ->url(fn (EscrowTransaction $e) => EscrowTransactionResource::getUrl('view', ['record' => $e])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPayouts::route('/')];
    }

    /** True when this payout is a manual one waiting for the company bank transfer. */
    public static function isToPay(EscrowTransaction $e): bool
    {
        return $e->status === EscrowStatus::PayoutProcessing && $e->payout_driver === PayoutDriver::Manual;
    }

    /** Records a manual bank transfer. Used by "Mark as paid" and the CSV upload. */
    public static function markPaid(EscrowTransaction $e, string $utr, string $paidOn): void
    {
        $utr = strtoupper(trim($utr));
        app(EscrowService::class)->syncPayout($e, new PayoutResult(
            state: PayoutResult::PROCESSED,
            reference: (string) $e->payout_reference,
            rawStatus: ManualPayoutGateway::PAID,
            utr: $utr,
            mode: 'manual',
        ));
        \App\Support\Audit::record('escrow.paid_manually', $e,
            new: ['utr' => $utr, 'paid_on' => $paidOn, 'amount_minor' => $e->payableToHostMinor()]);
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
