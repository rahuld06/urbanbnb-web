<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\AdminNavigation;
use App\Support\Settings;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * The number, WhatsApp and inbox shown to every guest and host, plus the
 * company details printed on invoices. Changes apply everywhere immediately;
 * invoices already issued keep the details they were issued with.
 */
class ContactSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-phone';

    protected static ?string $navigationGroup = AdminNavigation::SETTINGS;

    protected static ?string $navigationLabel = 'Contact and company';

    protected static ?int $navigationSort = 10;

    protected static string $view = 'filament.pages.contact-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->canManageUsers() ?? false;
    }

    public function mount(): void
    {
        $current = Settings::current();

        $this->form->fill([
            'support_phone' => $current['support_phone'],
            'support_whatsapp' => $current['support_whatsapp'],
            'guest_support_email' => $current['guest_support_email'],
            'host_support_email' => $current['host_support_email'],
            'support_hours' => $current['support_hours'],
            'grievance_name' => $current['grievance_name'],
            'grievance_designation' => $current['grievance_designation'],
            'grievance_email' => $current['grievance_email'],
            'grievance_phone' => $current['grievance_phone'],
            'alert_email' => $current['alert_email'],
            'guest_app_on_play' => (bool) $current['guest_app_on_play'],
            'host_app_on_play' => (bool) $current['host_app_on_play'],
            'company_legal_name' => $current['company_legal_name'],
            'company_address' => $current['company_address'],
            'company_gstin' => $current['company_gstin'],
            'company_pan' => $current['company_pan'],
            'company_cin' => $current['company_cin'],
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('How customers reach us')
                    ->description('Shown on listings, trips, the help page and the footer. Guests and hosts never see each other\'s numbers.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('support_phone')
                            ->label('Phone number, as displayed')
                            ->placeholder('+91 80 4718 2200')
                            ->required()->maxLength(30),
                        TextInput::make('support_whatsapp')
                            ->label('WhatsApp number')
                            ->helperText('Digits only, with country code, no plus or spaces. This builds the wa.me link.')
                            ->placeholder('918047182200')
                            ->required()
                            ->rule('regex:/^\d{8,15}$/'),
                        TextInput::make('guest_support_email')
                            ->label('Guest support inbox')
                            ->email()->required()->maxLength(190),
                        TextInput::make('host_support_email')
                            ->label('Host and partner support inbox')
                            ->email()->required()->maxLength(190),
                        TextInput::make('support_hours')
                            ->label('When we answer')
                            ->placeholder('9am to 9pm IST, every day')
                            ->required()->maxLength(100),
                    ]),

                Section::make('Grievance officer')
                    ->description('Shown on the grievance officer page. Must be a real person living in India.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('grievance_name')->label('Name')->maxLength(120),
                        TextInput::make('grievance_designation')->label('Designation')->maxLength(120),
                        TextInput::make('grievance_email')->label('Email')->email()->maxLength(190),
                        TextInput::make('grievance_phone')->label('Phone (optional)')->maxLength(30),
                    ]),

                Section::make('Alerts and apps')
                    ->columns(2)
                    ->schema([
                        TextInput::make('alert_email')
                            ->label('Send problem alerts to')
                            ->helperText('Failed payouts and website health problems. Not shown to anyone else.')
                            ->email()->maxLength(190)->columnSpanFull(),
                        Toggle::make('guest_app_on_play')
                            ->label('Guest app is on Google Play')
                            ->helperText('Turn on only once it is published: the footer then links to it.'),
                        Toggle::make('host_app_on_play')
                            ->label('Host app is on Google Play')
                            ->helperText('Turn on only once it is published: the footer then links to it.'),
                    ]),

                Section::make('Printed on invoices')
                    ->description('Documents already issued keep whatever was correct at the time.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('company_legal_name')->label('Registered name')->required()->maxLength(160),
                        TextInput::make('company_address')->label('Registered address')->required()->maxLength(255),
                        TextInput::make('company_gstin')->label('GSTIN')
                            ->helperText('Leave empty until you are registered. Invoices then omit it.')
                            ->maxLength(15)
                            ->rule('nullable|regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'),
                        TextInput::make('company_pan')->label('PAN')->maxLength(10)
                            ->rule('nullable|regex:/^[A-Z]{5}\d{4}[A-Z]$/'),
                        TextInput::make('company_cin')->label('CIN')->maxLength(21),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $adminId = auth()->id();

        foreach ($data as $key => $value) {
            Settings::set($key, is_bool($value) ? (int) $value : $value, $adminId);
        }

        Notification::make()->title('Saved. The new details are live across the site.')->success()->send();
    }
}
