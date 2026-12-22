<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Enums\PartnerStatus;
use App\Enums\UserRole;
use App\Filament\AdminNavigation;
use App\Filament\Resources\PartnerResource\Pages;
use App\Models\User;
use App\Services\Partners\PartnerService;
use App\Support\Audit;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Freelancer partners: the approval queue, their KYC and payout details, approve and suspend. */
class PartnerResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'partners';

    protected static ?string $modelLabel = 'partner';

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationGroup = AdminNavigation::PEOPLE;

    protected static ?string $navigationLabel = 'Freelancer partners';

    protected static ?int $navigationSort = 35;

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    /** Partners are added with "Create partner" on the list, not Filament's own form. */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        return ((string) self::getEloquentQuery()->where('partner_status', PartnerStatus::Pending)->count()) ?: null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('role', UserRole::Partner)->with('partnerProfile');
    }

    public static function table(Table $table): Table
    {
        $moderates = fn () => auth()->user()->canModerate();

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('hostReferrals')->withSum('rewardEntries', 'amount'))
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold')->description(fn (User $r) => $r->email),
                TextColumn::make('phone')->searchable()->placeholder('—')
                    ->description(fn (User $r) => $r->is_phone_verified ? 'Verified' : 'Not verified'),
                TextColumn::make('service_area')->label('City / area')->searchable()->placeholder('—'),
                TextColumn::make('partner_status')->label('Status')->badge()
                    ->formatStateUsing(fn (PartnerStatus $state) => $state->label())
                    ->color(fn (PartnerStatus $state) => match ($state) {
                        PartnerStatus::Approved => 'success',
                        PartnerStatus::Pending => 'warning',
                        PartnerStatus::Suspended => 'danger',
                    })
                    ->description(fn (User $r) => $r->partnerProfile?->review_note),
                TextColumn::make('referral_code')->label('Code')->copyable()->searchable()
                    ->description(fn (User $r) => $r->partner_status === PartnerStatus::Approved ? null : 'Not active'),
                TextColumn::make('payout')->label('Payout account')->placeholder('Not given')
                    ->state(fn (User $r) => $r->partnerProfile?->payoutLabel()),
                TextColumn::make('host_referrals_count')->label('Hosts')->alignCenter(),
                TextColumn::make('reward_entries_sum_amount')->label('Earned')->alignEnd()
                    ->state(fn (User $r) => '₹'.number_format((float) $r->reward_entries_sum_amount, 2)),
                TextColumn::make('created_at')->label('Joined')->since()->sortable()->toggleable(),
            ])
            ->actions([
                Action::make('details')
                    ->label('KYC and payout')->icon('heroicon-o-identification')->color('gray')
                    ->visible($moderates)
                    ->modalHeading(fn (User $record) => $record->name)
                    ->form(fn (User $record) => self::details($record))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close'),
                Action::make('approve')
                    ->label('Approve')->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn (User $record) => $moderates() && $record->partner_status !== PartnerStatus::Approved)
                    ->requiresConfirmation()
                    ->modalDescription('Their referral code starts working and we email it to them.')
                    ->action(function (User $record) {
                        app(PartnerService::class)->approve($record, auth()->user());
                        Notification::make()->title('Partner approved')->success()->send();
                    }),
                Action::make('suspendPartner')
                    ->label('Suspend')->icon('heroicon-o-no-symbol')->color('danger')
                    ->visible(fn (User $record) => $moderates() && $record->partner_status !== PartnerStatus::Suspended)
                    ->modalDescription('Their code stops working and new rewards wait for a decision. We email them the reason.')
                    ->form([Textarea::make('reason')->label('Reason')->required()->minLength(10)->maxLength(500)])
                    ->action(function (User $record, array $data) {
                        app(PartnerService::class)->suspend($record, auth()->user(), $data['reason']);
                        Notification::make()->title('Partner suspended')->success()->send();
                    }),
            ]);
    }

    /** Full PAN and account number, so each look is written to the audit log. */
    private static function details(User $partner): array
    {
        $profile = $partner->partnerProfile;
        $rows = array_filter(['PAN' => (string) $profile?->pan_encrypted] + ($profile?->transferDetails() ?? []));
        if ($rows === []) {
            return [Placeholder::make('none')->label('')->content('No PAN or payout account on file yet.')];
        }

        Audit::record('partner.kyc_viewed', $partner);

        return collect($rows)->map(fn (string $value, string $label) => Placeholder::make(str($label)->snake()->toString())
            ->label($label)->content($value))->values()->all();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPartners::route('/')];
    }
}
