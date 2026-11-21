<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Filament\Pages\FeeSettings;
use App\Filament\Resources\BookingResource;
use App\Filament\Resources\GuestReviewResource;
use App\Filament\Resources\GuestReviewResource\Pages\ListGuestReviews;
use App\Filament\Resources\ListingModerationResource;
use App\Filament\Resources\SecurityDepositResource;
use App\Filament\Resources\SecurityDepositResource\Pages\ListSecurityDeposits;
use App\Filament\Resources\SentAlertResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\WebhookEventResource;
use App\Filament\Widgets\FinancialPosition;
use App\Filament\Widgets\MostSavedStays;
use App\Filament\Widgets\ReviewHealth;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\GuestReview;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\BookingService;
use App\Services\Deposits\DepositService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** The admin panel can see and manage what guests and hosts can now do. */
final class AdminPanelAlignmentTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'razorpayx']);
        $this->fakeRazorpay();

        $this->admin = $this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin);
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function confirmedBooking(array $listingAttrs = []): Booking
    {
        $host = $this->makeHost();
        $guest = $this->makeUser();
        $listing = $this->makeListing($host, $listingAttrs);
        $svc = app(BookingService::class);
        $booking = $svc->createRequest($guest, $listing, CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-23'), 2)['booking'];
        $escrow = $booking->escrowTransaction;
        $svc->handleAuthorized($escrow, new AuthorizationResult('pay_test_1', $escrow->gross_amount_minor, 'upi', now()->addDays(2)));

        return $svc->approve($booking->refresh(), $listing->host)->load('escrowTransaction', 'listing', 'customer', 'host');
    }

    private function claimedDeposit(): Booking
    {
        $booking = $this->confirmedBooking(['security_deposit_minor' => 250_000]);
        CarbonImmutable::setTestNow('2026-12-24 12:00:00');
        app(DepositService::class)->claim($booking->refresh()->load('escrowTransaction', 'listing', 'customer'),
            $booking->host, 100_000, 'The wardrobe door was torn off its hinges.');

        return $booking->refresh()->load('escrowTransaction');
    }

    public function test_every_new_and_changed_admin_screen_opens(): void
    {
        $booking = $this->claimedDeposit();
        $this->makeUnit($booking->listing, 'Garden room');
        GuestReview::query()->forceCreate([
            'booking_id' => $booking->id, 'host_id' => $booking->host_id, 'guest_id' => $booking->customer_id,
            'rating' => 2, 'comment' => 'Left the kitchen in a mess and was rude.', 'private_feedback' => 'Smoked indoors.',
            'is_published' => true,
        ]);
        WebhookEvent::query()->create(['id' => 'razorpay:evt_1', 'provider' => 'razorpay', 'type' => 'payment.authorized',
            'payload' => ['payload' => ['payment' => ['entity' => ['id' => 'pay_123', 'email' => 'guest@example.com']]]]]);
        $booking->customer->notify(new \App\Notifications\DepositClaimed($booking, 100_000));

        foreach ([
            SecurityDepositResource::getUrl(),
            GuestReviewResource::getUrl(),
            WebhookEventResource::getUrl(),
            SentAlertResource::getUrl(),
            UserResource::getUrl(),
            FeeSettings::getUrl(),
            ListingModerationResource::getUrl('view', ['record' => $booking->listing]),
            ListingModerationResource::getUrl('edit', ['record' => $booking->listing]),
            BookingResource::getUrl('view', ['record' => $booking]),
        ] as $url) {
            $this->assertSame(200, $this->get($url)->status(), $url);
        }

        $this->get(BookingResource::getUrl('view', ['record' => $booking]))
            ->assertSee('Terms of this booking')->assertSee('Full refund until arrival')->assertSee('host claimed ₹1,000.00');
        $this->get(ListingModerationResource::getUrl('view', ['record' => $booking->listing]))
            ->assertSee('House rules guests agree to')->assertSee('Garden room')->assertSee('Full refund until arrival');
    }

    public function test_an_admin_decides_a_deposit_claim_and_records_the_host_payment(): void
    {
        $booking = $this->claimedDeposit();
        $escrow = $booking->escrowTransaction;

        Livewire::test(ListSecurityDeposits::class)
            ->assertCanSeeTableRecords([$escrow])
            ->callTableAction('decide', $escrow, ['award_rupees' => 600, 'note' => 'Photos show real damage; repair quote ₹600.'])
            ->assertHasNoTableActionErrors();

        $escrow->refresh();
        $this->assertSame('settled', $escrow->deposit_status);
        $this->assertSame(60_000, $escrow->deposit_awarded_minor);
        $this->assertSame(190_000, $escrow->deposit_returned_minor);
        $this->assertSame([190_000], array_column($this->refundCalls(), 'amount'));
        $this->assertNull($escrow->deposit_award_paid_at);

        Livewire::test(ListSecurityDeposits::class)
            ->set('activeTab', 'to_pay')          // decided claims move to "Awards to pay hosts"
            ->assertCanSeeTableRecords([$escrow])
            ->callTableAction('markPaid', $escrow, ['utr' => 'UTR123'])
            ->assertHasNoTableActionErrors();

        $this->assertNotNull($escrow->refresh()->deposit_award_paid_at);
        $this->assertSame(['deposit.resolved', 'deposit.award_paid'],
            AuditLog::query()->orderBy('id')->pluck('action')->all());
    }

    public function test_the_award_cannot_exceed_the_claim_and_support_staff_cannot_decide(): void
    {
        $escrow = $this->claimedDeposit()->escrowTransaction;

        Livewire::test(ListSecurityDeposits::class)
            ->callTableAction('decide', $escrow, ['award_rupees' => 5000, 'note' => 'Far more than claimed, should fail.'])
            ->assertHasTableActionErrors(['award_rupees']);
        $this->assertSame('claimed', $escrow->refresh()->deposit_status);

        $support = $this->makeUser(['admin_role' => AdminRole::Support], UserRole::Admin);
        $this->actingAs($support);
        $this->get(SecurityDepositResource::getUrl())->assertForbidden();
    }

    public function test_a_review_of_a_guest_can_be_hidden_and_the_guest_rating_follows(): void
    {
        $booking = $this->confirmedBooking();
        $review = GuestReview::query()->forceCreate([
            'booking_id' => $booking->id, 'host_id' => $booking->host_id, 'guest_id' => $booking->customer_id,
            'rating' => 1, 'comment' => 'Terrible guest, never again, avoid.', 'is_published' => true,
        ]);
        app(\App\Services\Reviews\GuestReviewService::class)->recalculate($booking->customer_id);
        $this->assertSame(1, $booking->customer->refresh()->guest_rating_count);

        Livewire::test(ListGuestReviews::class)
            ->callTableAction('hide', $review, ['reason' => 'Retaliation after a refund request, no evidence.'])
            ->assertHasNoTableActionErrors();

        $review->refresh();
        $this->assertFalse($review->is_published);
        $this->assertSame($this->admin->id, (int) $review->hidden_by);
        $this->assertSame(0, $booking->customer->refresh()->guest_rating_count);
    }

    public function test_the_host_pricing_switch_can_be_turned_on_from_fee_settings(): void
    {
        $this->assertSame(0, Settings::get('pricing_engine_enabled'));

        Livewire::test(FeeSettings::class)
            ->set('data.pricing_engine_enabled', true)
            ->set('data.pricing_max_percent_of_base', 250)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, Settings::get('pricing_engine_enabled'));
        $this->assertSame(250, Settings::get('pricing_max_percent_of_base'));
        $this->assertTrue(AuditLog::query()->where('action', 'pricing.enabled')->exists());
    }

    public function test_deposits_held_after_the_host_is_paid_still_count_as_guest_money(): void
    {
        $booking = $this->confirmedBooking(['security_deposit_minor' => 250_000]);
        $booking->escrowTransaction->forceFill(['status' => \App\Enums\EscrowStatus::ReleasedToHost])->save();

        Livewire::test(FinancialPosition::class)
            ->assertSee('₹2,500')               // the deposit, now outside "held in escrow"
            ->assertSee('Deposit awards owed');
        Livewire::test(MostSavedStays::class)->assertOk();
        Livewire::test(ReviewHealth::class)->assertSee('Guests who reviewed');
    }

    public function test_the_user_page_shows_how_someone_signs_in(): void
    {
        $guest = $this->makeUser(['phone' => '+919800000000', 'is_phone_verified' => true]);
        SocialAccount::query()->create(['user_id' => $guest->id, 'provider' => 'phone', 'provider_uid' => 'fb_1', 'phone' => '+919800000000']);
        SocialAccount::query()->create(['user_id' => $guest->id, 'provider' => 'google.com', 'provider_uid' => 'fb_2', 'email' => 'g@example.com']);

        $methods = UserResource::signInMethods($guest->load('socialAccounts'));
        sort($methods);
        $this->assertSame(['Email', 'Google', 'Phone'], $methods);
    }

    public function test_payment_messages_hide_banking_and_contact_details(): void
    {
        $clean = WebhookEventResource::redacted([
            'payload' => ['payment' => ['entity' => [
                'id' => 'pay_1', 'amount' => 500000, 'email' => 'guest@example.com', 'contact' => '+919800000000',
                'card' => ['last4' => '4242', 'network' => 'Visa'], 'vpa' => 'guest@upi',
            ]]],
        ]);
        $entity = $clean['payload']['payment']['entity'];

        $this->assertSame('pay_1', $entity['id']);
        $this->assertSame(500000, $entity['amount']);
        foreach (['email', 'contact', 'card', 'vpa'] as $key) {
            $this->assertSame('•••', $entity[$key], $key.' must be hidden');
        }
    }
}
