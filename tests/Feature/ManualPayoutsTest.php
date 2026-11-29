<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\EscrowStatus;
use App\Enums\PayoutDriver;
use App\Enums\UserRole;
use App\Filament\Resources\HostProfileResource\Pages\ListHostProfiles;
use App\Filament\Resources\PayoutResource;
use App\Filament\Resources\PayoutResource\Pages\ListPayouts;
use App\Models\EscrowTransaction;
use App\Models\User;
use App\Notifications\PayoutSent;
use App\Services\BookingService;
use App\Services\Host\PayoutAccountSetup;
use App\Services\Payments\Data\AuthorizationResult;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * PAYOUT_DRIVER=manual: guest money settles into the company account; an
 * admin checks the host's bank details once, and pays each due payout from
 * the company bank, recording the UTR with "Mark as paid".
 */
final class ManualPayoutsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config([
            'payments.gateway' => 'razorpay',
            'payments.payout_driver' => 'manual',
            'payments.razorpayx.key_id' => null,
            'payments.razorpayx.key_secret' => null,
        ]);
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

    /** A host as they are after onboarding: approved, bank details saved, not yet checked. */
    private function hostWithBankDetails(): User
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill([
            'razorpayx_fund_account_id' => null, 'bank_validated_at' => null, 'is_bank_mandate_verified' => false,
            'payout_destination_changed_at' => now()->subDays(10),
        ])->save();

        app(PayoutAccountSetup::class)->save($host->hostProfile, [
            'method' => 'bank_account', 'account_holder' => 'Dapbiang Lyngdoh',
            'ifsc' => 'sbin0001234', 'account_number' => '123456789012', 'vpa' => null,
        ]);
        // Saving details restarts the 72h cooldown; this host saved them long ago.
        $host->hostProfile->forceFill(['payout_destination_changed_at' => now()->subDays(10)])->save();

        return $host->refresh();
    }

    public function test_bank_details_are_saved_without_razorpayx_and_wait_for_an_admin(): void
    {
        Http::fake();
        $host = $this->hostWithBankDetails();
        $profile = $host->hostProfile;

        Http::assertNothingSent();
        $this->assertSame('9012', $profile->bank_account_last4);
        $this->assertSame('SBIN0001234', $profile->bank_ifsc);
        $this->assertSame('123456789012', $profile->bank_account_number_encrypted);
        $this->assertStringNotContainsString('123456789012',
            (string) \DB::table('host_profiles')->where('id', $profile->id)->value('bank_account_number_encrypted'));
        $this->assertFalse($profile->canReceivePayouts(), 'not payable until an admin checks the details');
    }

    public function test_an_admin_verifies_the_bank_details_and_guests_can_book(): void
    {
        $host = $this->hostWithBankDetails();
        $this->actingAs($this->admin);

        Livewire::test(ListHostProfiles::class, ['tableFilters' => ['status' => ['value' => null]]])
            ->callTableAction('verifyBankManual', $host->hostProfile);

        $profile = $host->hostProfile->refresh();
        $this->assertNotNull($profile->bank_validated_at);
        $this->assertTrue($profile->canReceivePayouts());

        $listing = $this->makeListing($host);
        $booking = app(BookingService::class)->createRequest($this->makeUser(), $listing,
            CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-22'), 2)['booking'];
        $this->assertSame(PayoutDriver::Manual, $booking->escrowTransaction->payout_driver);
    }

    public function test_a_due_payout_waits_in_to_pay_until_an_admin_marks_it_paid(): void
    {
        $host = $this->hostWithBankDetails();
        $host->hostProfile->forceFill(['bank_validated_at' => now(), 'is_bank_mandate_verified' => true])->save();
        $listing = $this->makeListing($host, ['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0, 'timezone' => 'Asia/Kolkata']);

        $svc = app(BookingService::class);
        $booking = $svc->createRequest($this->makeUser(), $listing,
            CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-22'), 2)['booking'];
        $escrow = $booking->escrowTransaction;
        $svc->handleAuthorized($escrow, new AuthorizationResult('pay_test_1', $escrow->gross_amount_minor, 'upi', now()->addDays(2)));
        $svc->approve($booking->refresh(), $host);
        $e = $escrow->refresh();
        $this->assertSame(EscrowStatus::HeldInEscrow, $e->status);
        $this->assertSame('ON_HOLD', PayoutResource::holdStatus($e));

        // Before check-out + 24h: still held.
        CarbonImmutable::setTestNow($e->release_eligible_at->copy()->subHour());
        $this->artisan('escrow:release-due')->assertSuccessful();
        $this->assertSame(EscrowStatus::HeldInEscrow, $e->refresh()->status);

        // After: "To pay". Nothing was sent anywhere; running again changes nothing.
        CarbonImmutable::setTestNow($e->release_eligible_at->copy()->addHour());
        $this->artisan('escrow:release-due')->assertSuccessful();
        $this->artisan('escrow:release-due')->assertSuccessful();
        $e->refresh();
        $this->assertSame(EscrowStatus::PayoutProcessing, $e->status);
        $this->assertSame('TO_PAY', PayoutResource::holdStatus($e));
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/payouts') || str_contains($r->url(), '/transfers'));

        // The reconcile job leaves manual payouts alone, even hours later.
        CarbonImmutable::setTestNow(now()->addHours(3));
        $this->artisan('escrow:reconcile-payouts')->assertSuccessful();
        $this->assertSame(EscrowStatus::PayoutProcessing, $e->refresh()->status);

        // The admin sees where to send it, pays from the bank, and records the UTR.
        $this->actingAs($this->admin);
        $this->get(PayoutResource::getUrl())->assertOk()->assertSee('TO_PAY')->assertSee('Mark as paid');
        Livewire::test(ListPayouts::class)
            ->mountTableAction('markPaid', $e)
            ->assertSee('123456789012')->assertSee('SBIN0001234')->assertSee('₹3,800.00')
            ->setTableActionData(['utr' => 'imps123456789', 'paid_on' => now()->toDateString()])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $e->refresh();
        $this->assertSame(EscrowStatus::ReleasedToHost, $e->status);
        $this->assertSame('IMPS123456789', $e->payout_utr);
        $this->assertSame('RELEASED', PayoutResource::holdStatus($e));
        Notification::assertSentTo($host, PayoutSent::class);
        $this->assertDatabaseHas('audit_logs', ['action' => 'escrow.paid_manually']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'host.bank_details_viewed']);
    }

    public function test_mark_as_paid_needs_a_utr_and_a_money_admin(): void
    {
        $host = $this->hostWithBankDetails();
        $host->hostProfile->forceFill(['bank_validated_at' => now(), 'is_bank_mandate_verified' => true])->save();
        $listing = $this->makeListing($host, ['timezone' => 'Asia/Kolkata']);
        $svc = app(BookingService::class);
        $booking = $svc->createRequest($this->makeUser(), $listing,
            CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-21'), 1)['booking'];
        $escrow = $booking->escrowTransaction;
        $svc->handleAuthorized($escrow, new AuthorizationResult('pay_test_1', $escrow->gross_amount_minor, 'upi', now()->addDays(2)));
        $svc->approve($booking->refresh(), $host);
        CarbonImmutable::setTestNow($escrow->refresh()->release_eligible_at->copy()->addHour());
        $this->artisan('escrow:release-due');
        $e = EscrowTransaction::query()->findOrFail($escrow->id);

        $this->actingAs($this->admin);
        Livewire::test(ListPayouts::class)
            ->callTableAction('markPaid', $e, data: ['utr' => '', 'paid_on' => now()->toDateString()])
            ->assertHasTableActionErrors(['utr' => 'required']);
        $this->assertSame(EscrowStatus::PayoutProcessing, $e->refresh()->status);

        $support = $this->makeUser(['admin_role' => AdminRole::Support], UserRole::Admin);
        $this->actingAs($support);
        Livewire::test(ListPayouts::class)->assertTableActionHidden('markPaid', $e);
    }
}
