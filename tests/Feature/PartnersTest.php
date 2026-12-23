<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\PartnerStatus;
use App\Enums\UserRole;
use App\Filament\Resources\PartnerResource\Pages\ListPartners;
use App\Models\User;
use App\Notifications\PartnerStatusChanged;
use App\Services\Auth\FirebaseIdentity;
use App\Services\Partners\PartnerService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Freelancer partners: sign-up on the website and in the app, approval, and the admin's one-step form. */
final class PartnersTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Asha Rai', 'email' => 'Asha@Example.com', 'service_area' => 'Shillong', 'pan' => 'abcde1234f',
            'payout_method' => 'bank_account', 'account_holder' => 'Asha Rai', 'account_number' => '123456789012',
            'account_number_confirmation' => '123456789012', 'ifsc' => 'sbin0001234',
        ];
    }

    /** What the endpoint does once Firebase's token has been checked. */
    private function registerWith(FirebaseIdentity $identity): User
    {
        return app(PartnerService::class)->register(
            ['email' => 'asha@example.com', 'pan' => 'ABCDE1234F', 'ifsc' => 'SBIN0001234'] + $this->form(), null, $identity);
    }

    private function sms(string $phone): FirebaseIdentity
    {
        return new FirebaseIdentity('p-1', 'phone', null, false, $phone, null);
    }

    private function admin(AdminRole $role = AdminRole::SuperAdmin): User
    {
        $admin = $this->makeUser(['admin_role' => $role], UserRole::Admin);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        return $admin;
    }

    public function test_the_app_sign_up_creates_a_pending_partner_whose_code_is_hidden(): void
    {
        Sanctum::actingAs($this->makeUser(['phone' => '+919800000001', 'is_phone_verified' => true]), ['customer']);
        $response = $this->postJson('/api/v1/partner/register', $this->form())
            ->assertCreated()->assertJson(['role' => 'partner', 'partner_status' => 'pending']);

        $partner = User::query()->where('email', 'asha@example.com')->sole();
        $this->assertSame(UserRole::Partner, $partner->role);
        $this->assertSame(PartnerStatus::Pending, $partner->partner_status);
        $this->assertTrue($partner->is_phone_verified);
        $this->assertMatchesRegularExpression('/^PART[A-Z0-9]{4}$/', $partner->referral_code);
        $this->assertSame('ABCDE1234F', $partner->partnerProfile->pan_encrypted);
        // PAN and account number are encrypted at rest.
        $raw = json_encode(DB::table('partner_profiles')->first());
        $this->assertStringNotContainsString('ABCDE1234F', $raw);
        $this->assertStringNotContainsString('123456789012', $raw);
        Notification::assertSentTo($partner, PartnerStatusChanged::class, fn ($n) => $n->status === PartnerStatus::Pending);

        app('auth')->forgetGuards();
        $this->withToken($response->json('token'))->getJson('/api/v1/partner/dashboard')->assertOk()
            ->assertJson(['status' => 'pending', 'status_label' => 'Pending Approval', 'code' => null, 'share_url' => null]);
        $this->withToken($response->json('token'))->getJson('/api/v1/account')->assertJson(['partner' => ['status' => 'pending']]);
    }

    public function test_sign_up_needs_a_number_proven_by_sms_and_valid_details(): void
    {
        $this->postJson('/api/v1/partner/register', $this->form())->assertJsonValidationErrors('phone');
        $this->postJson('/api/v1/partner/register', $this->form(['pan' => 'NOPE', 'account_number_confirmation' => '1']))
            ->assertJsonValidationErrors(['pan', 'account_number']);

        // A forged token, and a Google sign-in where an SMS code was needed.
        $forged = $this->postJson('/api/v1/partner/register', $this->form(['id_token' => str_repeat('x', 120)]));
        $this->assertContains($forged->status(), [422, 503]);
        try {
            $this->registerWith(new FirebaseIdentity('g-1', 'google.com', 'x@gmail.com', true, null, 'X'));
            $this->fail('Google cannot prove a phone number.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('id_token', $e->errors());
        }
        $this->assertDatabaseCount('users', 0);

        $partner = $this->registerWith($this->sms('+919800000001'));
        $this->assertSame(['+919800000001', true, PartnerStatus::Pending], [$partner->phone, $partner->is_phone_verified, $partner->partner_status]);
    }

    public function test_a_refused_sign_up_leaves_nothing_behind(): void
    {
        $this->makeUser(['email' => 'asha@example.com']);
        try {
            $this->registerWith($this->sms('+919800000002'));
            $this->fail('The email belongs to someone else.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_hosts_admins_and_existing_partners_cannot_sign_up(): void
    {
        foreach ([UserRole::Host, UserRole::Admin, UserRole::Partner] as $i => $role) {
            $user = $this->makeUser(['phone' => '+91980000001'.$i, 'is_phone_verified' => true], $role);
            Sanctum::actingAs($user, ['*']);
            $this->postJson('/api/v1/partner/register', $this->form())->assertJsonValidationErrors('phone');
            $this->assertSame($role, $user->refresh()->role);
        }
    }

    public function test_the_website_walks_from_number_to_form_to_dashboard(): void
    {
        $this->get('/partner')->assertOk()->assertSee('verify your mobile number');
        $this->assertSame(route('partner.show'), session('url.intended'));
        $this->get('/partner/dashboard')->assertRedirect();

        $guest = $this->makeUser(['phone' => '+919800000003', 'is_phone_verified' => false]);
        $this->actingAs($guest)->get('/partner')->assertSee('verify your mobile number')->assertDontSee('Send for review');
        $this->actingAs($guest)->post('/partner/register', $this->form())->assertSessionHasErrors('phone');

        $guest->forceFill(['is_phone_verified' => true])->save();
        $this->actingAs($guest)->get('/partner')->assertSee('Send for review');
        $this->actingAs($guest)->post('/partner/register', $this->form(['payout_method' => 'vpa', 'vpa' => 'asha@okicici']))
            ->assertRedirect(route('partner.dashboard'));

        $partner = $guest->fresh();
        $this->actingAs($partner)->get('/partner')->assertRedirect(route('partner.dashboard'));
        $this->actingAs($partner)->get('/partner/dashboard')->assertOk()->assertSee('Pending Approval')
            ->assertSee('Refer &amp; Earn', false)->assertSee('Earnings &amp; Payouts', false)
            ->assertDontSee($partner->referral_code)->assertDontSee('asha@okicici');
        // Partners never land in the host sign-up or the host desk.
        $this->actingAs($partner)->get('/host')->assertRedirect(route('partner.dashboard'));
        $this->actingAs($partner)->get('/become-a-host')->assertRedirect(route('partner.dashboard'));
    }

    public function test_changing_the_number_on_the_profile_makes_it_unverified(): void
    {
        $guest = $this->makeUser(['phone' => '+919800000004', 'is_phone_verified' => true]);
        Sanctum::actingAs($guest, ['*']);
        $this->patchJson('/api/v1/account', ['phone' => '+919800000005'])->assertOk();
        $this->assertFalse($guest->refresh()->is_phone_verified);
        $this->postJson('/api/v1/partner/register', $this->form())->assertJsonValidationErrors('phone');
    }

    public function test_an_admin_approves_and_suspends_from_the_queue(): void
    {
        $partner = $this->makeUser(['phone' => '+919800000006', 'is_phone_verified' => true]);
        $this->actingAs($partner)->post('/partner/register', $this->form());
        $partner = $partner->fresh();

        $this->admin();
        Livewire::test(ListPartners::class)->assertCanSeeTableRecords([$partner])
            ->mountTableAction('details', $partner)->assertSee('ABCDE1234F')->assertSee('123456789012')->unmountTableAction()
            ->callTableAction('approve', $partner);
        $this->assertSame(PartnerStatus::Approved, $partner->refresh()->partner_status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'partner.kyc_viewed', 'entity_id' => $partner->id]);
        Notification::assertSentTo($partner, PartnerStatusChanged::class, fn ($n) => $n->status === PartnerStatus::Approved);
        $this->actingAs($partner)->get('/partner/dashboard')->assertSee($partner->referral_code)
            ->assertSee(url('/host').'?ref='.$partner->referral_code);

        $this->admin();
        Livewire::test(ListPartners::class, ['activeTab' => 'approved'])
            ->callTableAction('suspendPartner', $partner, ['reason' => 'Signed up fake hosts']);
        $this->assertSame(PartnerStatus::Suspended, $partner->refresh()->partner_status);
        Sanctum::actingAs($partner, ['customer', 'partner']);
        $this->getJson('/api/v1/partner/dashboard')->assertJson(['status' => 'suspended', 'code' => null]);
    }

    public function test_the_quick_create_form_makes_an_approved_partner_with_a_working_code(): void
    {
        $this->admin();
        Livewire::test(ListPartners::class)->callAction('createPartner', [
            'name' => 'Field Agent', 'phone' => '9876543210', 'email' => 'Agent@example.com', 'service_area' => 'Guwahati',
        ])->assertHasNoActionErrors();

        $partner = User::query()->where('phone', '+919876543210')->sole();
        $this->assertSame([UserRole::Partner, PartnerStatus::Approved, 'agent@example.com'],
            [$partner->role, $partner->partner_status, $partner->email]);
        $this->getJson('/api/v1/referrals/validate/'.$partner->referral_code)->assertOk()->assertJson(['referrer_role' => 'partner']);
        Notification::assertSentTo($partner, PartnerStatusChanged::class, fn ($n) => $n->status === PartnerStatus::Approved);

        // With a payout account, and never a second account on the same number.
        Livewire::test(ListPartners::class)->callAction('createPartner', [
            'name' => 'Second Agent', 'phone' => '9876543211', 'email' => 'two@example.com', 'service_area' => 'Guwahati',
            'pan' => 'ABCDE1234F', 'payout_method' => 'bank_account', 'account_holder' => 'Second Agent',
            'account_number' => '123456789012', 'ifsc' => 'SBIN0001234',
        ])->assertHasNoActionErrors();
        $this->assertSame('Bank ••9012', User::query()->where('email', 'two@example.com')->sole()->partnerProfile->payoutLabel());
        Livewire::test(ListPartners::class)->callAction('createPartner', [
            'name' => 'Copy', 'phone' => '9876543210', 'email' => 'copy@example.com', 'service_area' => 'Guwahati',
        ])->assertHasActionErrors(['phone']);
    }

    public function test_support_staff_see_partners_but_cannot_decide_or_create(): void
    {
        $partner = $this->makeUser([], UserRole::Partner);
        $partner->forceFill(['partner_status' => PartnerStatus::Pending])->save();
        $this->admin(AdminRole::Support);
        Livewire::test(ListPartners::class)->assertCanSeeTableRecords([$partner])->assertActionHidden('createPartner')
            ->assertTableActionHidden('approve', $partner)->assertTableActionHidden('details', $partner);
    }
}
