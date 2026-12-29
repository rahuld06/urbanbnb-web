<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\AdminNavigation;
use App\Support\Settings;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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

    protected static ?string $navigationGroup = AdminNavigation::SETTINGS;

    protected static ?string $navigationLabel = 'Fees and timings';

    protected static ?int $navigationSort = 20;

    protected static string $view = 'filament.pages.fee-settings';

    /** Whole numbers saved exactly as typed. */
    private const PLAIN = ['partner_reward_inr', 'host_reward_inr', 'problem_report_hours', 'deposit_claim_hours',
        'payout_change_hold_hours', 'review_window_days', 'signup_min_photos',
        'cancel_flexible_full_hours', 'cancel_flexible_part_hours', 'cancel_flexible_part_percent',
        'cancel_moderate_full_hours', 'cancel_moderate_part_hours', 'cancel_moderate_part_percent',
        'cancel_strict_full_hours', 'cancel_strict_part_hours', 'cancel_strict_part_percent',
    ];

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->canMoveMoney() ?? false;
    }

    public function mount(): void
    {
        $current = Settings::current();

        $this->form->fill(array_intersect_key($current, array_flip(self::PLAIN)) + [
            'guest_service_fee_percent' => $current['guest_service_fee_bps'] / 100,
            'commission_percent' => $current['commission_rate_bps'] / 100,
            'release_delay_hours' => $current['release_delay_hours'],
            'release_after' => $current['release_after'] === 'check_in' ? 'check_in' : 'check_out',
            'gst_commission_payer' => $current['gst_commission_payer'] === 'host' ? 'host' : 'guest',
            'gst_tcs_percent' => ((int) $current['gst_tcs_bps']) / 100,
            'host_response_window_hours' => $current['host_response_window_hours'],
            'manual_review_threshold_rupees' => $current['manual_review_threshold_minor'] / 100,
            'min_listing_photos' => $current['min_listing_photos'],
            'fee_gst_percent' => ((int) $current['fee_gst_bps']) / 100,
            'gst_on_top_enabled' => (bool) $current['gst_on_top_enabled'],
            'gst_room_exempt_upto_rupees' => ((int) $current['gst_room_exempt_upto_minor']) / 100,
            'gst_room_mid_upto_rupees' => ((int) $current['gst_room_mid_upto_minor']) / 100,
            'gst_room_mid_percent' => ((int) $current['gst_room_mid_bps']) / 100,
            'gst_room_high_percent' => ((int) $current['gst_room_high_bps']) / 100,
            'pricing_engine_enabled' => (bool) $current['pricing_engine_enabled'],
            'pricing_global_min_rupees' => ((int) $current['pricing_global_min_minor']) / 100,
            'pricing_global_max_rupees' => ((int) $current['pricing_global_max_minor']) / 100,
            'pricing_min_percent_of_base' => (int) $current['pricing_min_percent_of_base'],
            'pricing_max_percent_of_base' => (int) $current['pricing_max_percent_of_base'],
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
                        Radio::make('release_after')
                            ->label('Release the host\'s money counting from')
                            ->options([
                                'check_out' => 'Check-out (the guest can report a problem until a day after leaving)',
                                'check_in' => 'Check-in (hosts are paid sooner)',
                            ])
                            ->helperText('New bookings only.')
                            ->required()->columnSpanFull(),
                        TextInput::make('release_delay_hours')
                            ->label('Hold funds for')
                            ->helperText('After check-out or check-in, as chosen above. The guest\'s window to raise a problem. 24 is what the site promises.')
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

                Section::make('Referral rewards')
                    ->description('Paid for each referred host once they are verified, have a first listing approved and you confirm it. '
                        .'New referrals only: each one keeps the amount it was promised at sign-up.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('partner_reward_inr')
                            ->label('Freelancer partner earns')
                            ->helperText('Per host, paid to their bank. Shown on the partner page.')
                            ->numeric()->integer()->prefix('₹')->required()->minValue(0)->maxValue(100000),
                        TextInput::make('host_reward_inr')
                            ->label('Host earns')
                            ->helperText('Per host they refer, added to their reward balance.')
                            ->numeric()->integer()->prefix('₹')->required()->minValue(0)->maxValue(100000),
                    ]),

                Section::make('Rules for stays and hosts')
                    ->description('These apply to current stays too. The website\'s written pages update by themselves where they use a code such as [problem_hours] (see Pages).')
                    ->columns(2)
                    ->schema([
                        TextInput::make('problem_report_hours')
                            ->label('Guests are asked to report problems within')
                            ->helperText('After check-in. This is what the site and emails say; a report is still accepted until the host is paid.')
                            ->numeric()->integer()->suffix('hours')->required()->minValue(1)->maxValue(168),
                        TextInput::make('deposit_claim_hours')
                            ->label('Hosts can claim against a deposit for')
                            ->helperText('After check-out. Then the deposit goes back to the guest.')
                            ->numeric()->integer()->suffix('hours')->required()->minValue(1)->maxValue(168),
                        TextInput::make('payout_change_hold_hours')
                            ->label('Pause payouts after a bank change for')
                            ->helperText('Protects a host whose account was broken into. At least 24.')
                            ->numeric()->integer()->suffix('hours')->required()->minValue(24)->maxValue(336),
                        TextInput::make('review_window_days')
                            ->label('Reviews can be written for')
                            ->helperText('After check-out, for guests and hosts.')
                            ->numeric()->integer()->suffix('days')->required()->minValue(7)->maxValue(90),
                        TextInput::make('signup_min_photos')
                            ->label('Photos required to apply as a host')
                            ->helperText('On the short application. A listing needs the number set above before review.')
                            ->numeric()->integer()->required()->minValue(1)->maxValue(10),
                    ]),

                Section::make('Cancellation policies')
                    ->description('Hosts pick one for each listing. New bookings only: bookings already made keep the terms the guest agreed to. '
                        .'Set "Part refund until" to 0 to give the part refund right up to check-in. 24 hours = 1 day. '
                        .'The fourth choice, full refund until arrival, never changes.')
                    ->columns(3)
                    ->schema([
                        TextInput::make('cancel_flexible_full_hours')->label('Flexible: full refund until')
                            ->numeric()->integer()->suffix('hours before')->required()->minValue(1)->maxValue(2160),
                        TextInput::make('cancel_flexible_part_hours')->label('Part refund until')
                            ->numeric()->integer()->suffix('hours before')->required()->minValue(0)->lt('cancel_flexible_full_hours')
                            ->validationMessages(['lt' => 'This must be closer to check-in than the full refund.']),
                        TextInput::make('cancel_flexible_part_percent')->label('Part refund')
                            ->numeric()->integer()->suffix('%')->required()->minValue(0)->maxValue(99),
                        TextInput::make('cancel_moderate_full_hours')->label('Moderate: full refund until')
                            ->numeric()->integer()->suffix('hours before')->required()->minValue(1)->maxValue(2160),
                        TextInput::make('cancel_moderate_part_hours')->label('Part refund until')
                            ->numeric()->integer()->suffix('hours before')->required()->minValue(0)->lt('cancel_moderate_full_hours')
                            ->validationMessages(['lt' => 'This must be closer to check-in than the full refund.']),
                        TextInput::make('cancel_moderate_part_percent')->label('Part refund')
                            ->numeric()->integer()->suffix('%')->required()->minValue(0)->maxValue(99),
                        TextInput::make('cancel_strict_full_hours')->label('Strict: full refund until')
                            ->numeric()->integer()->suffix('hours before')->required()->minValue(1)->maxValue(2160),
                        TextInput::make('cancel_strict_part_hours')->label('Part refund until')
                            ->numeric()->integer()->suffix('hours before')->required()->minValue(0)->lt('cancel_strict_full_hours')
                            ->validationMessages(['lt' => 'This must be closer to check-in than the full refund.']),
                        TextInput::make('cancel_strict_part_percent')->label('Part refund')
                            ->numeric()->integer()->suffix('%')->required()->minValue(0)->maxValue(99),
                    ]),

                Section::make('GST on top of the guest price')
                    ->description('Off: the guest service fee is GST-inclusive, as before. On: GST on our fee and GST on the stay '
                        .'are added to what the guest pays. '
                        .'Confirm rates with your accountant before turning on.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('gst_on_top_enabled')
                            ->label('Add GST on top for new bookings')
                            ->helperText('GST on our fee uses the "GST on our fees" rate above. Bookings already made are not changed.')
                            ->columnSpanFull(),
                        TextInput::make('gst_room_exempt_upto_rupees')
                            ->label('No room GST up to (per night)')
                            ->numeric()->prefix('₹')->required()->minValue(0),
                        TextInput::make('gst_room_mid_upto_rupees')
                            ->label('Lower rate up to (per night)')
                            ->numeric()->prefix('₹')->required()->minValue(0)->gte('gst_room_exempt_upto_rupees'),
                        TextInput::make('gst_room_mid_percent')
                            ->label('Lower room GST rate')
                            ->numeric()->suffix('%')->required()->minValue(0)->maxValue(28)->step(0.01),
                        TextInput::make('gst_room_high_percent')
                            ->label('Higher room GST rate (above that)')
                            ->numeric()->suffix('%')->required()->minValue(0)->maxValue(28)->step(0.01),
                        Radio::make('gst_commission_payer')
                            ->label('GST on the host commission is paid by')
                            ->options([
                                'guest' => 'The guest (added to "GST on platform fees")',
                                'host' => 'The host (taken from their payout)',
                            ])
                            ->required()->columnSpanFull(),
                        TextInput::make('gst_tcs_percent')
                            ->label('TCS from GST-registered hosts')
                            ->helperText('Hosts with a verified GSTIN get the room GST with their payout, less this % of the room price. '
                                .'Hosts without one: UrbanBnB keeps the room GST and pays it (s.9(5)).')
                            ->numeric()->suffix('%')->required()->minValue(0)->maxValue(5)->step(0.01),
                    ]),

                Section::make('Host pricing rules')
                    ->description('Hosts can set season, weekend and length-of-stay prices on the website. '
                        .'While this is off their rules are saved but every stay is priced at the nightly price.')
                    ->columns(2)
                    ->schema([
                        Toggle::make('pricing_engine_enabled')
                            ->label('Apply hosts\' pricing rules to new quotes')
                            ->helperText('Bookings already made keep their price.')
                            ->columnSpanFull(),
                        TextInput::make('pricing_global_min_rupees')
                            ->label('Never below')
                            ->helperText('Lowest nightly price any rule may produce. 0 = no floor.')
                            ->numeric()->prefix('₹')->required()->minValue(0),
                        TextInput::make('pricing_global_max_rupees')
                            ->label('Never above')
                            ->helperText('Highest nightly price any rule may produce. 0 = no ceiling.')
                            ->numeric()->prefix('₹')->required()->minValue(0),
                        TextInput::make('pricing_min_percent_of_base')
                            ->label('Lowest, as % of the host\'s nightly price')
                            ->numeric()->suffix('%')->required()->minValue(1)->maxValue(100),
                        TextInput::make('pricing_max_percent_of_base')
                            ->label('Highest, as % of the host\'s nightly price')
                            ->numeric()->suffix('%')->required()->minValue(100)->maxValue(1000),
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
        Settings::set('release_after', $data['release_after'] === 'check_in' ? 'check_in' : 'check_out', $adminId);
        Settings::set('gst_commission_payer', $data['gst_commission_payer'] === 'host' ? 'host' : 'guest', $adminId);
        Settings::set('gst_tcs_bps', (int) round(((float) $data['gst_tcs_percent']) * 100), $adminId);
        Settings::set('host_response_window_hours', (int) $data['host_response_window_hours'], $adminId);
        Settings::set('manual_review_threshold_minor', (int) round(((float) $data['manual_review_threshold_rupees']) * 100), $adminId);
        Settings::set('min_listing_photos', (int) $data['min_listing_photos'], $adminId);
        Settings::set('fee_gst_bps', (int) round(((float) $data['fee_gst_percent']) * 100), $adminId);

        foreach (self::PLAIN as $key) {
            Settings::set($key, (int) $data[$key], $adminId);
        }

        $gstWasOn = (bool) Settings::get('gst_on_top_enabled');
        Settings::set('gst_on_top_enabled', $data['gst_on_top_enabled'] ? 1 : 0, $adminId);
        Settings::set('gst_room_exempt_upto_minor', (int) round(((float) $data['gst_room_exempt_upto_rupees']) * 100), $adminId);
        Settings::set('gst_room_mid_upto_minor', (int) round(((float) $data['gst_room_mid_upto_rupees']) * 100), $adminId);
        Settings::set('gst_room_mid_bps', (int) round(((float) $data['gst_room_mid_percent']) * 100), $adminId);
        Settings::set('gst_room_high_bps', (int) round(((float) $data['gst_room_high_percent']) * 100), $adminId);
        if ($gstWasOn !== (bool) $data['gst_on_top_enabled']) {
            \App\Support\Audit::record($data['gst_on_top_enabled'] ? 'gst_on_top.enabled' : 'gst_on_top.disabled',
                label: 'GST on top of guest price');
        }

        $wasOn = (bool) Settings::get('pricing_engine_enabled');
        Settings::set('pricing_engine_enabled', $data['pricing_engine_enabled'] ? 1 : 0, $adminId);
        Settings::set('pricing_global_min_minor', (int) round(((float) $data['pricing_global_min_rupees']) * 100), $adminId);
        Settings::set('pricing_global_max_minor', (int) round(((float) $data['pricing_global_max_rupees']) * 100), $adminId);
        Settings::set('pricing_min_percent_of_base', (int) $data['pricing_min_percent_of_base'], $adminId);
        Settings::set('pricing_max_percent_of_base', (int) $data['pricing_max_percent_of_base'], $adminId);
        if ($wasOn !== (bool) $data['pricing_engine_enabled']) {
            \App\Support\Audit::record($data['pricing_engine_enabled'] ? 'pricing.enabled' : 'pricing.disabled',
                label: 'Host pricing rules');
        }

        Notification::make()->title('Saved. New bookings use these rates.')->success()->send();
    }
}
