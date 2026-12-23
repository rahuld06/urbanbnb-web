<?php

declare(strict_types=1);

namespace App\Filament\Resources\PartnerResource\Pages;

use App\Enums\PartnerStatus;
use App\Filament\Concerns\DownloadsCsv;
use App\Filament\Resources\PartnerResource;
use App\Http\Requests\PartnerRegistrationRequest;
use App\Models\User;
use App\Services\Partners\PartnerService;
use Filament\Actions\Action;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Str;

class ListPartners extends ListRecords
{
    use DownloadsCsv;

    protected static string $resource = PartnerResource::class;

    public function getTabs(): array
    {
        $status = fn (PartnerStatus $s) => fn ($query) => $query->where('partner_status', $s);

        return [
            'pending' => Tab::make('Waiting for approval')->modifyQueryUsing($status(PartnerStatus::Pending))
                ->badge(PartnerResource::getNavigationBadge()),
            'approved' => Tab::make('Approved')->modifyQueryUsing($status(PartnerStatus::Approved)),
            'suspended' => Tab::make('Suspended')->modifyQueryUsing($status(PartnerStatus::Suspended)),
            'all' => Tab::make('All'),
        ];
    }

    protected function getHeaderActions(): array
    {
        $rules = PartnerRegistrationRequest::payoutRules('nullable');
        $bank = fn (Get $get) => $get('payout_method') === 'bank_account';
        $upi = fn (Get $get) => $get('payout_method') === 'vpa';

        return [
            $this->downloadCsvAction(),
            Action::make('createPartner')
                ->label('Create partner')->icon('heroicon-o-user-plus')
                ->visible(fn () => auth()->user()?->canManageUsers() ?? false)
                ->modalDescription('For a field agent you already trust: approved at once, with a working referral code. '
                    .'They sign in with an SMS code on this number.')
                ->form([
                    TextInput::make('name')->label('Full name')->required()->minLength(2)->maxLength(120),
                    TextInput::make('phone')->label('Mobile number')->required()->prefix('+91')->placeholder('9876543210')
                        ->regex('/^[6-9]\d{9}$/')
                        ->rule(fn () => fn (string $attribute, $value, $fail) => User::withTrashed()->where('phone', '+91'.$value)->exists()
                            ? $fail('This number already belongs to an account.') : null)
                        ->validationMessages(['regex' => 'Enter a 10-digit Indian mobile number.']),
                    TextInput::make('email')->email()->required()->maxLength(190)
                        ->rule(fn () => fn (string $attribute, $value, $fail) => User::withTrashed()->where('email', Str::lower((string) $value))->exists()
                            ? $fail('This email already belongs to an account.') : null),
                    TextInput::make('service_area')->label('City / service area')->required()->maxLength(120),
                    Section::make('PAN and payout account (can be added later)')->collapsed()->schema([
                        TextInput::make('pan')->label('PAN')->regex('/^[A-Z]{5}\d{4}[A-Z]$/')
                            ->validationMessages(['regex' => 'Use capitals, like ABCDE1234F.']),
                        Select::make('payout_method')->options(['bank_account' => 'Bank transfer', 'vpa' => 'UPI'])->live(),
                        TextInput::make('account_holder')->label('Name on the account')->minLength(3)->maxLength(120)
                            ->visible(fn (Get $get) => filled($get('payout_method')))->required(),
                        TextInput::make('account_number')->visible($bank)->required()->rule('digits_between:9,18'),
                        TextInput::make('ifsc')->label('IFSC')->visible($bank)->required()->rule($rules['ifsc'][2])
                            ->validationMessages(['regex' => 'Use capitals, like SBIN0001234.']),
                        TextInput::make('vpa')->label('UPI ID')->visible($upi)->required()->rule($rules['vpa'][3]),
                    ]),
                ])
                ->action(function (array $data) {
                    $partner = app(PartnerService::class)->createApproved(['phone' => '+91'.$data['phone']] + $data, auth()->user());
                    Notification::make()->title('Partner created')->body('Their code is '.$partner->referral_code.'. We emailed it to them.')
                        ->success()->send();
                }),
        ];
    }
}
