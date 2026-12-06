<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\HostStatus;
use App\Enums\UserRole;
use App\Filament\Resources\HostProfileResource\Pages\ListHostProfiles;
use App\Models\HostProfile;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** The host app's payout form and the host phone number. */
final class HostAppPayoutAndPhoneTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private function pendingHost(array $user = []): User
    {
        $host = $this->makeUser($user, UserRole::Host);
        HostProfile::query()->forceCreate(['user_id' => $host->id, 'display_name' => 'New Host', 'status' => HostStatus::PendingReview]);

        return $host;
    }

    public function test_app_saves_a_bank_account_with_manual_payouts_and_no_password(): void
    {
        config(['payments.payout_driver' => 'manual', 'payments.razorpayx.key_id' => null]);
        Http::fake();
        Sanctum::actingAs($host = $this->pendingHost(), ['*']);

        $this->postJson('/api/v1/host/payouts/bank-account', [
            'method' => 'bank_account',
            'account_holder' => 'ASHA DKHAR',
            'ifsc' => 'hdfc0001234',
            'account_number' => '50100123454401',
            'account_number_confirmation' => '50100123454401',
        ])->assertCreated()
            ->assertJsonPath('verification', 'pending')
            ->assertJsonPath('message', 'Saved. Our team will check these details before your first payout.');

        Http::assertNothingSent();
        $profile = $host->hostProfile()->first();
        $this->assertSame('4401', $profile->bank_account_last4);
        $this->assertSame('HDFC0001234', $profile->bank_ifsc);

        $this->getJson('/api/v1/host/payouts/bank-account')
            ->assertOk()->assertJsonPath('verification', 'pending')
            ->assertJsonPath('label', 'Bank ••4401');
    }

    public function test_app_saves_upi_too(): void
    {
        config(['payments.payout_driver' => 'manual']);
        Sanctum::actingAs($host = $this->pendingHost(), ['*']);

        $this->postJson('/api/v1/host/payouts/bank-account', [
            'method' => 'vpa', 'account_holder' => 'ASHA DKHAR', 'vpa' => 'asha@okhdfcbank',
        ])->assertCreated()->assertJsonPath('label', 'UPI as**@okhdfcbank');
    }

    public function test_google_sign_up_must_give_a_phone_to_become_a_host(): void
    {
        Sanctum::actingAs($user = $this->makeUser(['phone' => null]), ['*']);

        $this->postJson('/api/v1/customer/host-application', ['display_name' => 'Pine Stays'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertNull($user->fresh()->hostProfile);

        $this->postJson('/api/v1/customer/host-application', ['display_name' => 'Pine Stays', 'phone' => '098765 43210'])
            ->assertCreated();

        $user->refresh();
        $this->assertSame('+919876543210', $user->phone);
        $this->assertFalse((bool) $user->is_phone_verified);
        $this->assertSame(UserRole::Host, $user->role);
    }

    public function test_phone_sign_up_keeps_its_verified_number(): void
    {
        Sanctum::actingAs($user = $this->makeUser(['phone' => '+919812345678', 'is_phone_verified' => true]), ['*']);

        $this->postJson('/api/v1/customer/host-application', ['display_name' => 'Pine Stays'])->assertCreated();

        $this->assertSame('+919812345678', $user->fresh()->phone);
        $this->assertTrue((bool) $user->fresh()->is_phone_verified);
    }

    public function test_a_number_used_by_another_account_is_refused(): void
    {
        $this->makeUser(['phone' => '+919876543210']);
        Sanctum::actingAs($this->makeUser(['phone' => null]), ['*']);

        $this->postJson('/api/v1/customer/host-application', ['display_name' => 'Pine Stays', 'phone' => '9876543210'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
    }

    public function test_host_desk_asks_for_a_missing_phone(): void
    {
        $host = $this->pendingHost(['phone' => null]);
        $this->actingAs($host)->get(route('host.pending'))->assertOk()->assertSee('Add your mobile number');

        $host->forceFill(['phone' => '+919876543210'])->save();
        $this->actingAs($host)->get(route('host.pending'))->assertOk()->assertDontSee('Add your mobile number');
    }

    public function test_admin_hosts_list_shows_phone_and_filters_hosts_without_one(): void
    {
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $with = $this->pendingHost(['phone' => '+919876543210'])->hostProfile;
        $without = $this->pendingHost(['phone' => null])->hostProfile;

        Livewire::test(ListHostProfiles::class)
            ->assertSee('+919876543210')
            ->filterTable('phone', false)
            ->assertCanSeeTableRecords([$without])
            ->assertCanNotSeeTableRecords([$with]);
    }
}
