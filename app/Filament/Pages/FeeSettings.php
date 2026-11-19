<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Support\Settings;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/**
 * Fees and escrow timings, editable without a deploy.
 * Existing bookings keep the rates they were created with.
 */
class FeeSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?string $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Fees and timings';

    protected static ?int $navigationSort = 90;

    protected static string $view = 'filament.pages.fee-settings';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->canMoveMoney() ?? false;
    }

    public function mount(): void
    {
        $current = Settings::current();

        $this->form->fill([
            'guest_service_fee_percent' => $current['guest_service_fee_bps'] / 100,
            'commission_percent' => $current['commission_rate_bps'] / 100,
            'release_delay_hours' => $current['release_delay_hours'],
            'host_response_window_hours' => $current['host_response_window_hours'],
            'manual_review_threshold_rupees' => $current['manual_review_threshold_minor'] / 100,
            'min_listing_photos' => $current['min_listing_photos'],
            'fee_gst_percent' => ((int) $current['fee_gst_bps']) / 100,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->statePath('data')
            ->schema([
                Section::make('What we charge')
                    ->description('New bookings only. Anything already booked keeps its original rates.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('guest_service_fee_percent')
                            ->label('Guest service fee')
                            ->helperText('Added on top of the nightly price and cleaning fee.')
                            ->numeric()->suffix('%')->required()->minValue(0)->maxValue(25)->step(0.01),
                        TextInput::make('commission_percent')
                            ->label('Host commission')
                            ->helperText('Deducted from the host payout.')
                            ->numeric()->suffix('%')->required()->minValue(0)->maxValue(30)->step(0.01),
                    ]),

                Section::make('Escrow timings')
                    ->columns(2)
                    ->schema([
                        TextInput::make('release_delay_hours')
                            ->label('Hold funds after check-in')
                            ->helperText('The guest\'s window to raise a problem. 24 is what the site promises.')
                            ->numeric()->suffix('hours')->required()->minValue(0)->maxValue(168),
                        TextInput::make('host_response_window_hours')
                            ->label('Host must answer within')
                            ->helperText('After this, the request expires and the guest is released. Keep it well under the payment authorisation window.')
                            ->numeric()->suffix('hours')->required()->minValue(1)->maxValue(120),
                        TextInput::make('manual_review_threshold_rupees')
                            ->label('Payouts above this need a human')
                            ->helperText('Larger payouts wait for an admin instead of going out automatically.')
                            ->numeric()->prefix('₹')->required()->minValue(0),
                        TextInput::make('min_listing_photos')
                            ->label('Photos required per listing')
                            ->numeric()->required()->minValue(1)->maxValue(20),
                        TextInput::make('fee_gst_percent')
                            ->label('GST on our fees')
                            ->helperText('Applied to the guest service fee and host commission on new invoices. Confirm the rate with your accountant.')
                            ->numeric()->suffix('%')->required()->minValue(0)->maxValue(30)->step(0.01),
                    ]),
            ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $adminId = auth()->id();

        Settings::set('guest_service_fee_bps', (int) round(((float) $data['guest_service_fee_percent']) * 100), $adminId);
        Settings::set('commission_rate_bps', (int) round(((float) $data['commission_percent']) * 100), $adminId);
        Settings::set('release_delay_hours', (int) $data['release_delay_hours'], $adminId);
        Settings::set('host_response_window_hours', (int) $data['host_response_window_hours'], $adminId);
        Settings::set('manual_review_threshold_minor', (int) round(((float) $data['manual_review_threshold_rupees']) * 100), $adminId);
        Settings::set('min_listing_photos', (int) $data['min_listing_photos'], $adminId);
        Settings::set('fee_gst_bps', (int) round(((float) $data['fee_gst_percent']) * 100), $adminId);

        Notification::make()->title('Saved. New bookings use these rates.')->success()->send();
    }
}
