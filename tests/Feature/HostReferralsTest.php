<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\HostStatus;
use App\Enums\ListingStatus;
use App\Enums\PartnerStatus;
use App\Enums\ReferralStatus;
use App\Enums\UserRole;
use App\Filament\Resources\HostReferralResource;
use App\Filament\Resources\HostReferralResource\Pages\ListHostReferrals;
use App\Models\HostReferral;
use App\Models\RewardLedgerEntry;
use App\Models\User;
use App\Notifications\ReferralRewarded;
use App\Services\Referrals\ReferralCodes;
use App\Services\Referrals\ReferralRewards;
use App\Services\Referrals\ReferralSummary;
use App\Services\Users\DeleteUser;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Referral codes on host sign-up, and the reward once the host is verified with a listing live. */
final class HostReferralsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function partner(PartnerStatus $status = PartnerStatus::Approved, array $attrs = []): User
    {
        $partner = $this->makeUser($attrs, UserRole::Partner);
        $partner->forceFill(['partner_status' => $status])->save();
        ReferralCodes::ensure($partner);

        return $partner;
    }

    private function host(): User
    {
        $host = $this->makeHost();
        ReferralCodes::ensure($host);

        return $host;
    }

    /** Signs up as a host in the app. */
    private function signUp(?string $code, array $user = []): \Illuminate\Testing\TestResponse
    {
        $guest = $this->makeUser($user + ['phone' => '+9198'.random_int(10000000, 99999999)]);
        Sanctum::actingAs($guest, ['customer']);

        return $this->postJson('/api/v1/host/register', ['display_name' => 'New Host', 'referral_code' => $code]);
    }

    private function referral(User $referrer): HostReferral
    {
        $this->signUp($referrer->referral_code)->assertSuccessful();

        return HostReferral::query()->latest('id')->firstOrFail();
    }

    private function approveKyc(HostReferral $referral): void
    {
        $referral->referredHost->hostProfile->forceFill(['status' => HostStatus::Approved])->save();
    }

    private function admin(): void
    {
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_a_host_code_and_an_approved_partner_code_both_link_the_new_host(): void
    {
        foreach ([[$this->host(), 'host', 'wallet_credit', '500.00', 'UBNB'], [$this->partner(), 'partner', 'bank_payout', '1000.00', 'PART']]
            as [$referrer, $role, $type, $amount, $prefix]) {
            $this->assertMatchesRegularExpression("/^{$prefix}[A-Z0-9]{4}$/", $referrer->referral_code);
            // Spaces and small letters are forgiven.
            $this->signUp('  '.strtolower($referrer->referral_code).' ')->assertSuccessful();

            $referral = HostReferral::query()->where('referrer_id', $referrer->id)->sole();
            $this->assertSame([$role, $type, $amount, ReferralStatus::Pending, $referrer->referral_code],
                [$referral->referrer_role, $referral->reward_type, $referral->reward_amount, $referral->status, $referral->referral_code_used]);
            $this->assertSame($referrer->id, $referral->referredHost->referred_by_user_id);
            $this->assertStringStartsWith('UBNB', $referral->referredHost->referral_code);
        }
    }

    public function test_the_code_is_optional_and_a_bad_one_stops_the_sign_up_without_leaving_half_a_host(): void
    {
        $this->signUp(null)->assertSuccessful();
        $this->assertDatabaseCount('host_referrals', 0);

        $this->signUp('UBNBZZZZ', ['email' => 'half@example.com'])->assertJsonValidationErrors('referral_code');
        $half = User::query()->where('email', 'half@example.com')->sole();
        $this->assertSame(UserRole::Customer, $half->role);
        $this->assertNull($half->hostProfile);
    }

    public function test_pending_and_suspended_partner_codes_are_refused_with_a_clear_reason(): void
    {
        foreach ([[PartnerStatus::Pending, 'PARTNER_PENDING', 'waiting for approval'], [PartnerStatus::Suspended, 'PARTNER_SUSPENDED', 'suspended']]
            as [$status, $reason, $words]) {
            $code = $this->partner($status)->referral_code;
            $answer = $this->getJson("/api/v1/referrals/validate/{$code}")->assertUnprocessable()->assertJson(['valid' => false, 'code' => $reason]);
            $this->assertStringContainsString($words, $answer->json('message'));
            $this->signUp($code)->assertJsonValidationErrors('referral_code');
        }
        $this->assertDatabaseCount('host_referrals', 0);
    }

    public function test_the_live_check_never_gives_away_who_owns_the_code(): void
    {
        $host = $this->host();
        $answer = $this->getJson('/api/v1/referrals/validate/'.strtolower($host->referral_code))->assertOk()
            ->assertJson(['valid' => true, 'referral_code' => $host->referral_code, 'referrer_role' => 'host']);
        $this->assertStringNotContainsString($host->name, $answer->getContent());
        $this->getJson('/api/v1/referrals/validate/NOPE1234')->assertUnprocessable()->assertJson(['code' => 'UNKNOWN_CODE']);
        // The website asks its own address, which knows the session.
        $this->actingAs($host)->getJson('/referrals/validate/'.$host->referral_code)->assertJson(['code' => 'SELF_REFERRAL']);
    }

    public function test_nobody_can_refer_themselves_by_account_email_or_phone(): void
    {
        $code = $this->partner(attrs: ['email' => 'me@example.com', 'phone' => '+919800011111'])->referral_code;

        // The same number written differently; and the same inbox in capitals.
        $this->signUp($code, ['phone' => '09800011111'])->assertJsonValidationErrors(['referral_code' => 'your own']);
        if (config('database.default') === 'sqlite') {   // MySQL's unique index already refuses this pair
            $this->signUp($code, ['email' => 'ME@example.com'])->assertJsonValidationErrors(['referral_code' => 'your own']);
        }

        $host = $this->host();
        Sanctum::actingAs($host, ['customer', 'host']);
        $this->getJson('/api/v1/referrals/validate/'.$host->referral_code)->assertUnprocessable()->assertJson(['code' => 'SELF_REFERRAL']);
        $this->assertDatabaseCount('host_referrals', 0);
    }

    public function test_the_reward_waits_for_kyc_a_listing_and_an_admin_and_is_credited_once(): void
    {
        $partner = $this->partner();
        $referral = $this->referral($partner);

        // Only a listing.
        $listing = $this->makeListing($referral->referredHost, ['status' => ListingStatus::Draft]);
        $listing->forceFill(['status' => ListingStatus::Approved])->save();
        $this->assertSame(ReferralStatus::Pending, $referral->refresh()->status);

        $this->approveKyc($referral);
        $this->assertSame(ReferralStatus::Qualified, $referral->refresh()->status);
        $this->assertDatabaseCount('reward_ledger_entries', 0);
        Notification::assertNotSentTo($partner, ReferralRewarded::class);
        $this->assertSame(1, ReferralSummary::for($partner)['counts']['pending']);

        $this->admin();
        $this->assertSame('1', HostReferralResource::getNavigationBadge());
        Livewire::test(ListHostReferrals::class)->callTableAction('approveReferral', $referral);
        $this->assertNull(HostReferralResource::getNavigationBadge());
        $referral->refresh();
        $this->assertSame(ReferralStatus::Rewarded, $referral->status);
        $this->assertNotNull($referral->qualified_at);
        $this->assertNotNull($referral->rewarded_at);
        $entry = RewardLedgerEntry::query()->sole();
        $this->assertSame([$partner->id, '1000.00', 'bank_payout', null], [$entry->user_id, $entry->amount, $entry->reward_type, $entry->paid_at]);

        // Everything that could fire again.
        try {
            app(ReferralRewards::class)->approve($referral);
            $this->fail('Credited twice.');
        } catch (\DomainException) {
        }
        app(ReferralRewards::class)->evaluate($referral->referred_host_id);
        $this->makeListing($referral->referredHost);
        $referral->referredHost->hostProfile->forceFill(['status' => HostStatus::Suspended])->save();
        $this->approveKyc($referral->fresh());
        $this->assertDatabaseCount('reward_ledger_entries', 1);
        Notification::assertSentToTimes($partner, ReferralRewarded::class, 1);
        $this->assertSame('hostsupport@urbanbnb.in', (new ReferralRewarded($referral))->toMail($partner)->from[0]);
    }

    public function test_kyc_first_then_the_listing_works_too_and_keeps_the_promised_amount(): void
    {
        $host = $this->host();
        $referral = $this->referral($host);
        config(['urbanbnb.referrals.host.reward_inr' => 50.0]);   // lowered later: the promise stands

        $this->approveKyc($referral);
        $this->assertSame(ReferralStatus::Pending, $referral->refresh()->status);
        $this->makeListing($referral->referredHost);
        app(ReferralRewards::class)->approve($referral);

        $summary = ReferralSummary::for($host->fresh());
        $this->assertSame([500.0, 500.0, 1, 0], [$summary['total_earned_inr'], $summary['balance_inr'],
            $summary['counts']['rewarded'], $summary['counts']['pending']]);
    }

    public function test_a_suspended_partners_reward_waits_for_an_admin(): void
    {
        $partner = $this->partner();
        $referral = $this->referral($partner);
        $partner->forceFill(['partner_status' => PartnerStatus::Suspended])->save();
        $this->approveKyc($referral);
        $this->makeListing($referral->referredHost);
        $this->assertSame(ReferralStatus::Qualified, $referral->refresh()->status);
        $this->assertDatabaseCount('reward_ledger_entries', 0);

        $this->admin();
        $page = Livewire::test(ListHostReferrals::class)
            ->filterTable('status', 'qualified')->filterTable('referrer_role', 'partner')->assertCanSeeTableRecords([$referral])
            ->filterTable('referrer_role', 'host')->assertCanNotSeeTableRecords([$referral])->resetTableFilters();
        $page->mountTableAction('approveReferral', $referral)->assertSee('Careful: this referrer is suspended')->unmountTableAction();
        $page->callTableAction('rejectReferral', $referral, ['reason' => 'Fake host']);
        $this->assertSame(ReferralStatus::Rejected, $referral->refresh()->status);
        $page->callTableAction('approveReferral', $referral);
        $this->assertSame(ReferralStatus::Rewarded, $referral->refresh()->status);

        $page->callTableAction('markRewardPaid', $referral, ['reference' => 'N123456789']);
        $entry = RewardLedgerEntry::query()->sole();
        $this->assertSame('N123456789', $entry->payout_reference);
        $this->assertNotNull($entry->paid_at);
    }

    public function test_a_rejected_referral_is_not_paid_later_and_cannot_be_approved_before_it_is_earned(): void
    {
        $referral = $this->referral($this->host());
        app(ReferralRewards::class)->reject($referral, 'Duplicate person');
        try {
            app(ReferralRewards::class)->approve($referral);
            $this->fail('Approved a reward nobody earned.');
        } catch (\DomainException) {
        }
        $this->approveKyc($referral);
        $this->makeListing($referral->referredHost);
        $this->assertSame(ReferralStatus::Rejected, $referral->refresh()->status);
        $this->assertDatabaseCount('reward_ledger_entries', 0);
    }

    public function test_the_ref_link_survives_sign_in_and_fills_in_the_website_form(): void
    {
        $code = $this->host()->referral_code;
        $this->get('/host?ref='.strtolower($code))->assertOk()->assertSee($code);
        $this->get('/host?ref=<script>')->assertOk();                       // junk does not replace it
        $guest = $this->makeUser(['phone' => '+919800022222']);
        $this->actingAs($guest)->get('/become-a-host')->assertOk()->assertSee($code);
    }

    public function test_the_website_form_records_the_referral_and_forgets_the_link(): void
    {
        foreach (['public', 'local', 'private'] as $disk) {
            Storage::fake($disk);
        }
        config(['payments.razorpayx.key_id' => null]);
        $host = $this->host();
        $form = [
            'first_name' => 'Dapbiang', 'last_name' => 'Lyngdoh', 'phone' => '98765 43210', 'residence_city' => 'Shillong',
            'residence_state' => 'Meghalaya', 'host_relationship' => 'owner', 'property_name' => 'Pine View Homestay',
            'property_type' => 'homestay', 'property_state' => 'Meghalaya', 'locality' => 'Shillong',
            'address' => '12 Laitumkhrah Main Road, near Don Bosco Square', 'pincode' => '793003',
            'maps_url' => 'https://www.google.com/maps/place/Pine+View/@25.5712,91.8971,17z/data=!4m6',
            'bedrooms' => 2, 'bathrooms' => 1, 'max_guests' => 4,
            'description' => 'A quiet pine-wood homestay with a view of the hills, ten minutes from Police Bazar.',
            'amenities' => ['wifi'], 'nightly_rate' => 2500, 'check_in_time' => '13:00', 'check_out_time' => '10:30',
            'photos' => array_map(fn ($n) => UploadedFile::fake()->image("$n.jpg", 1200, 800), ['a', 'b', 'c']),
            'id_document' => UploadedFile::fake()->create('id.pdf', 300, 'application/pdf'),
            'ownership_document' => UploadedFile::fake()->create('bill.pdf', 200, 'application/pdf'),
            'legal_name' => 'Dapbiang Lyngdoh', 'business_type' => 'individual', 'pan' => 'abcde1234f',
            'payout_method' => 'bank_account', 'account_holder' => 'Dapbiang Lyngdoh', 'bank_name' => 'SBI',
            'account_number' => '123456789012', 'account_number_confirmation' => '123456789012', 'ifsc' => 'sbin0001234',
            'agree_accuracy' => '1', 'agree_rules' => '1', 'agree_commission' => '1', 'signature' => 'Dapbiang Lyngdoh',
        ];
        $guest = $this->makeUser();
        $this->actingAs($guest)->withSession(['host_referral_code' => $host->referral_code]);

        $this->postJson(route('host.apply'), $form + ['referral_code' => 'UBNBZZZZ'])->assertJsonValidationErrors('referral_code');
        $this->postJson(route('host.apply'), $form + ['referral_code' => $host->referral_code])->assertOk();
        $this->assertSame($host->id, HostReferral::query()->sole()->referrer_id);
        $this->assertNull(session('host_referral_code'));
    }

    public function test_a_host_sees_code_counts_and_masked_names_on_the_website_and_in_the_app(): void
    {
        $host = $this->makeHost();   // joined before codes existed
        $this->assertNull($host->referral_code);
        $page = $this->actingAs($host)->get('/host/referrals')->assertOk();
        $code = $host->refresh()->referral_code;
        $page->assertSee($code)->assertSee(url('/host').'?ref='.$code);

        $this->signUp($code, ['name' => 'Bandashisha Kharkongor'])->assertSuccessful();
        $this->actingAs($host)->get('/host/referrals')->assertSee('B**** K****')->assertDontSee('Bandashisha');
        Sanctum::actingAs($host, ['customer', 'host']);
        $this->getJson('/api/v1/host/referrals')->assertOk()->assertJson(['code' => $code, 'counts' => ['pending' => 1, 'rewarded' => 0],
            'total_earned_inr' => 0, 'referrals' => [['host' => 'B**** K****', 'status' => 'pending']]]);
    }

    public function test_an_account_with_an_unpaid_reward_cannot_be_deleted(): void
    {
        $partner = $this->partner();
        $referral = $this->referral($partner);
        $this->approveKyc($referral);
        $this->makeListing($referral->referredHost);
        $admin = $this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin);
        $this->assertStringContainsString('referral reward', (string) app(DeleteUser::class)->blocker($partner, $admin));
        app(ReferralRewards::class)->approve($referral);
        $this->assertStringContainsString('referral reward', (string) app(DeleteUser::class)->blocker($partner, $admin));
        $this->assertTrue(app(DeleteUser::class)->hasHistory($partner));
    }
}
