<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\EscrowStatus;
use App\Enums\UserRole;
use App\Filament\Resources\PayoutResource;
use App\Models\Booking;
use App\Models\EscrowTransaction;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Escrow\EscrowService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * Mock run of whole bookings through Razorpay Route, with Razorpay faked:
 * guest pays → host accepts → payment captured → host share transferred ON HOLD
 * → hourly job does nothing before check-out + 24h → releases after it.
 *
 * Each scenario also writes what happened to storage/mock-test-report.md.
 */
final class MockMarketplaceRunTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const REPORT = 'mock-test-report.md';

    /** @var array<int, array> transfers created on Razorpay, by id */
    private array $transfers = [];

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config([
            'payments.gateway' => 'razorpay',
            'payments.payout_driver' => 'razorpay_route',
            'payments.razorpay.key_id' => 'rzp_test_key',
            'payments.razorpay.key_secret' => 'rzp_test_secret',
        ]);
        Settings::set('guest_service_fee_bps', 500);
        Settings::set('commission_rate_bps', 500);
        Settings::set('fee_gst_bps', 1800);
        Settings::set('gst_room_exempt_upto_minor', 0);
        Notification::fake();
        $this->fakeRazorpayRoute();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        @unlink(dirname(__DIR__, 2).'/storage/'.self::REPORT);
    }

    // ── Scenarios ────────────────────────────────────────────────────────────

    public function test_a_gst_off_as_live_today(): void
    {
        $this->runStay('A. GST off (as the live site is now), ₹2,000 × 2 nights', gstOn: false);
    }

    public function test_b_gst_on_unregistered_host_guest_pays_commission_gst(): void
    {
        $this->runStay('B. GST on, host without GSTIN, guest pays commission GST', gstOn: true);
    }

    public function test_c_gst_on_registered_host(): void
    {
        $this->runStay('C. GST on, host with a verified GSTIN (gets room GST, less 0.5% TCS)', gstOn: true, registered: true);
    }

    public function test_d_gst_on_host_pays_commission_gst(): void
    {
        Settings::set('gst_commission_payer', 'host');
        $this->runStay('D. GST on, host pays the GST on their commission', gstOn: true);
    }

    public function test_e_room_above_7500_a_night(): void
    {
        $this->runStay('E. GST on, ₹9,000 a night (18% room GST slab)', gstOn: true, nightly: 900_000, nights: 1);
    }

    public function test_f_guest_reports_a_problem_and_admin_freezes_the_payout(): void
    {
        [$booking, $e] = $this->bookAndAccept(gstOn: false);
        $admin = $this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin);

        // Guest complains the day after check-out; admin presses "Hold / freeze payout".
        CarbonImmutable::setTestNow($booking->check_out_date->copy()->setTime(18, 0));
        app(EscrowService::class)->freeze($e, 'Guest reported no hot water', $admin);

        // Well past check-out + 24h: the hourly job must skip it.
        CarbonImmutable::setTestNow($e->release_eligible_at->copy()->addDays(2));
        $this->artisan('escrow:release-due')->assertSuccessful();
        $e->refresh();
        $this->assertSame(EscrowStatus::Disputed, $e->status);
        $this->assertSame(0, $this->releasePatches());
        $frozenState = PayoutResource::holdStatus($e);

        // Admin looks into it and unfreezes; the next run pays the host.
        app(EscrowService::class)->unfreeze($e, $admin, 'Hot water fixed same evening; guest satisfied.');
        $this->artisan('escrow:release-due')->assertSuccessful();
        $e->refresh();
        $this->assertSame(EscrowStatus::ReleasedToHost, $e->status);
        $this->assertSame(1, $this->releasePatches());

        $this->report('F. Guest reports a problem, admin freezes, then unfreezes', [
            'After the freeze, 2 days past the release time' => $frozenState.' (hourly job skipped it, transfer still on hold)',
            'After unfreezing' => PayoutResource::holdStatus($e).' (transfer released once)',
        ]);
    }

    public function test_g_guest_cancels_in_time_and_gets_everything_back(): void
    {
        [$booking, $e] = $this->bookAndAccept(gstOn: true, policy: 'flexible');

        app(BookingService::class)->cancelByCustomer($booking, $booking->customer, 'plans changed');
        $e->refresh();

        $refund = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/payments/pay_test_1/refund'))->first()[0];
        $this->assertSame(EscrowStatus::RefundedToCustomer, $e->status);
        $this->assertSame($e->gross_amount_minor, $refund['amount']);
        $this->assertSame(1, (int) $refund['reverse_all'], 'the on-hold transfer is taken back from the host account');
        $this->assertSame(0, $this->releasePatches());

        $this->report('G. Guest cancels early (flexible policy), GST on', [
            'Refunded to guest' => self::rs($refund['amount']).' (everything, including all GST)',
            'Host transfer' => 'reversed (reverse_all), never released',
            'Status' => PayoutResource::holdStatus($e),
        ]);
    }

    // ── The flow ─────────────────────────────────────────────────────────────

    private function runStay(string $title, bool $gstOn, bool $registered = false, int $nightly = 200_000, int $nights = 2): void
    {
        [$booking, $e] = $this->bookAndAccept($gstOn, $registered, $nightly, $nights);

        // 1. The split adds up exactly.
        $this->assertSame($e->gross_amount_minor,
            $e->guest_service_fee_minor + $e->platform_commission_minor + $e->host_payout_minor + $e->deposit_minor + $e->tax_minor);

        // 2. At capture, the host's share went to their Route account ON HOLD.
        $transfer = $this->transfers[$e->payout_reference] ?? null;
        $this->assertNotNull($transfer, 'an on-hold transfer was created at capture');
        $this->assertSame($e->host_payout_minor, $transfer['amount']);
        $this->assertTrue($transfer['on_hold']);
        $this->assertSame('acc_HOST', $transfer['account']);

        // 3. Hourly job one hour before check-out + 24h: nothing happens.
        CarbonImmutable::setTestNow($e->release_eligible_at->copy()->subHour());
        $this->artisan('escrow:release-due')->assertSuccessful();
        $this->assertSame(EscrowStatus::HeldInEscrow, $e->refresh()->status);
        $this->assertSame(0, $this->releasePatches());

        // 4. One hour after: the hold is lifted, once.
        CarbonImmutable::setTestNow($e->release_eligible_at->copy()->addHour());
        $this->artisan('escrow:release-due')->assertSuccessful();
        $this->artisan('escrow:release-due')->assertSuccessful();   // a second run must not pay twice
        $e->refresh();
        $this->assertSame(EscrowStatus::ReleasedToHost, $e->status);
        $this->assertSame(1, $this->releasePatches());

        $checkOut = CarbonImmutable::parse($booking->check_out_date->toDateString().' 11:00', 'Asia/Kolkata');
        $q = fn (int $m) => self::rs($m);
        $roomGst = (int) $booking->room_gst_minor;
        $this->report($title, [
            'Room ('.$booking->nights.' nights × '.$q($booking->nightly_rate_minor).')' => $q($booking->subtotal_minor),
            'Guest service fee 5%' => $q($e->guest_service_fee_minor),
            'GST on platform fees (guest)' => $q((int) $booking->fee_gst_minor)
                .($e->commission_gst_payer === 'guest' && $e->commission_gst_minor ? ' (incl. '.$q($e->commission_gst_minor).' on host commission)' : ''),
            'Room GST'.($booking->room_gst_bps ? ' '.($booking->room_gst_bps / 100).'%' : '') => $q($roomGst),
            '**Guest pays**' => '**'.$q($e->gross_amount_minor).'**',
            'Host commission 5%' => $q($e->platform_commission_minor),
            'GST on host commission' => $q($e->commission_gst_minor).($e->commission_gst_minor ? ' (paid by '.$e->commission_gst_payer.')' : ''),
            'Room GST passed to host' => $q($e->room_gst_to_host_minor),
            'TCS kept from host' => $q($e->tcs_minor),
            '**Host net payout (Route transfer, on hold)**' => '**'.$q($e->host_payout_minor).'**',
            'Admin revenue (fee + commission)' => $q($e->guest_service_fee_minor + $e->platform_commission_minor),
            'GST + TCS to pay the government' => $q($e->tax_minor),
            'Check-out' => $checkOut->format('j M Y, H:i').' IST',
            'Release due' => $e->release_eligible_at->timezone('Asia/Kolkata')->format('j M Y, H:i').' IST (check-out + 24h)',
            '1h before release' => 'still ON_HOLD, nothing sent',
            '1h after release (job run twice)' => 'RELEASED, Razorpay asked to lift the hold exactly once',
        ]);
    }

    /** @return array{0: Booking, 1: EscrowTransaction} */
    private function bookAndAccept(bool $gstOn, bool $registered = false, int $nightly = 200_000, int $nights = 2, string $policy = 'moderate'): array
    {
        Settings::set('gst_on_top_enabled', $gstOn ? 1 : 0);

        $host = $this->routeHost($registered);
        $listing = $this->makeListing($host, [
            'nightly_price_minor' => $nightly, 'cleaning_fee_minor' => 0, 'check_out_time' => '11:00:00',
            'timezone' => 'Asia/Kolkata', 'cancellation_policy' => $policy,
        ]);
        $svc = app(BookingService::class);
        $checkIn = CarbonImmutable::parse('2026-12-20');
        $booking = $svc->createRequest($this->makeUser(), $listing, $checkIn, $checkIn->addDays($nights), 2)['booking'];
        $escrow = $booking->escrowTransaction;
        $svc->handleAuthorized($escrow, new AuthorizationResult('pay_test_1', $escrow->gross_amount_minor, 'upi', now()->addDays(2)));
        $booking = $svc->approve($booking->refresh(), $host)->load('escrowTransaction', 'listing', 'customer', 'host');

        return [$booking, $booking->escrowTransaction->refresh()];
    }

    private function routeHost(bool $registered): User
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill([
            'razorpay_linked_account_id' => 'acc_HOST',
            'razorpay_route_active' => true,
            'razorpay_route_status' => 'activated',
            'payout_destination_changed_at' => now()->subDays(10),
            'gstin' => $registered ? '17ABCDE1234F1Z5' : null,
            'is_gstin_verified' => $registered,
        ])->save();

        return $host->refresh();
    }

    // ── Fake Razorpay ────────────────────────────────────────────────────────

    private function fakeRazorpayRoute(): void
    {
        $orders = 0;
        Http::fake(function (Request $r) use (&$orders) {
            $path = parse_url($r->url(), PHP_URL_PATH);

            return match (true) {
                str_ends_with($path, '/orders') => Http::response(['id' => 'order_test_'.(++$orders)]),
                $path === '/v1/payments/pay_test_1/capture' => Http::response(['id' => 'pay_test_1', 'status' => 'captured']),
                $path === '/v1/payments/pay_test_1/refunds' => Http::response(['items' => []]),
                $path === '/v1/payments/pay_test_1/refund' => Http::response(['id' => 'rfnd_1']),
                $path === '/v1/payments/pay_test_1/transfers' && $r->method() === 'GET'
                    => Http::response(['items' => array_values($this->transfers)]),
                $path === '/v1/payments/pay_test_1/transfers' => $this->createTransfer($r['transfers'][0]),
                str_starts_with($path, '/v1/transfers/') => $this->transferCall($r, basename($path)),
                $path === '/v1/payments/pay_test_1' => Http::response(['id' => 'pay_test_1', 'status' => 'authorized', 'order_id' => 'order_test_1']),
                default => Http::response(['error' => ['description' => "Not faked: {$r->method()} {$path}"]], 404),
            };
        });
    }

    private function createTransfer(array $t)
    {
        $id = 'trf_'.(count($this->transfers) + 1);
        $this->transfers[$id] = ['id' => $id, 'account' => $t['account'], 'amount' => $t['amount'],
            'on_hold' => (bool) $t['on_hold'], 'status' => 'processed', 'notes' => $t['notes'] ?? [], 'recipient' => $t['account']];

        return Http::response(['items' => [$this->transfers[$id]]]);
    }

    private function transferCall(Request $r, string $id)
    {
        if ($r->method() === 'PATCH') {
            $this->transfers[$id]['on_hold'] = (bool) $r['on_hold'];
            $this->transfers[$id]['recipient_settlement_id'] = 'setl_'.$id;
        }

        return Http::response($this->transfers[$id]);
    }

    /** How many times Razorpay was asked to lift a hold. */
    private function releasePatches(): int
    {
        return Http::recorded(fn (Request $r) => $r->method() === 'PATCH'
            && str_contains($r->url(), '/v1/transfers/') && $r['on_hold'] === false)->count();
    }

    // ── Report ───────────────────────────────────────────────────────────────

    private static function rs(int $minor): string
    {
        return '₹'.number_format($minor / 100, 2);
    }

    private function report(string $title, array $rows): void
    {
        $md = "\n### {$title}\n\n| | |\n|---|---|\n";
        foreach ($rows as $k => $v) {
            $md .= "| {$k} | {$v} |\n";
        }
        file_put_contents(storage_path(self::REPORT), $md, FILE_APPEND);
    }
}
