<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Resources\SecurityDepositResource\Pages;
use App\Models\EscrowTransaction;
use App\Services\Deposits\DepositService;
use App\Support\Audit;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Security deposits: the claims hosts make on the website, and the decisions
 * that used to need `php artisan deposits:run --resolve`.
 *
 * Every decision goes through DepositService, so the money rules are the same
 * as the command line: the guest's share is refunded first, the host's share
 * is recorded as owed and paid by hand, then marked paid here.
 */
class SecurityDepositResource extends Resource
{
    protected static ?string $model = EscrowTransaction::class;

    protected static ?string $slug = 'security-deposits';

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = AdminNavigation::BOOKINGS;

    protected static ?string $navigationLabel = 'Security deposits';

    protected static ?string $modelLabel = 'security deposit';

    protected static ?int $navigationSort = 50;

    protected static ?string $recordTitleAttribute = 'reference';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->canModerate() ?? false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('deposit_minor', '>', 0)
            ->with(['booking.listing', 'customer', 'host']);
    }

    /** Claims waiting for a decision, shown as a badge in the menu. */
    public static function getNavigationBadge(): ?string
    {
        $open = EscrowTransaction::query()->where('deposit_status', 'claimed')->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('deposit_claimed_at', 'desc')
            ->columns([
                TextColumn::make('reference')->label('Escrow ID')->searchable()->copyable()->weight('bold')
                    ->description(fn (EscrowTransaction $r) => $r->booking->listing->title),
                TextColumn::make('customer.name')->label('Guest')->searchable()
                    ->description(fn (EscrowTransaction $r) => 'Out '.$r->booking->check_out_date->format('j M')),
                TextColumn::make('host.name')->label('Host')->searchable(),
                TextColumn::make('deposit_minor')->label('Deposit')->alignEnd()
                    ->formatStateUsing(fn (int $state) => self::money($state)),
                TextColumn::make('deposit_status')->label('Status')->badge()
                    ->formatStateUsing(fn (?string $state) => self::statusLabel($state))
                    ->color(fn (?string $state) => match ($state) {
                        'claimed' => 'danger',
                        'held' => 'warning',
                        'settled', 'returned' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('deposit_claim_minor')->label('Claimed')->alignEnd()->placeholder('—')
                    ->formatStateUsing(fn (?int $state) => $state ? self::money($state) : null),
                TextColumn::make('deposit_claim_reason')->label('Host\'s reason')->limit(60)->wrap()->placeholder('—'),
                TextColumn::make('deposit_awarded_minor')->label('Awarded to host')->alignEnd()->placeholder('—')
                    ->formatStateUsing(fn (?int $state) => $state ? self::money($state) : null)
                    ->description(fn (EscrowTransaction $r) => $r->deposit_awarded_minor > 0
                        ? ($r->deposit_award_paid_at ? 'Paid '.$r->deposit_award_paid_at->format('j M') : 'Not paid yet')
                        : null),
                TextColumn::make('deposit_claimed_at')->label('Claimed on')->since()->sortable()->toggleable(),
            ])
            ->actions([
                ViewAction::make()->label('Details'),

                Action::make('decide')
                    ->label('Decide claim')
                    ->icon('heroicon-o-scale')
                    ->color('warning')
                    ->visible(fn (EscrowTransaction $r) => $r->deposit_status === 'claimed' && auth()->user()->canMoveMoney())
                    ->modalHeading(fn (EscrowTransaction $r) => 'Deposit claim on '.$r->reference)
                    ->form(fn (EscrowTransaction $r) => [
                        Placeholder::make('claim')
                            ->label('What the host says')
                            ->content(new HtmlString(e(self::money($r->deposit_claim_minor)).' claimed of a '
                                .e(self::money($r->deposit_minor)).' deposit.<br>'.nl2br(e((string) $r->deposit_claim_reason)))),
                        TextInput::make('award_rupees')
                            ->label('Award to the host')
                            ->helperText('The rest of the deposit is refunded to the guest straight away. 0 = the guest gets it all back.')
                            ->numeric()->prefix('₹')->required()->minValue(0)
                            ->maxValue($r->deposit_claim_minor / 100)
                            ->default($r->deposit_claim_minor / 100),
                        Textarea::make('note')
                            ->label('Reason for the decision')
                            ->helperText('Kept in the escrow ledger.')
                            ->required()->minLength(10)->maxLength(250),
                    ])
                    ->action(function (EscrowTransaction $record, array $data) {
                        self::run(function () use ($record, $data) {
                            $award = (int) round(((float) $data['award_rupees']) * 100);
                            $e = app(DepositService::class)->resolve($record, auth()->user(), $award, $data['note']);
                            Audit::record('deposit.resolved', $e, new: [
                                'awarded_minor' => $e->deposit_awarded_minor,
                                'returned_minor' => $e->deposit_returned_minor,
                            ], reason: $data['note']);

                            return $e->deposit_awarded_minor > 0
                                ? 'Settled. '.self::money($e->deposit_awarded_minor).' is owed to the host: pay it, then press "Mark award paid".'
                                : 'Settled. The full deposit is going back to the guest.';
                        });
                    }),

                Action::make('markPaid')
                    ->label('Mark award paid')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (EscrowTransaction $r) => $r->deposit_awarded_minor > 0
                        && $r->deposit_award_paid_at === null && auth()->user()->canMoveMoney())
                    ->requiresConfirmation()
                    ->modalDescription(fn (EscrowTransaction $r) => 'Confirm you have sent '.self::money($r->deposit_awarded_minor)
                        .' to '.$r->host->name.'. This only records the payment; it does not send money.')
                    ->form([
                        TextInput::make('utr')->label('Bank reference (UTR)')->maxLength(40),
                    ])
                    ->action(function (EscrowTransaction $record, array $data) {
                        self::run(function () use ($record, $data) {
                            $record->forceFill(['deposit_award_paid_at' => now()])->save();
                            Audit::record('deposit.award_paid', $record,
                                new: ['amount_minor' => $record->deposit_awarded_minor, 'utr' => $data['utr'] ?? null]);

                            return 'Recorded as paid to the host.';
                        });
                    }),

                Action::make('returnNow')
                    ->label('Return to guest now')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->visible(fn (EscrowTransaction $r) => $r->deposit_status === 'held' && auth()->user()->canMoveMoney())
                    ->requiresConfirmation()
                    ->modalDescription(fn (EscrowTransaction $r) => 'Refund the full '.self::money($r->deposit_minor)
                        .' deposit to the guest before the host\'s claim window closes. The host can no longer claim.')
                    ->form([Textarea::make('reason')->required()->minLength(10)->maxLength(250)])
                    ->action(function (EscrowTransaction $record, array $data) {
                        self::run(function () use ($record, $data) {
                            app(DepositService::class)->returnHeld($record, auth()->user(), 'returned_by_admin');
                            Audit::record('deposit.returned_early', $record, reason: $data['reason']);

                            return 'Deposit returned to the guest.';
                        });
                    }),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Section::make('Booking')->columns(3)->schema([
                TextEntry::make('reference')->label('Escrow ID')->copyable(),
                TextEntry::make('booking.reference')->label('Booking')->copyable(),
                TextEntry::make('booking.listing.title')->label('Place'),
                TextEntry::make('customer.name')->label('Guest'),
                TextEntry::make('host.name')->label('Host'),
                TextEntry::make('booking.check_out_date')->label('Check-out')->date('j M Y'),
            ]),
            Section::make('Deposit')->columns(3)->schema([
                TextEntry::make('deposit_minor')->label('Deposit paid')->formatStateUsing(fn ($state) => self::money((int) $state)),
                TextEntry::make('deposit_status')->label('Status')->badge()->formatStateUsing(fn ($state) => self::statusLabel($state)),
                TextEntry::make('outstanding')->label('Still held')
                    ->state(fn (EscrowTransaction $r) => self::money($r->depositOutstandingMinor())),
                TextEntry::make('deposit_claim_minor')->label('Host claimed')->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state ? self::money((int) $state) : null),
                TextEntry::make('deposit_claimed_at')->label('Claimed on')->dateTime('j M Y, H:i')->placeholder('—'),
                TextEntry::make('deposit_claim_reason')->label('Host\'s reason')->placeholder('—')->columnSpanFull(),
                TextEntry::make('deposit_awarded_minor')->label('Awarded to host')->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state ? self::money((int) $state) : null),
                TextEntry::make('deposit_returned_minor')->label('Returned to guest')->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state ? self::money((int) $state) : null),
                TextEntry::make('deposit_award_paid_at')->label('Award paid on')->dateTime('j M Y')->placeholder('—'),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSecurityDeposits::route('/'),
        ];
    }

    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'held' => 'Held',
            'claimed' => 'Claim to decide',
            'settled' => 'Settled',
            'returned' => 'Returned',
            default => $status ? str($status)->headline()->toString() : '—',
        };
    }

    private static function money(int $minor): string
    {
        return \Illuminate\Support\Number::currency($minor / 100, 'INR', 'en_IN');
    }

    /** @param callable(): string $fn */
    private static function run(callable $fn): void
    {
        try {
            $message = $fn();
            Notification::make()->title($message)->success()->send();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Could not complete that')->body($e->getMessage())->danger()->send();
        }
    }
}
