<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Enums\PartnerStatus;
use App\Enums\ReferralStatus;
use App\Filament\AdminNavigation;
use App\Filament\Resources\HostReferralResource\Pages;
use App\Models\HostReferral;
use App\Services\Payments\Payouts\ManualPayoutGateway;
use App\Services\Referrals\ReferralRewards;
use App\Support\Audit;
use Closure;
use DomainException;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Who referred which host, what it earned, and whether it has been paid. */
class HostReferralResource extends Resource
{
    protected static ?string $model = HostReferral::class;

    protected static ?string $slug = 'host-referrals';

    protected static ?string $modelLabel = 'host referral';

    protected static ?string $navigationIcon = 'heroicon-o-gift';

    protected static ?string $navigationGroup = AdminNavigation::FINANCE;

    protected static ?string $navigationLabel = 'Host referrals';

    protected static ?int $navigationSort = 25;

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function getNavigationBadge(): ?string
    {
        return ((string) HostReferral::query()->where('status', ReferralStatus::Qualified)->count()) ?: null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['referrer.partnerProfile', 'referrer.hostProfile', 'referredHost', 'ledgerEntry']);
    }

    /** Said before approving, so a reward is not given to a blocked referrer by accident. */
    private static function referrerWarning(HostReferral $record): string
    {
        $referrer = $record->referrer;

        return $referrer->trashed() || $referrer->isSuspended()
            || ($record->referrer_role === 'partner' && $referrer->partner_status !== PartnerStatus::Approved)
            ? 'Careful: this referrer is suspended, deleted or not an approved partner. ' : '';
    }

    public static function table(Table $table): Table
    {
        $money = fn () => auth()->user()->canMoveMoney();

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('referrer.name')->label('Referrer')->searchable()->weight('bold')
                    ->description(fn (HostReferral $r) => $r->referrer->email),
                TextColumn::make('referrer_role')->label('Role')->badge()->formatStateUsing(fn (string $state) => ucfirst($state))
                    ->color(fn (string $state) => $state === 'partner' ? 'info' : 'gray'),
                TextColumn::make('referral_code_used')->label('Code')->searchable()->copyable(),
                TextColumn::make('referredHost.name')->label('Referred host')->searchable()
                    ->description(fn (HostReferral $r) => $r->referredHost->email),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (ReferralStatus $state) => $state === ReferralStatus::Qualified ? 'Waiting for approval' : ucfirst($state->value))
                    ->color(fn (ReferralStatus $state) => match ($state) {
                        ReferralStatus::Pending => 'gray',
                        ReferralStatus::Qualified => 'warning',
                        ReferralStatus::Rewarded => 'success',
                        ReferralStatus::Rejected => 'danger',
                    }),
                TextColumn::make('reward_amount')->label('Reward')->alignEnd()
                    ->formatStateUsing(fn ($state) => '₹'.number_format((float) $state, 2))
                    ->description(fn (HostReferral $r) => $r->reward_type === 'bank_payout' ? 'Bank payout' : 'Wallet credit'),
                TextColumn::make('paid')->label('Paid')->placeholder('—')
                    ->state(fn (HostReferral $r) => match (true) {
                        $r->ledgerEntry === null => null,
                        $r->ledgerEntry->paid_at === null => 'To pay',
                        default => $r->ledgerEntry->paid_at->timezone('Asia/Kolkata')->format('j M Y').' · '.$r->ledgerEntry->payout_reference,
                    }),
                TextColumn::make('created_at')->label('Signed up')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options([
                    'pending' => 'Pending', 'qualified' => 'Waiting for approval', 'rewarded' => 'Rewarded', 'rejected' => 'Rejected',
                ]),
                SelectFilter::make('referrer_role')->label('Referrer role')->options(['host' => 'Host', 'partner' => 'Partner']),
            ])
            ->actions([
                Action::make('approveReferral')
                    ->label('Approve')->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (HostReferral $record) => $money() && in_array($record->status, [ReferralStatus::Qualified, ReferralStatus::Rejected], true))
                    ->requiresConfirmation()
                    ->modalDescription(fn (HostReferral $record) => self::referrerWarning($record).'₹'.number_format((float) $record->reward_amount, 2)
                        .' is added to '.$record->referrer->name.'\'s reward balance and we email them.')
                    ->action(fn (HostReferral $record) => self::run(fn () => app(ReferralRewards::class)->approve($record), 'Reward credited')),
                Action::make('rejectReferral')
                    ->label('Reject')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (HostReferral $record) => $money() && in_array($record->status, [ReferralStatus::Pending, ReferralStatus::Qualified], true))
                    ->form([Textarea::make('reason')->label('Reason (kept in the audit log)')->required()->minLength(5)->maxLength(500)])
                    ->action(fn (HostReferral $record, array $data) => self::run(
                        fn () => app(ReferralRewards::class)->reject($record, $data['reason']), 'Referral rejected')),
                Action::make('markRewardPaid')
                    ->label('Mark as paid')->icon('heroicon-o-banknotes')->color('success')
                    ->visible(fn (HostReferral $record) => $money() && $record->ledgerEntry !== null && $record->ledgerEntry->paid_at === null)
                    ->modalHeading(fn (HostReferral $record) => 'Pay ₹'.number_format((float) $record->reward_amount, 2).' to '.$record->referrer->name)
                    ->form(fn (HostReferral $record) => [
                        Placeholder::make('to')->label('Transfer to')->content(fn () => self::transferTo($record)),
                        TextInput::make('reference')->label('UTR / bank reference')->required()->minLength(6)->maxLength(40),
                    ])
                    ->action(fn (HostReferral $record, array $data) => self::run(
                        fn () => app(ReferralRewards::class)->markPaid($record, $data['reference']), 'Marked as paid')),
            ]);
    }

    private static function transferTo(HostReferral $referral): string
    {
        $referrer = $referral->referrer;
        $details = match (true) {
            $referrer->isPartner() => $referrer->partnerProfile?->transferDetails() ?? [],
            $referrer->hostProfile !== null => ManualPayoutGateway::transferDetails($referrer->hostProfile),
            default => [],
        };
        if ($details === []) {
            return 'No payout details on file.';
        }
        Audit::record('referral.bank_details_viewed', $referrer, label: $referral->referral_code_used);

        return collect($details)->map(fn ($v, $k) => "{$k}: {$v}")->implode(' · ');
    }

    private static function run(Closure $work, string $done): void
    {
        try {
            $work();
            Notification::make()->title($done)->success()->send();
        } catch (DomainException $e) {
            Notification::make()->title('Nothing changed')->body($e->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListHostReferrals::route('/')];
    }
}
