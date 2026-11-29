<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\EscrowStatus;
use App\Enums\UserRole;
use App\Filament\Pages\FeeSettings;
use App\Filament\Resources\HostProfileResource;
use App\Filament\Resources\PayoutResource;
use App\Models\Booking;
use App\Models\HostProfile;
use App\Services\BookingService;
use App\Services\Escrow\EscrowService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Services\Payments\Razorpay\PayoutBeneficiaryService;
use App\Services\Payments\Razorpay\RouteAccountService;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * Razorpay Route linked accounts for hosts, the Payouts admin tab, and the
 * new money settings.
 */
final class RouteOnboardingAndPayoutsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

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
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function readyProfile(): HostProfile
    {
        $host = $this->makeHost();
        $host->forceFill(['phone' => '+919876543210'])->save();
        $this->makeListing($host, ['city' => 'Shillong', 'state' => 'Meghalaya', 'postal_code' => '793001']);
        $profile = $host->hostProfile;
        $profile->forceFill([
            'legal_name' => 'Dapbiang Lyngdoh',
            'business_type' => 'individual',
            'pan_encrypted' => 'ABCDE1234F',
            'pan_last4' => '234F',
            'bank_account_holder' => 'Dapbiang Lyngdoh',
            'bank_registered_name' => 'DAPBIANG LYNGDOH',
            'bank_ifsc' => 'SBIN0001234',
            'bank_account_last4' => '9012',
            'bank_account_number_encrypted' => '123456789012',
        ])->save();

        return $profile->refresh();
    }

    private function fakeRoute(string $activation = 'under_review'): void
    {
        Http::fake([
            'https://api.razorpay.com/v2/accounts' => Http::response(['id' => 'acc_HOST1', 'status' => 'created']),
            'https://api.razorpay.com/v2/accounts/acc_HOST1/stakeholders' => Http::response(['id' => 'sth_1']),
            'https://api.razorpay.com/v2/accounts/acc_HOST1/products' => Http::response(['id' => 'acc_prd_1', 'activation_status' => 'requested']),
            'https://api.razorpay.com/v2/accounts/acc_HOST1/products/acc_prd_1' => Http::response(['id' => 'acc_prd_1', 'activation_status' => $activation]),
        ]);
    }

    public function test_the_pan_and_bank_account_are_stored_encrypted(): void
    {
        $profile = $this->readyProfile();
        $raw = \DB::table('host_profiles')->where('id', $profile->id)->first();

        $this->assertStringNotContainsString('ABCDE1234F', (string) $raw->pan_encrypted);
        $this->assertStringNotContainsString('123456789012', (string) $raw->bank_account_number_encrypted);
        $this->assertSame('ABCDE1234F', $profile->pan_encrypted);
        $this->assertArrayNotHasKey('pan_encrypted', $profile->toArray());
    }

    public function test_a_route_account_is_opened_in_four_steps(): void
    {
        $this->fakeRoute();
        $profile = $this->readyProfile();

        $result = RouteAccountService::make()->setUp($profile);

        $this->assertTrue($result['ok'], $result['message']);
        $profile->refresh();
        $this->assertSame('acc_HOST1', $profile->razorpay_linked_account_id);
        $this->assertSame('sth_1', $profile->razorpay_stakeholder_id);
        $this->assertSame('acc_prd_1', $profile->razorpay_route_product_id);
        $this->assertSame('under_review', $profile->razorpay_route_status);
        $this->assertFalse($profile->razorpay_route_active);
        $this->assertFalse($profile->canReceivePayouts(), 'listings stay blocked until Razorpay activates it');

        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.razorpay.com/v2/accounts'
            && $r['type'] === 'route' && $r['business_type'] === 'individual' && $r['legal_business_name'] === 'Dapbiang Lyngdoh'
            && $r['reference_id'] === 'host_'.$profile->id);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/stakeholders') && $r['kyc']['pan'] === 'ABCDE1234F');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/products/acc_prd_1') && $r->method() === 'PATCH'
            && $r['settlements']['account_number'] === '123456789012' && $r['settlements']['ifsc_code'] === 'SBIN0001234');
    }

    public function test_running_it_again_carries_on_without_opening_a_second_account(): void
    {
        $this->fakeRoute('activated');
        $profile = $this->readyProfile();
        $profile->forceFill(['razorpay_linked_account_id' => 'acc_HOST1', 'razorpay_stakeholder_id' => 'sth_1'])->save();

        RouteAccountService::make()->setUp($profile->refresh());

        Http::assertNotSent(fn (Request $r) => $r->url() === 'https://api.razorpay.com/v2/accounts');
        Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/stakeholders'));
        $this->assertTrue($profile->refresh()->razorpay_route_active);
        $this->assertTrue($profile->canReceivePayouts());
    }

    public function test_nothing_is_sent_while_details_are_missing(): void
    {
        Http::fake();
        $profile = $this->readyProfile();
        $profile->forceFill(['pan_encrypted' => null, 'is_bank_mandate_verified' => false])->save();

        $result = RouteAccountService::make()->setUp($profile->refresh());

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('PAN', $result['message']);
        $this->assertStringContainsString('₹1 bank check', $result['message']);
        Http::assertNothingSent();
    }

    public function test_a_passed_penny_drop_opens_the_route_account(): void
    {
        $this->fakeRoute();
        $profile = $this->readyProfile();
        $profile->forceFill(['bank_validation_id' => 'fav_1', 'is_bank_mandate_verified' => false, 'bank_validated_at' => null])->save();

        PayoutBeneficiaryService::make()->applyValidation([
            'id' => 'fav_1', 'results' => ['account_status' => 'active', 'registered_name' => 'DAPBIANG LYNGDOH'],
        ]);

        $this->assertSame('acc_HOST1', $profile->refresh()->razorpay_linked_account_id);
    }

    public function test_the_activation_webhook_lets_the_host_receive_payouts(): void
    {
        config(['payments.razorpay.webhook_secret' => 'whsec']);
        $profile = $this->readyProfile();
        $profile->forceFill(['razorpay_linked_account_id' => 'acc_HOST1', 'razorpay_route_product_id' => 'acc_prd_1',
            'razorpay_route_status' => 'under_review'])->save();

        $body = json_encode(['event' => 'product.route.activated', 'payload' => ['merchant_product' => ['entity' => [
            'id' => 'acc_prd_1', 'merchant_id' => 'acc_HOST1', 'activation_status' => 'activated']]]]);
        $this->call('POST', '/api/razorpay/webhook', [], [], [], [
            'HTTP_X-Razorpay-Signature' => hash_hmac('sha256', $body, 'whsec'),
            'HTTP_X-Razorpay-Event-Id' => 'evt_route_1',
            'CONTENT_TYPE' => 'application/json',
        ], $body)->assertOk();

        $profile->refresh();
        $this->assertSame('activated', $profile->razorpay_route_status);
        $this->assertTrue($profile->razorpay_route_active);
    }

    public function test_the_payouts_tab_shows_the_split_and_can_freeze_a_payout(): void
    {
        config(['payments.payout_driver' => 'razorpayx']);
        $this->fakeRazorpay();
        Settings::set('guest_service_fee_bps', 500);
        Settings::set('commission_rate_bps', 500);

        $admin = $this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $listing = $this->makeListing($this->makeHost(), ['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0]);
        $svc = app(BookingService::class);
        $booking = $svc->createRequest($this->makeUser(), $listing, CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-21'), 1)['booking'];
        $escrow = $booking->escrowTransaction;
        $svc->handleAuthorized($escrow, new AuthorizationResult('pay_test_1', $escrow->gross_amount_minor, 'upi', now()->addDays(2)));
        /** @var Booking $booking */
        $booking = $svc->approve($booking->refresh(), $listing->host);
        $e = $booking->escrowTransaction->refresh();

        $this->get(PayoutResource::getUrl())->assertOk()
            ->assertSee($booking->reference)
            ->assertSee('₹2,100.00')      // total paid
            ->assertSee('₹200.00')        // 5% + 5%
            ->assertSee('₹1,900.00')      // host net
            ->assertSee('ON_HOLD');
        $this->assertSame('ON_HOLD', PayoutResource::holdStatus($e));

        app(EscrowService::class)->freeze($e, 'Guest reported no hot water', $admin);
        $this->assertSame('DISPUTED', PayoutResource::holdStatus($e->refresh()));
        $this->assertSame(EscrowStatus::Disputed, $e->status);

        foreach ([FeeSettings::getUrl(), HostProfileResource::getUrl()] as $url) {
            $this->assertSame(200, $this->get($url)->status(), $url);
        }
    }
}
