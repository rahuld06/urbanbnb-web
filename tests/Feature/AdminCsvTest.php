<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\EscrowStatus;
use App\Enums\UserRole;
use App\Filament\Pages\CalendarAdmin;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources;
use App\Filament\Resources\PayoutResource;
use App\Filament\Resources\PayoutResource\Pages\ListPayouts;
use App\Filament\Resources\PricingRuleResource\Pages\ListPricingRules;
use App\Models\Booking;
use App\Models\ListingNight;
use App\Models\PricingRule;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Services\Host\PayoutAccountSetup;
use App\Support\Csv;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * CSV download on every admin list, and the three safe uploads: pricing
 * rules, blocked dates, and payouts already sent from the bank.
 */
final class AdminCsvTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $admin;

    private const OPERATIONAL = [
        Resources\BookingResource\Pages\ListBookings::class,
        Resources\DisputeResource\Pages\ListDisputes::class,
        Resources\ListingModerationResource\Pages\ListPendingListings::class,
        Resources\UserResource\Pages\ListUsers::class,
        Resources\HostProfileResource\Pages\ListHostProfiles::class,
        Resources\VerificationDocumentResource\Pages\ListVerificationDocuments::class,
    ];

    private const MONEY = [
        Resources\EscrowTransactionResource\Pages\ListEscrowTransactions::class,
        Resources\SecurityDepositResource\Pages\ListSecurityDeposits::class,
        Resources\InvoiceResource\Pages\ListInvoices::class,
        Resources\PayoutResource\Pages\ListPayouts::class,
        Resources\WebhookEventResource\Pages\ListWebhookEvents::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'manual',
            'payments.razorpayx.key_id' => null, 'payments.razorpayx.key_secret' => null]);
        $this->fakeRazorpay();
        Settings::set('guest_service_fee_bps', 500);
        Settings::set('commission_rate_bps', 500);
        $this->admin = $this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** A paid, approved booking whose host payout is due from the company bank (TO_PAY). */
    private function toPayBooking(): Booking
    {
        $host = $this->makeHost();
        app(PayoutAccountSetup::class)->save($host->hostProfile, [
            'method' => 'bank_account', 'account_holder' => 'Dapbiang Lyngdoh',
            'ifsc' => 'sbin0001234', 'account_number' => '123456789012', 'vpa' => null,
        ]);
        $host->hostProfile->forceFill(['bank_validated_at' => now(), 'is_bank_mandate_verified' => true,
            'payout_destination_changed_at' => now()->subDays(10)])->save();
        $listing = $this->makeListing($host->refresh(), ['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0, 'timezone' => 'Asia/Kolkata']);

        $svc = app(BookingService::class);
        $booking = $svc->createRequest($this->makeUser(), $listing,
            CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-22'), 2)['booking'];
        $e = $booking->escrowTransaction;
        $svc->handleAuthorized($e, new AuthorizationResult('pay_test_1', $e->gross_amount_minor, 'upi', now()->addDays(2)));
        $svc->approve($booking->refresh(), $host);

        CarbonImmutable::setTestNow($e->refresh()->release_eligible_at->copy()->addHour());
        $this->artisan('escrow:release-due')->assertSuccessful();
        $this->assertSame('TO_PAY', PayoutResource::holdStatus($e->refresh()));

        return $booking->refresh();
    }

    private function csv(array $rows): UploadedFile
    {
        $text = implode("\n", array_map(fn ($r) => implode(',', $r), $rows))."\n";

        return UploadedFile::fake()->createWithContent('upload.csv', $text);
    }

    public function test_every_list_downloads_a_csv_of_what_it_shows_and_logs_it(): void
    {
        $booking = $this->toPayBooking();
        $this->actingAs($this->admin);

        foreach ([...self::OPERATIONAL, ...self::MONEY, ListPricingRules::class] as $page) {
            Livewire::test($page, ['activeTab' => null])
                ->assertActionVisible('downloadCsv')
                ->callAction('downloadCsv')
                ->assertFileDownloaded();
        }

        $response = Livewire::test(Resources\BookingResource\Pages\ListBookings::class)->instance()->downloadCsv();
        ob_start();
        $response->sendContent();
        $body = ob_get_clean();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString($booking->reference, $body);

        $this->assertDatabaseHas('audit_logs', ['action' => 'export.csv']);
    }

    public function test_dashboard_and_calendar_download(): void
    {
        $this->toPayBooking();
        $this->actingAs($this->admin);

        Livewire::test(Dashboard::class)->callAction('downloadCsv')->assertFileDownloaded();
        Livewire::test(CalendarAdmin::class)->callAction('downloadCsv')->assertFileDownloaded();
    }

    public function test_support_cannot_download_and_auditors_cannot_take_money_lists(): void
    {
        $support = $this->makeUser(['admin_role' => AdminRole::Support], UserRole::Admin);
        $auditor = $this->makeUser(['admin_role' => AdminRole::Auditor], UserRole::Admin);

        $this->actingAs($support);
        $this->assertFalse(Csv::canDownload(false));
        Livewire::test(Resources\BookingResource\Pages\ListBookings::class)->assertActionHidden('downloadCsv');

        $this->actingAs($auditor);
        Livewire::test(Resources\BookingResource\Pages\ListBookings::class)->assertActionVisible('downloadCsv');
        foreach (self::MONEY as $page) {
            Livewire::test($page)->assertActionHidden('downloadCsv');
        }
        Livewire::test(ListPayouts::class)->assertActionHidden('uploadPaidPayouts');
    }

    public function test_cells_cannot_become_spreadsheet_formulas(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", Csv::safe('=HYPERLINK("x")'));
        $this->assertSame("'@SUM(A1)", Csv::safe('@SUM(A1)'));
        $this->assertSame('-15', Csv::safe('-15'));
        $this->assertSame('-₹1,200.00', Csv::safe('-₹1,200.00'));
    }

    public function test_paid_payouts_upload_marks_only_to_pay_rows(): void
    {
        $booking = $this->toPayBooking();
        // Back to the real clock: Livewire deletes temporary uploads that look a day old.
        CarbonImmutable::setTestNow();
        $this->actingAs($this->admin);

        Livewire::test(ListPayouts::class)
            ->callAction('uploadPaidPayouts', ['file' => $this->csv([
                ListPayouts::PAID_COLUMNS,
                [$booking->reference, 'imps123456789', now()->toDateString()],
                [$booking->reference, 'imps999999999', now()->toDateString()],   // already paid by the row above
                ['UB-NOPE', 'imps555555555', now()->toDateString()],
            ])])
            ->assertHasNoActionErrors();

        $e = $booking->escrowTransaction->refresh();
        $this->assertSame(EscrowStatus::ReleasedToHost, $e->status);
        $this->assertSame('IMPS123456789', $e->payout_utr);
        $this->assertDatabaseHas('audit_logs', ['action' => 'escrow.paid_manually']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'import.csv']);
    }

    public function test_pricing_rules_upload_adds_good_rows_and_skips_bad_ones(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(ListPricingRules::class)
            ->callAction('uploadPricingRules', ['file' => $this->csv([
                ListPricingRules::UPLOAD_COLUMNS,
                ['Weekend rate', 'weekend', 'percent', '15', 'global', '', '', '', '', '', '100', '', '', 'yes'],
                ['Long stay', 'length_of_stay', 'fixed', '-300', 'global', '', '', '', '', '7', '120', '', '', 'no'],
                ['Too much', 'weekend', 'percent', '500', 'global', '', '', '', '', '', '100', '', '', 'yes'],
                ['Season no dates', 'season', 'percent', '10', 'global', '', '', '', '', '', '100', '', '', 'yes'],
            ])])
            ->assertHasNoActionErrors();

        Livewire::test(ListPricingRules::class)
            ->mountAction('uploadPricingRules')
            ->call('mountAction', 'uploadPricingRulesTemplate')   // no modal of its own, so it runs at once
            ->assertFileDownloaded('upload-pricing-rules-template.csv');

        $this->assertSame(2, PricingRule::query()->count());
        $weekend = PricingRule::query()->where('name', 'Weekend rate')->first();
        $this->assertSame(1500, $weekend->adjustment_bps);
        $this->assertTrue($weekend->is_active);
        $long = PricingRule::query()->where('name', 'Long stay')->first();
        $this->assertSame(-30000, $long->adjustment_minor);
        $this->assertSame(['nights' => 7], $long->conditions);
    }

    public function test_blocked_dates_upload_never_touches_a_booked_night(): void
    {
        $booking = $this->toPayBooking();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        $listingId = $booking->listing_id;
        $this->actingAs($this->admin);

        Livewire::test(CalendarAdmin::class)
            ->callAction('uploadBlockedDates', ['file' => $this->csv([
                CalendarAdmin::UPLOAD_COLUMNS,
                [$listingId, '2026-12-19', '2026-12-23', 'Owner using the house'],
                [$listingId, '2026-11-01', '2026-11-02', 'In the past'],
            ])])
            ->assertHasNoActionErrors();

        $nights = ListingNight::query()->where('listing_id', $listingId)
            ->orderBy('night')->get()->mapWithKeys(fn ($n) => [CarbonImmutable::parse($n->night)->toDateString() => $n->source]);

        $this->assertSame('host_block', $nights['2026-12-19']);
        $this->assertSame('booking', $nights['2026-12-20']);
        $this->assertSame('booking', $nights['2026-12-21']);
        $this->assertSame('host_block', $nights['2026-12-22']);
        $this->assertSame('host_block', $nights['2026-12-23']);
        $this->assertFalse($nights->has('2026-11-01'));
    }
}
