<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\HostStatus;
use App\Enums\UserRole;
use App\Enums\VerificationDocumentType;
use App\Filament\Resources\HostLedgerResource\Pages\ListHostLedger;
use App\Filament\Resources\HostProfileResource\Pages\ReviewHostProfile;
use App\Services\BookingService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Services\Verification\KycArchive;
use App\Services\Verification\VerificationService;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;
use ZipArchive;

/** The admin host dossier, the KYC download and the host ledger. */
final class HostDossierAdminTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->actingAs($this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_dossier_shows_tabs_contacts_and_property_location(): void
    {
        $host = $this->makeHost();
        $this->giveLegalDetails($host);

        $this->get("/admin/host-profiles/{$host->hostProfile->id}")->assertOk()
            ->assertSee('KYC documents')->assertSee('Address and location')->assertSee('Tax and legal')
            ->assertSee('Bank and payouts')->assertSee('Download all KYC');

        $this->get("/admin/host-profiles/{$host->hostProfile->id}?tab=host-dossier-address-and-location-tab")->assertOk()
            ->assertSee('google.com/maps', false);
    }

    public function test_kyc_zip_holds_every_document_and_is_audited(): void
    {
        $host = $this->makeHost();
        $this->giveLegalDetails($host);
        $verify = app(VerificationService::class);
        foreach ($this->kycDocumentsForApproval() as [$type, $side]) {
            $verify->submit($host, VerificationDocumentType::from($type), UploadedFile::fake()->create("{$type}.pdf", 50, 'application/pdf'), side: $side);
        }

        $response = app(KycArchive::class)->download($host->hostProfile->refresh());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->getFile()->getPathname()));
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i));
        $zip->close();

        $this->assertCount(7, $names); // six documents and the summary
        $this->assertTrue($names->contains('summary.txt'));
        $this->assertTrue($names->contains(fn ($n) => str_contains($n, 'government_id-back')));
        $this->assertDatabaseHas('audit_logs', ['action' => 'host.kyc_downloaded']);

        Livewire::test(ReviewHostProfile::class, ['record' => $host->hostProfile->getRouteKey()])
            ->callAction('downloadKyc')->assertHasNoActionErrors();
    }

    public function test_a_decided_host_can_go_back_to_pending_with_a_reason(): void
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill(['status' => HostStatus::Rejected, 'rejection_reason' => 'Blurry PAN'])->save();

        Livewire::test(ReviewHostProfile::class, ['record' => $host->hostProfile->getRouteKey()])
            ->callAction('backToPending', data: ['reason' => 'Host sent a clearer PAN by email.'])
            ->assertHasNoActionErrors();

        $profile = $host->hostProfile->refresh();
        $this->assertSame(HostStatus::PendingReview, $profile->status);
        $this->assertNull($profile->rejection_reason);
        $this->assertDatabaseHas('audit_logs', ['action' => 'host.moved_to_pending', 'reason' => 'Host sent a clearer PAN by email.']);
    }

    public function test_ledger_totals_follow_escrow_and_the_period(): void
    {
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'manual']);
        $this->fakeRazorpay();

        $host = $this->makeHost();
        $host->hostProfile->forceFill(['payout_method' => 'bank_account', 'bank_account_holder' => 'Test Host',
            'bank_ifsc' => 'HDFC0001234', 'bank_account_last4' => '6789', 'bank_account_number_encrypted' => '50100123456789'])->save();
        $listing = $this->makeListing($host);
        $quiet = $this->makeHost();

        $svc = app(BookingService::class);
        $booking = $svc->createRequest($this->makeUser(), $listing, CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-22'), 2)['booking'];
        $e = $booking->escrowTransaction;
        $svc->handleAuthorized($e, new AuthorizationResult('pay_test_1', $e->gross_amount_minor, 'upi', now()->addDays(2)));
        $svc->approve($booking->refresh(), $host);
        $e->refresh();
        $this->makeUnit($listing, 'Garden room');
        $this->makeUnit($listing, 'Terrace room');

        $page = Livewire::test(ListHostLedger::class)->assertCanSeeTableRecords([$host->hostProfile, $quiet->hostProfile]);
        $row = $page->instance()->getTableRecords()->firstWhere('id', $host->hostProfile->id);
        $this->assertSame(1, (int) $row->properties);
        $this->assertSame(2, (int) $row->rooms);
        $this->assertSame(1, (int) $row->bookings);
        $this->assertSame($e->gross_amount_minor, (int) $row->gross_minor);
        $this->assertSame($e->platform_commission_minor + $e->guest_service_fee_minor, (int) $row->commission_minor);
        $this->assertSame($e->host_payout_minor, (int) $row->held_minor);
        $this->assertSame(0, (int) $row->released_minor);

        // A period before the payment leaves the host listed, with nothing in it.
        $earlier = Livewire::test(ListHostLedger::class)
            ->filterTable('period', ['from' => '2026-01-01', 'until' => '2026-06-30']);
        $row = $earlier->instance()->getTableRecords()->firstWhere('id', $host->hostProfile->id);
        $this->assertSame(0, (int) $row->gross_minor);
        $this->assertSame(0, (int) $row->bookings);
        $this->assertSame(2, (int) $row->rooms);

        $csv = Livewire::test(ListHostLedger::class)->call('downloadCsv');
        $csv->assertFileDownloaded();
        $this->assertDatabaseHas('audit_logs', ['action' => 'export.csv']);
    }
}
