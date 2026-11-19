<?php

declare(strict_types=1);

namespace App\Filament\Resources;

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
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Users';

    protected static ?string $navigationLabel = 'Accounts';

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
            ->modifyQueryUsing(fn ($query) => $query->withCount(['bookings', 'listings']))
            ->columns([
                TextColumn::make('name')->searchable()->weight('bold')
                    ->description(fn (User $record) => $record->email),
                TextColumn::make('role')->badge()
                    ->formatStateUsing(fn (UserRole $state) => $state->value === 'admin'
                        ? 'Admin'
                        : str($state->value)->headline())
                    ->description(fn (User $record) => $record->isAdmin() ? $record->adminRole()->label() : null)
                    ->color(fn (UserRole $state) => match ($state) {
                        UserRole::Admin => 'danger',
                        UserRole::Host => 'warning',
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

    public static function getPages(): array
    {
        return ['index' => Pages\ListUsers::route('/')];
    }
}
