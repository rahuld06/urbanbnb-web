<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Filament\Pages\HostReviewDashboard;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * Manual payouts end to end through the real pages: the host saves bank
 * details, the admin sees them on Host Review and verifies them, and the
 * host can then be paid.
 */
final class HostBankDetailsFlowTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'manual', 'payments.razorpayx.key_id' => null]);
    }

    public function test_host_saves_admin_sees_and_verifies(): void
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill(['razorpayx_fund_account_id' => null, 'bank_validated_at' => null, 'is_bank_mandate_verified' => false])->save();
        $this->makeListing($host);

        // Host saves on their payout page.
        $this->actingAs($host)
            ->post(route('host.payout-account.update'), [
                'method' => 'bank_account', 'account_holder' => 'Rahul Das', 'ifsc' => 'HDFC0002282',
                'account_number' => '50100123456789', 'account_number_confirmation' => '50100123456789',
            ])->assertSessionHas('status');
        $this->get(route('host.payout-account'))->assertOk()
            ->assertSee('Saved. Our team is checking it')->assertSee('••6789')
            ->assertDontSee('Not set up yet')->assertSee('after check-out');

        // Admin sees the real details on Host Review and verifies them.
        $admin = $this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get(HostReviewDashboard::getUrl(['host_id' => $host->id]))->assertOk()
            ->assertSee('Rahul Das')->assertSee('50100123456789')->assertSee('HDFC0002282')
            ->assertSee('Listings (1)')->assertSee('Verify bank details')
            ->assertDontSee('raw_block');

        request()->merge(['host_id' => $host->id]);
        Livewire::withQueryParams(['host_id' => $host->id])
            ->test(HostReviewDashboard::class)
            ->call('verifyBank');

        $profile = $host->hostProfile->refresh();
        $this->assertNotNull($profile->bank_validated_at);
        $this->assertTrue($profile->canReceivePayouts());
        $this->assertDatabaseHas('audit_logs', ['action' => 'host.bank_verified_manually']);

        // Support staff (no money rights) see only the last 4 digits and no buttons.
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::Support], UserRole::Admin));
        $this->get(HostReviewDashboard::getUrl(['host_id' => $host->id]))->assertOk()
            ->assertDontSee('50100123456789')->assertSee('···· 6789')->assertDontSee('Revoke verification');
    }
}
