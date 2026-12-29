<?php

declare(strict_types=1);

namespace App\Filament\Resources;

use App\Filament\AdminNavigation;
use App\Enums\HostStatus;
use App\Filament\Resources\HostProfileResource\Pages;
use App\Filament\Resources\HostProfileResource\RelationManagers;
use Filament\Infolists\Components\Section;
use Filament\Infolists\Components\Tabs;
use Filament\Infolists\Components\ViewEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use App\Models\HostProfile;
use App\Notifications\HostApplicationReviewed;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/** "Verification Queue": approving a host unlocks the host.approved middleware. */
class HostProfileResource extends Resource
{
    protected static ?string $model = HostProfile::class;

    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $navigationGroup = AdminNavigation::PEOPLE;

    protected static ?string $navigationLabel = 'Host applications';

    protected static ?int $navigationSort = 40;

    public static function getNavigationBadge(): ?string
    {
        $n = HostProfile::query()->where('status', HostStatus::PendingReview)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        $yesNo = fn (?bool $state) => $state ? 'Verified' : 'Not verified';
        $tone = fn (?bool $state) => $state ? 'success' : 'danger';

        return $infolist->schema([
            Tabs::make('Host dossier')->columnSpanFull()->persistTabInQueryString()->tabs([
                Tabs\Tab::make('Overview')->icon('heroicon-o-user')->schema([
                        Section::make('Applicant')->columns(3)->schema([
                            TextEntry::make('display_name')->label('Name guests see'),
                            TextEntry::make('user.name')->label('Legal name'),
                            TextEntry::make('user.email')->copyable(),
                            TextEntry::make('user.phone')->label('Phone')->placeholder('Not provided'),
                            TextEntry::make('created_at')->label('Applied')->since(),
                            TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => str($state->value)->headline()),
                            TextEntry::make('bio')->label('About')->placeholder('Not provided')->columnSpanFull()->prose(),
                        ]),
                        Section::make('Contact details')->columns(2)->schema([
                            TextEntry::make('user.phone')->label('Mobile')->placeholder('Not given')->badge()->copyable()
                                ->color(fn ($record) => $record->user->is_phone_verified ? 'success' : 'danger')
                                ->helperText(fn ($record) => $record->user->is_phone_verified ? 'Verified by SMS code' : 'Not verified'),
                            TextEntry::make('user.email')->label('Email')->badge()->copyable()
                                ->color(fn ($record) => ($record->user->is_email_verified || $record->user->email_verified_at) ? 'success' : 'danger')
                                ->helperText(fn ($record) => ($record->user->is_email_verified || $record->user->email_verified_at)
                                    ? 'Verified' : 'Not verified'),
                        ]),
                        Section::make('Activity')->columns(3)->schema([
                            TextEntry::make('user.listings_count')->label('Listings')
                                ->state(fn ($record) => $record->user->listings()->count()),
                            TextEntry::make('trust_score')->label('Trust score')->suffix('%'),
                            TextEntry::make('reviewer.name')->label('Last reviewed by')->placeholder('Nobody yet'),
                            TextEntry::make('rejection_reason')->label('Previous rejection')->placeholder('—')->columnSpanFull(),
                        ]),
                ]),
                Tabs\Tab::make('KYC documents')->icon('heroicon-o-identification')->schema([
                        Section::make('KYC documents')
                            ->description('Live photo first, then PAN, photo ID front and back, address proof, bank proof and property papers. Click a photo to enlarge it, click again to zoom.')
                            ->schema([
                                ViewEntry::make('kyc_gallery')->view('filament.infolists.kyc-gallery')->columnSpanFull(),
                            ]),
                ]),
                Tabs\Tab::make('Address and location')->icon('heroicon-o-map-pin')->schema([
                        Section::make('Property address and location')->columns(3)->schema([
                            TextEntry::make('property_address')->label('Address')->columnSpan(2)->placeholder('Not given')
                                ->state(fn (HostProfile $record) => implode(', ', array_filter([$record->property_address_line1,
                                    $record->property_locality, $record->property_city, $record->property_state, $record->property_pincode])) ?: null),
                            TextEntry::make('property_landmark')->label('Landmark')->placeholder('Not given'),
                            TextEntry::make('property_map')->label('Location')->placeholder('Not captured')->color('primary')
                                ->state(fn (HostProfile $record) => $record->propertyMapsUrl() ? 'Open in Google Maps ↗' : null)
                                ->url(fn (HostProfile $record) => $record->propertyMapsUrl())->openUrlInNewTab()
                                ->helperText(fn (HostProfile $record) => $record->property_latitude === null ? null
                                    : sprintf('%.6f, %.6f · %s%s', $record->property_latitude, $record->property_longitude,
                                        $record->property_location_source === 'pin' ? 'placed on the map' : 'phone GPS',
                                        $record->property_location_accuracy_m ? ' · ±'.$record->property_location_accuracy_m.' m' : '')),
                            TextEntry::make('property_location_captured_at')->label('Captured')->dateTime('j M Y, H:i')->placeholder('—'),
                            TextEntry::make('first_listing_address')->label('First listing address')->placeholder('No listing yet')
                                ->state(fn (HostProfile $record) => ($l = $record->user->listings()->oldest()->first())
                                    ? implode(', ', array_filter([$l->address_line1, $l->city, $l->state])) : null),
                        ]),
                ]),
                Tabs\Tab::make('Tax and legal')->icon('heroicon-o-scale')->schema([
                        Section::make('Identity and tax')->columns(3)->schema([
                            TextEntry::make('user.is_identity_verified')->label('KYC')->formatStateUsing($yesNo)->color($tone),
                            TextEntry::make('user.is_pan_verified')->label('PAN')->formatStateUsing($yesNo)->color($tone),
                            TextEntry::make('user.is_aadhaar_verified')->label('Aadhaar')->formatStateUsing($yesNo)->color($tone),
                            TextEntry::make('legal_name')->label('Legal name')->placeholder('Not given'),
                            TextEntry::make('host_relationship')->label('Role')->placeholder('Not given')
                                ->formatStateUsing(fn (?string $state) => \App\Http\Requests\HostOnboardingRequest::RELATIONSHIPS[$state] ?? $state),
                            TextEntry::make('business_type')->label('Business type')->placeholder('Not given')
                                ->formatStateUsing(fn (?string $state) => $state === 'proprietorship' ? 'Sole proprietorship' : 'Individual'),
                            TextEntry::make('pan_last4')->label('PAN')->placeholder('Not given')
                                ->formatStateUsing(fn (?string $state) => $state ? '••••••'.$state : null),
                            TextEntry::make('gstin')->label('GSTIN')->placeholder('Not provided')
                                ->helperText('Once verified, this host gets the room GST with their payout, less TCS.'),
                            TextEntry::make('is_gstin_verified')->label('GSTIN checked')->formatStateUsing($yesNo)->color($tone),
                            TextEntry::make('is_property_docs_verified')->label('Property documents')->formatStateUsing($yesNo)->color($tone),
                            TextEntry::make('user.date_of_birth')->label('Date of birth')->date('j M Y')->placeholder('Not given'),
                            TextEntry::make('residence_address')->label('Home address')->placeholder('Not given')
                                ->formatStateUsing(fn ($state, $record) => implode(', ', array_filter([$state, $record->residence_city, $record->residence_state, $record->residence_pincode]))),
                            TextEntry::make('id_document_type')->label('Photo ID')->placeholder('Not given')
                                ->formatStateUsing(fn (?string $state, $record) => (HostProfile::ID_TYPES[$state] ?? $state).' ending '.$record->id_number_last4),
                            TextEntry::make('live_photo')->label('Live photo')
                                ->state(fn ($record) => optional($record->verificationDocuments()->where('type', 'selfie')->latest()->first())->status)
                                ->helperText(fn ($record) => $record->verificationDocuments()->where('type', 'selfie')->latest()->first()?->locationLabel())
                                ->url(fn ($record) => $record->verificationDocuments()->where('type', 'selfie')->latest()->first()?->mapsUrl())
                                ->openUrlInNewTab()
                                ->formatStateUsing(fn ($state) => $state ? str($state instanceof \BackedEnum ? $state->value : $state)->headline() : null)
                                ->placeholder('Not sent'),
                            TextEntry::make('still_missing')->label('Still needed before approval')->columnSpanFull()
                                ->state(fn ($record) => ($m = app(\App\Services\Verification\VerificationService::class)->missing($record->user)) ? ucfirst(implode(', ', $m)) : 'Nothing — ready to approve')
                                ->color(fn ($record) => app(\App\Services\Verification\VerificationService::class)->missing($record->user) ? 'danger' : 'success'),
                        ]),
                ]),
                Tabs\Tab::make('Bank and payouts')->icon('heroicon-o-banknotes')->schema([
                        Section::make('Where payouts would go')->columns(3)->schema([
                            TextEntry::make('payout_method')->label('Method')->placeholder('Not added')
                                ->formatStateUsing(fn (?string $state) => $state === 'vpa' ? 'UPI' : 'Bank transfer'),
                            TextEntry::make('bank_account_holder')->label('Account name')->placeholder('—'),
                            TextEntry::make('bank_name')->label('Bank')->placeholder('—'),
                            TextEntry::make('bank_account_type')->label('Account type')->placeholder('—')
                                ->formatStateUsing(fn (?string $state) => $state ? ucfirst($state) : null),
                            TextEntry::make('bank_ifsc')->label('IFSC')->placeholder('—'),
                            TextEntry::make('bank_account_last4')->label('Account ending')->placeholder('—'),
                            TextEntry::make('bank_registered_name')->label('Name at the bank')->placeholder('Not checked yet')
                                ->helperText('From the ₹1 penny-drop. Should match the account name.'),
                            TextEntry::make('bank_validated_at')->label('Penny drop passed')->dateTime()->placeholder('Not yet'),
                        ]),
                        Section::make('Razorpay Route account')
                            ->description('Holds this host\'s share of each booking until release. Listings cannot go live until it is activated.')
                            ->visible(fn () => config('payments.payout_driver') === \App\Enums\PayoutDriver::RazorpayRoute->value)
                            ->columns(3)->schema([
                                TextEntry::make('razorpay_linked_account_id')->label('Linked account')->placeholder('Not opened')->copyable(),
                                TextEntry::make('razorpay_route_status')->label('Status')->badge()->placeholder('Not requested')
                                    ->formatStateUsing(fn (?string $state) => $state ? str($state)->headline() : null)
                                    ->color(fn (?string $state) => match ($state) {
                                        'activated' => 'success',
                                        'under_review', 'created' => 'warning',
                                        null => 'gray',
                                        default => 'danger',
                                    }),
                                TextEntry::make('razorpay_route_updated_at')->label('Updated')->since()->placeholder('—'),
                                TextEntry::make('razorpay_route_note')->label('Razorpay says')->placeholder('—')->columnSpanFull(),
                                TextEntry::make('route_missing')->label('Still needed before it can be opened')->columnSpanFull()
                                    ->state(fn (HostProfile $record) => implode(', ', \App\Services\Payments\Razorpay\RouteAccountService::missing($record)) ?: 'Nothing')
                                    ->visible(fn (HostProfile $record) => ! $record->razorpay_route_active),
                            ]),
                ]),
                Tabs\Tab::make('Onboarding form')->icon('heroicon-o-clipboard-document-list')->schema([
                        // Filled when the host used the multi-step onboarding form.
                        Section::make('Onboarding application')->columns(3)
                            ->visible(fn ($record) => $record->agreement_accepted_at !== null)
                            ->schema([
                                TextEntry::make('host_relationship')->label('Relationship to the property')
                                    ->formatStateUsing(fn (?string $state) => \App\Http\Requests\HostOnboardingRequest::RELATIONSHIPS[$state] ?? $state),
                                TextEntry::make('residence_city')->label('Lives in')
                                    ->formatStateUsing(fn ($state, $record) => trim($state.', '.$record->residence_state, ', ')),
                                TextEntry::make('property_type')->label('Property type')
                                    ->state(fn ($record) => \App\Http\Requests\HostOnboardingRequest::PROPERTY_TYPES[$record->onboarding['property_type'] ?? ''][0] ?? '—'),
                                TextEntry::make('first_listing')->label('Property listed')
                                    ->state(fn ($record) => $record->user->listings()->oldest()->first()?->title ?? '—')
                                    ->url(fn ($record) => ($l = $record->user->listings()->oldest()->first())
                                        ? ListingModerationResource::getUrl('view', ['record' => $l]) : null)
                                    ->color('primary'),
                                TextEntry::make('location_note')->label('Map location')
                                    ->state(fn ($record) => ($record->onboarding['location_approximate'] ?? false)
                                        ? 'Approximate — check and correct the pin' : 'From the host')
                                    ->color(fn ($record) => ($record->onboarding['location_approximate'] ?? false) ? 'warning' : null),
                                TextEntry::make('maps_link')->label('Google Maps link')
                                    ->state(fn ($record) => $record->onboarding['maps_url'] ?? null)
                                    ->url(fn ($record) => $record->onboarding['maps_url'] ?? null)->openUrlInNewTab()
                                    ->placeholder('Not given'),
                                TextEntry::make('bank_name')->label('Bank name (as typed)')
                                    ->state(fn ($record) => $record->onboarding['bank_name'] ?? null)->placeholder('—'),
                                TextEntry::make('agreement_name')->label('Signed as')
                                    ->helperText(fn ($record) => 'Terms version '.$record->agreement_version),
                                TextEntry::make('agreement_accepted_at')->label('Signed on')->dateTime('j M Y, H:i')
                                    ->helperText(fn ($record) => 'From IP '.$record->agreement_ip),
                            ]),
                ]),
            ]),
        ]);
    }

    /** Deleted accounts keep their records but are not shown here. */
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->whereHas('user', fn ($q) => $q->whereNull('users.deleted_at'));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->recordUrl(fn (HostProfile $record) => Pages\ReviewHostProfile::getUrl([$record]))
            ->defaultSort('created_at')
            ->columns([
                TextColumn::make('display_name')->searchable(),
                TextColumn::make('user.email')->searchable(),
                TextColumn::make('user.phone')->label('Phone')->searchable()->copyable()
                    ->placeholder('No phone')
                    ->description(fn (HostProfile $record) => $record->user?->phone
                        ? ($record->user->is_phone_verified ? 'Verified' : 'Not verified') : null),
                TextColumn::make('status')->badge()->color(fn (HostStatus $state) => match ($state) {
                    HostStatus::Approved => 'success',
                    HostStatus::PendingReview => 'warning',
                    default => 'danger',
                }),
                IconColumn::make('user.is_identity_verified')->label('KYC')->boolean(),
                IconColumn::make('is_property_docs_verified')->label('Deeds/NOC')->boolean(),
                TextColumn::make('kyc_progress')
                    ->label('KYC')
                    ->badge()
                    ->state(function (HostProfile $record) {
                        // Photo ID front and back, live photo, PAN, bank proof, property proof.
                        $required = ['government_id|front', 'government_id|back', 'selfie|front', 'pan|front', 'bank_proof|front'];
                        $approved = $record->verificationDocuments()->where('status', 'approved')->get(['type', 'side'])
                            ->map(fn ($d) => $d->type->value.'|'.($d->side ?? 'front'));
                        $done = collect($required)->filter(fn ($t) => $approved->contains($t))->count()
                            + ($approved->contains('property_ownership|front') || $approved->contains('noc|front') ? 1 : 0);
                        $waiting = $record->verificationDocuments()->where('status', 'pending')->count();

                        return $done.' of 6 verified'.($waiting ? ", {$waiting} waiting" : '');
                    })
                    ->color(fn (string $state) => str_starts_with($state, '6 of 6') ? 'success'
                        : (str_contains($state, 'waiting') ? 'warning' : 'gray')),
                TextColumn::make('bank_account_last4')->label('Payout account')
                    ->formatStateUsing(fn ($state, HostProfile $record) => \App\Services\Payments\Payouts\RazorpayXPayoutGateway::label($record))
                    ->description(fn (HostProfile $record) => $record->bank_registered_name ? 'Bank name: '.$record->bank_registered_name : null)
                    ->placeholder('Not added'),
                IconColumn::make('is_bank_mandate_verified')->label('Bank ✓')->boolean(),
                TextColumn::make('created_at')->since(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(HostStatus::cases())->mapWithKeys(fn ($c) => [$c->value => str($c->value)->headline()]))
                    ->default(HostStatus::PendingReview->value),
                TernaryFilter::make('phone')
                    ->label('Phone number')
                    ->trueLabel('Has a phone number')
                    ->falseLabel('No phone number')
                    ->queries(
                        true: fn ($query) => $query->whereHas('user', fn ($u) => $u->whereNotNull('phone')->where('phone', '!=', '')),
                        false: fn ($query) => $query->whereHas('user', fn ($u) => $u->whereNull('phone')->orWhere('phone', '')),
                    ),
            ])
            ->actions([
                Action::make('review')->label('Review documents')->icon('heroicon-o-eye')
                    ->url(fn (HostProfile $record) => Pages\ReviewHostProfile::getUrl([$record])),
                Action::make('approve')
                    ->color('success')->icon('heroicon-o-check')
                    ->requiresConfirmation()
                    ->visible(fn (HostProfile $record) => auth()->user()->canModerate() && $record->status !== HostStatus::Approved)
                    ->disabled(fn (HostProfile $record) => ! app(\App\Services\Verification\VerificationService::class)->isComplete($record->user))
                    ->tooltip(fn (HostProfile $record) => app(\App\Services\Verification\VerificationService::class)->isComplete($record->user)
                        ? null
                        : 'Still needed: '.implode(', ', app(\App\Services\Verification\VerificationService::class)->missing($record->user)))
                    ->action(function (HostProfile $record) {
                        $record->forceFill([
                            'status' => HostStatus::Approved,
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                            'rejection_reason' => null,
                        ])->save();

                        $record->user->notify(new HostApplicationReviewed(approved: true));
                        \App\Support\Audit::record('host.approved', $record->user);
                    }),
                Action::make('reject')
                    ->color('danger')->icon('heroicon-o-x-mark')
                    ->form([Textarea::make('reason')->required()->maxLength(500)])
                    ->visible(fn (HostProfile $record) => auth()->user()->canModerate() && $record->status === HostStatus::PendingReview)
                    ->action(function (HostProfile $record, array $data) {
                        $record->forceFill([
                            'status' => HostStatus::Rejected,
                            'reviewed_by' => auth()->id(),
                            'reviewed_at' => now(),
                            'rejection_reason' => $data['reason'],
                        ])->save();

                        $record->user->notify(new HostApplicationReviewed(
                            approved: false,
                            reason: $data['reason'],
                        ));
                        \App\Support\Audit::record('host.rejected', $record->user, reason: $data['reason']);
                    }),
                // Penny drop succeeded but the bank's name didn't match: human decision.
                Action::make('verifyBank')
                    ->label('Accept bank name')
                    ->icon('heroicon-o-building-library')
                    ->color('info')
                    ->requiresConfirmation()
                    ->modalDescription(fn (HostProfile $record) => "Bank says \"{$record->bank_registered_name}\"; host entered \"{$record->bank_account_holder}\". Accept?")
                    ->visible(fn (HostProfile $record) => auth()->user()->canMoveMoney() && $record->bank_registered_name !== null && $record->bank_validated_at === null)
                    ->action(fn (HostProfile $record) => $record->forceFill([
                        'bank_validated_at' => now(),
                        'is_bank_mandate_verified' => true,
                    ])->save()),
                // Manual payouts: no automatic ₹1 check, so a person confirms the details.
                Action::make('verifyBankManual')
                    ->label('Verify bank details')
                    ->icon('heroicon-o-building-library')->color('info')
                    ->visible(fn (HostProfile $record) => auth()->user()->canMoveMoney()
                        && config('payments.payout_driver') === \App\Enums\PayoutDriver::Manual->value
                        && $record->payout_method !== null
                        && $record->bank_validated_at === null)
                    ->modalHeading('Check this host\'s payout details')
                    ->modalDescription(function (HostProfile $record) {
                        \App\Support\Audit::record('host.bank_details_viewed', $record, label: $record->display_name);

                        return collect(\App\Services\Payments\Payouts\ManualPayoutGateway::transferDetails($record))
                            ->map(fn ($v, $k) => "{$k}: {$v}")->implode(' · ')
                            .'. Check the name matches the host (e.g. a ₹1 transfer from the company bank, or a cancelled cheque) before confirming.';
                    })
                    ->requiresConfirmation()
                    ->modalSubmitActionLabel('Details are correct')
                    ->action(function (HostProfile $record) {
                        $record->forceFill([
                            'bank_validated_at' => now(),
                            'is_bank_mandate_verified' => true,
                            'bank_registered_name' => $record->bank_account_holder,
                        ])->save();
                        \App\Support\Audit::record('host.bank_verified_manually', $record, label: $record->display_name);
                        \Filament\Notifications\Notification::make()
                            ->title('Bank details verified. Guests can now book this host once approved.')->success()->send();
                    }),
                Action::make('openRoute')
                    ->label(fn (HostProfile $record) => $record->razorpay_linked_account_id ? 'Retry Route setup' : 'Open Route account')
                    ->icon('heroicon-o-arrows-right-left')->color('info')
                    ->requiresConfirmation()
                    ->modalDescription('Sends this host\'s legal name, PAN and bank account to Razorpay to open their Route linked account.')
                    ->visible(fn (HostProfile $record) => auth()->user()->canMoveMoney()
                        && config('payments.payout_driver') === \App\Enums\PayoutDriver::RazorpayRoute->value
                        && ! $record->razorpay_route_active)
                    ->action(function (HostProfile $record) {
                        $result = \App\Services\Payments\Razorpay\RouteAccountService::make()->setUp($record);
                        \Filament\Notifications\Notification::make()->title($result['message'])
                            ->{$result['ok'] ? 'success' : 'danger'}()->send();
                    }),
                Action::make('refreshRoute')
                    ->label('Check Route status')
                    ->icon('heroicon-o-arrow-path')->color('gray')
                    ->visible(fn (HostProfile $record) => $record->razorpay_route_product_id !== null && ! $record->razorpay_route_active)
                    ->action(function (HostProfile $record) {
                        try {
                            $record = \App\Services\Payments\Razorpay\RouteAccountService::make()->refresh($record);
                            \Filament\Notifications\Notification::make()
                                ->title('Route status: '.str((string) $record->razorpay_route_status)->headline())->success()->send();
                        } catch (\App\Services\Payments\Razorpay\RazorpayException $e) {
                            \Filament\Notifications\Notification::make()->title('Razorpay: '.$e->getMessage())->danger()->send();
                        }
                    }),
                Action::make('suspend')
                    ->color('danger')->icon('heroicon-o-no-symbol')
                    ->requiresConfirmation()
                    ->visible(fn (HostProfile $record) => auth()->user()->canManageUsers() && $record->status === HostStatus::Approved)
                    ->action(fn (HostProfile $record) => $record->forceFill(['status' => HostStatus::Suspended])->save()),
            ]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\DocumentsRelationManager::class];
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListHostProfiles::route('/'),
            'view' => Pages\ReviewHostProfile::route('/{record}'),
        ];
    }
}
