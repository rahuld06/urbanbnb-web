<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PartnerStatus;
use App\Enums\UserRole;
use App\Models\HostProfile;
use App\Notifications\HostRegistered;
use App\Notifications\PartnerStatusChanged;
use App\Notifications\VerifyEmail;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Guests are shown care@, hosts and partners hostsupport@, and both come from one place. */
final class SupportEmailsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const GUEST = 'mailto:care@urbanbnb.in';

    private const HOST = 'mailto:hostsupport@urbanbnb.in';

    public function test_app_config_exposes_both_inboxes_without_signing_in(): void
    {
        $this->getJson('/api/v1/app-config')->assertOk()
            ->assertJson(['guest_support_email' => 'care@urbanbnb.in', 'host_support_email' => 'hostsupport@urbanbnb.in',
                'host_referral_reward_inr' => 500, 'partner_referral_reward_inr' => 1000]);
    }

    public function test_the_config_value_and_an_admin_change_both_reach_the_apps_and_the_pages(): void
    {
        config(['urbanbnb.support.host_email' => 'desk@example.com']);
        $this->getJson('/api/v1/app-config')->assertJson(['host_support_email' => 'desk@example.com']);
        $this->get('/host')->assertSee('mailto:desk@example.com', false);

        Settings::set('guest_support_email', 'hello@example.com');
        $this->getJson('/api/v1/app-config')->assertJson(['guest_support_email' => 'hello@example.com']);
        $this->get('/help')->assertSee('mailto:hello@example.com', false);
    }

    public function test_guest_pages_link_care_and_host_and_partner_pages_link_hostsupport(): void
    {
        $this->get('/')->assertSee(self::GUEST, false)->assertDontSee(self::HOST, false);
        $this->get('/help')->assertSee(self::GUEST, false)->assertSee(self::HOST, false);
        foreach (['/host', '/partner'] as $path) {
            $this->get($path)->assertOk()->assertSee(self::HOST, false)->assertDontSee(self::GUEST, false);
        }

        $host = $this->makeHost();
        foreach (['/host/dashboard', '/host/verification', '/host/payout-account', '/host/referrals'] as $path) {
            $this->actingAs($host)->get($path)->assertOk()->assertSee(self::HOST, false)->assertDontSee(self::GUEST, false);
        }
        $this->actingAs($this->makeUser())->get('/become-a-host')->assertOk()->assertSee(self::HOST, false);
    }

    public function test_emails_sign_off_with_the_right_inbox(): void
    {
        $guest = $this->makeUser();
        $this->assertStringContainsString(self::GUEST, (string) (new VerifyEmail)->toMail($guest)->render());

        $host = $this->makeHost();
        $profile = HostProfile::query()->with('user')->where('user_id', $host->id)->firstOrFail();
        $this->assertStringContainsString(self::HOST, (string) (new HostRegistered($profile, 'host'))->toMail($host)->render());

        $partner = $this->makeUser(['referral_code' => null], UserRole::Partner);
        $mail = (new PartnerStatusChanged(PartnerStatus::Pending))->toMail($partner);
        $this->assertSame('hostsupport@urbanbnb.in', $mail->from[0]);
        $this->assertStringContainsString('under review', (string) $mail->render());
    }
}
