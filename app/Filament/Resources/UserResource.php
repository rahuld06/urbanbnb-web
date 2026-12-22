<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Filament\Concerns\HasTabShortcuts;
use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** Accounts: suspend, restore, and decide what other admins may do. */
class UserResource extends Resource
{
    use HasTabShortcuts;

    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = AdminNavigation::PEOPLE;

    protected static ?string $navigationLabel = 'All accounts';

    protected static ?int $navigationSort = 60;

    protected static function tabShortcuts(): array
    {
        return [
            'guests' => ['label' => 'Guests', 'group' => AdminNavigation::PEOPLE, 'icon' => 'heroicon-o-user', 'sort' => 10],
            'hosts' => ['label' => 'Hosts', 'group' => AdminNavigation::PEOPLE, 'icon' => 'heroicon-o-key', 'sort' => 30],
            'admins' => ['label' => 'Admin team & roles', 'group' => AdminNavigation::SETTINGS, 'icon' => 'heroicon-o-shield-check', 'sort' => 40],
        ];
    }

    protected static ?string $recordTitleAttribute = 'name';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function table(Table $table): Table
    {
        $manages = fn () => auth()->user()->canManageUsers();

        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->withCount(['bookings', 'listings', 'deviceTokens'])
                ->with('socialAccounts'))
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold')
                    ->description(fn (User $record) => $record->email),
                TextColumn::make('phone')->searchable()->toggleable()->placeholder('—')
                    ->icon(fn (User $record) => $record->is_phone_verified ? 'heroicon-m-check-badge' : null)
                    ->iconColor('success')
                    ->description(fn (User $record) => $record->phone ? ($record->is_phone_verified ? 'Verified' : 'Not verified') : null),
                TextColumn::make('sign_in_with')->label('Signs in with')->badge()->toggleable()
                    ->state(fn (User $record) => self::signInMethods($record)),
                TextColumn::make('role')->badge()
                    ->formatStateUsing(fn (UserRole $state) => $state->value === 'admin'
                        ? 'Admin'
                        : str($state->value)->headline())
                    ->description(fn (User $record) => $record->isAdmin() ? $record->adminRole()->label() : null)
                    ->color(fn (UserRole $state) => match ($state) {
                        UserRole::Admin => 'danger',
                        UserRole::Host => 'warning',
                        UserRole::Partner => 'info',
                        UserRole::Customer => 'gray',
                    }),
                IconColumn::make('is_identity_verified')->label('KYC')->boolean(),
                TextColumn::make('bookings_count')->label('Trips')->alignCenter(),
                TextColumn::make('listings_count')->label('Places')->alignCenter(),
                TextColumn::make('suspended_at')->label('Status')
                    ->formatStateUsing(fn ($state) => $state ? 'Suspended' : 'Active')
                    ->badge()->color(fn ($state) => $state ? 'danger' : 'success')
                    ->description(fn (User $record) => $record->suspension_reason),
                TextColumn::make('created_at')->label('Joined')->since()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('role')->options(
                    collect(UserRole::cases())->mapWithKeys(fn ($c) => [$c->value => str($c->value)->headline()])
                ),
                TernaryFilter::make('suspended')
                    ->label('Suspended')
                    ->queries(
                        true: fn ($query) => $query->whereNotNull('suspended_at'),
                        false: fn ($query) => $query->whereNull('suspended_at'),
                    ),
            ])
            ->actions([
                \Filament\Tables\Actions\ViewAction::make()->label('Details'),

                Action::make('forgetDevices')
                    ->label('Stop push alerts')
                    ->icon('heroicon-o-device-phone-mobile')
                    ->color('gray')
                    ->visible(fn (User $record) => $manages() && $record->device_tokens_count > 0)
                    ->requiresConfirmation()
                    ->modalDescription('Removes every phone registered for push alerts on this account, e.g. after a lost phone. '
                        .'Phones register again the next time the person opens the app signed in.')
                    ->action(function (User $record) {
                        $n = $record->deviceTokens()->delete();
                        \App\Support\Audit::record('user.devices_removed', $record, new: ['devices' => $n]);
                        Notification::make()->title($n.' device(s) removed')->success()->send();
                    }),

                Action::make('suspend')
                    ->label('Suspend')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->visible(fn (User $record) => $manages() && ! $record->isSuspended() && $record->id !== auth()->id())
                    ->form([
                        Textarea::make('reason')
                            ->label('Reason')
                            ->helperText('Kept on the account record. Tell the person separately; hidden bans are not allowed under Indian IT rules.')
                            ->required()->minLength(10)->maxLength(500),
                    ])
                    ->action(function (User $record, array $data) {
                        $record->forceFill([
                            'is_active' => false,
                            'suspended_at' => now(),
                            'suspension_reason' => $data['reason'],
                            'suspended_by' => auth()->id(),
                        ])->save();
                        $record->tokens()->delete(); // signs them out of the apps immediately

                        \App\Support\Audit::record('user.suspended', $record, reason: $data['reason']);

                        Notification::make()->title('Account suspended')->success()->send();
                    }),

                Action::make('restore')
                    ->label('Restore')
                    ->icon('heroicon-o-arrow-path')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record) => $manages() && $record->isSuspended())
                    ->action(function (User $record) {
                        $record->forceFill([
                            'is_active' => true,
                            'suspended_at' => null,
                            'suspension_reason' => null,
                            'suspended_by' => null,
                        ])->save();

                        \App\Support\Audit::record('user.restored', $record);

                        Notification::make()->title('Account restored')->success()->send();
                    }),

                Action::make('deleteUser')
                    ->label('Delete')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(fn (User $record) => $manages() && ! $record->isAdmin() && $record->id !== auth()->id())
                    ->modalHeading(fn (User $record) => 'Delete '.$record->name.'?')
                    ->modalDescription(fn (User $record) => app(\App\Services\Users\DeleteUser::class)->hasHistory($record)
                        ? 'They have bookings or payments, which we must keep. Their name, email, phone, photo and sign-ins '
                            .'are erased, their listings are archived and they can no longer sign in. This cannot be undone.'
                        : 'They have no bookings or payments. The account, its documents and everything linked to it '
                            .'are removed for good. This cannot be undone.')
                    ->form([
                        \Filament\Forms\Components\TextInput::make('confirm')
                            ->label('Type DELETE to confirm')
                            ->required()
                            ->in(['DELETE'])
                            ->validationMessages(['in' => 'Type DELETE in capitals.']),
                        Textarea::make('reason')->label('Reason')->required()->minLength(5)->maxLength(500),
                    ])
                    ->modalSubmitActionLabel('Delete account')
                    ->action(function (User $record, array $data, Action $action) {
                        $service = app(\App\Services\Users\DeleteUser::class);
                        if ($why = $service->blocker($record, auth()->user())) {
                            Notification::make()->title('Not deleted')->body($why)->danger()->send();
                            $action->halt();
                        }

                        $label = $record->name.' ('.($record->email ?? $record->phone ?? '#'.$record->id).')';
                        \App\Support\Audit::record('user.deleted', $record, label: $label, reason: $data['reason']);
                        $how = $service->delete($record);

                        Notification::make()
                            ->title($how === 'removed' ? 'Account removed' : 'Account closed and personal details erased')
                            ->success()->send();
                    }),

                Action::make('adminRole')
                    ->label('Admin access')
                    ->icon('heroicon-o-key')
                    ->color('gray')
                    ->visible(fn (User $record) => $manages() && $record->isAdmin())
                    ->form([
                        Select::make('admin_role')
                            ->label('What may they do?')
                            ->options(collect(AdminRole::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()]))
                            ->helperText('Support agents can read and answer. Auditors also moderate. Only super admins move money.')
                            ->required(),
                    ])
                    ->fillForm(fn (User $record) => ['admin_role' => $record->adminRole()->value])
                    ->action(function (User $record, array $data) {
                        $record->forceFill(['admin_role' => $data['admin_role']])->save();

                        Notification::make()->title('Access updated')->success()->send();
                    }),
            ]);
    }

    /**
     * Everything support needs for "I can't log in" and "I get no alerts":
     * how the person signs in, whether their number is verified, which alert
     * channels are on, and which phones are registered for push.
     */
    public static function infolist(\Filament\Infolists\Infolist $infolist): \Filament\Infolists\Infolist
    {
        $yes = fn (bool $on) => $on ? 'On' : 'Off';

        return $infolist->schema([
            \Filament\Infolists\Components\Section::make('Account')->columns(3)->schema([
                \Filament\Infolists\Components\TextEntry::make('name'),
                \Filament\Infolists\Components\TextEntry::make('email')->copyable()
                    ->helperText(fn (User $r) => $r->email_verified_at ? 'Email verified' : 'Email not verified'),
                \Filament\Infolists\Components\TextEntry::make('phone')->copyable()->placeholder('—')
                    ->helperText(fn (User $r) => $r->phone ? ($r->is_phone_verified ? 'Phone verified' : 'Phone not verified, so no SMS or WhatsApp') : null),
                \Filament\Infolists\Components\TextEntry::make('sign_in_with')->label('Signs in with')->badge()
                    ->state(fn (User $r) => self::signInMethods($r)),
                \Filament\Infolists\Components\TextEntry::make('guest_rating_avg')->label('Rating from hosts')
                    ->state(fn (User $r) => $r->guest_rating_count
                        ? number_format((float) $r->guest_rating_avg, 2).' from '.$r->guest_rating_count.' review(s)'
                        : 'No reviews yet'),
                \Filament\Infolists\Components\TextEntry::make('created_at')->label('Joined')->date('j M Y'),
            ]),
            \Filament\Infolists\Components\Section::make('Google and phone sign-ins')
                ->description('Linked through Firebase. Empty means email and password only.')
                ->schema([
                    \Filament\Infolists\Components\RepeatableEntry::make('socialAccounts')->label('')->columns(3)
                        ->schema([
                            \Filament\Infolists\Components\TextEntry::make('provider')->label('Method')
                                ->formatStateUsing(fn ($state) => $state === 'phone' ? 'Phone (SMS)' : 'Google'),
                            \Filament\Infolists\Components\TextEntry::make('email')->label('Account')
                                ->state(fn ($record) => $record->email ?? $record->phone ?? '—'),
                            \Filament\Infolists\Components\TextEntry::make('last_login_at')->label('Last used')
                                ->since()->placeholder('Never'),
                        ])
                        ->placeholder('None linked'),
                ]),
            \Filament\Infolists\Components\Section::make('Alerts')->columns(3)->schema([
                \Filament\Infolists\Components\TextEntry::make('alerts_push')->label('Push')
                    ->state(fn (User $r) => $yes($r->wantsChannel('push'))),
                \Filament\Infolists\Components\TextEntry::make('alerts_sms')->label('SMS')
                    ->state(fn (User $r) => $yes($r->wantsChannel('sms'))),
                \Filament\Infolists\Components\TextEntry::make('alerts_whatsapp')->label('WhatsApp')
                    ->state(fn (User $r) => $yes($r->wantsChannel('whatsapp'))),
                \Filament\Infolists\Components\RepeatableEntry::make('deviceTokens')->label('Phones registered for push')
                    ->columnSpanFull()->columns(4)
                    ->schema([
                        \Filament\Infolists\Components\TextEntry::make('platform')->badge(),
                        \Filament\Infolists\Components\TextEntry::make('device_name')->label('Device')->placeholder('—'),
                        \Filament\Infolists\Components\TextEntry::make('app_version')->label('App version')->placeholder('—'),
                        \Filament\Infolists\Components\TextEntry::make('last_seen_at')->label('Last seen')->since(),
                    ])
                    ->placeholder('None, so no push alerts reach this person'),
            ]),
        ]);
    }

    /** "Email", "Google", "Phone" — every way this person can sign in. */
    public static function signInMethods(User $user): array
    {
        $methods = $user->password ? ['Email'] : [];
        foreach ($user->socialAccounts as $account) {
            $methods[] = $account->provider === 'phone' ? 'Phone' : 'Google';
        }

        return array_values(array_unique($methods)) ?: ['—'];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListUsers::route('/')];
    }
}
