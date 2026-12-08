<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\BookingStatus;
use App\Enums\HostStatus;
use App\Enums\InvoiceType;
use App\Enums\UserRole;
use App\Enums\VerificationDocumentType;
use App\Enums\VerificationStatus;
use App\Models\Booking;
use App\Models\HostProfile;
use App\Models\NotificationLog;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Notifications\BookingDeclined;
use App\Notifications\BookingUpdate;
use App\Notifications\HostBookingOutcome;
use App\Notifications\HostRegistered;
use App\Notifications\InvoiceIssued;
use App\Notifications\KycUpdate;
use App\Notifications\VerificationDocumentRejected;
use App\Services\BookingService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Services\Verification\VerificationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Observer alerts, admin review links and the delivery log. */
final class NotificationModuleTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-03 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'manual', 'notify.admin_emails' => 'desk@example.com']);
        $this->fakeRazorpay();   // also fakes notifications
        Storage::fake('local');
        $this->admin = $this->makeUser(['admin_role' => AdminRole::SuperAdmin], UserRole::Admin);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function payableHost(): User
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill(['bank_account_number_encrypted' => '50100123456789', 'bank_ifsc' => 'HDFC0001234'])->save();

        return $host;
    }

    private function requested(?User $guest = null): Booking
    {
        $host = $this->payableHost();
        $svc = app(BookingService::class);
        $b = $svc->createRequest($guest ?? $this->makeUser(), $this->makeListing($host), CarbonImmutable::parse('2026-12-20'),
            CarbonImmutable::parse('2026-12-22'), 2)['booking'];
        $svc->handleAuthorized($b->escrowTransaction, new AuthorizationResult('pay_test_1', $b->escrowTransaction->gross_amount_minor, 'upi', now()->addDays(2)));

        return $b->refresh();
    }

    private function idFrom(User $guest): VerificationDocument
    {
        return app(VerificationService::class)->submit($guest, VerificationDocumentType::Aadhaar, UploadedFile::fake()->image('a.jpg'));
    }

    public function test_host_registration_tells_host_and_team(): void
    {
        $user = $this->makeUser([], UserRole::Host);
        $profile = $user->hostProfile()->create(['display_name' => 'Pine View']);

        Notification::assertSentTo($user, HostRegistered::class, fn ($n) => $n->audience === 'host');
        Notification::assertSentTo($this->admin, HostRegistered::class, function ($n) use ($profile) {
            return $n->audience === 'admin' && $n->tries === 3
                && $n->toMail($this->admin)->actionUrl === route('admin.quick.host', $profile->id);
        });
        Notification::assertSentTo(new AnonymousNotifiable, HostRegistered::class,
            fn ($n, $channels, $who) => $channels === ['mail'] && $who->routes['mail'] === 'desk@example.com');
    }

    public function test_kyc_upload_and_decision_reach_the_right_people_once(): void
    {
        $guest = $this->makeUser();
        $booking = $this->requested($guest);
        $doc = $this->idFrom($guest);

        Notification::assertSentTo($this->admin, KycUpdate::class, fn ($n) => $n->event === 'submitted');
        Notification::assertSentTo($booking->host, KycUpdate::class, fn ($n) => $n->audience === 'host'
            && str_contains($n->toAlert($booking->host)->body, $booking->reference));

        app(VerificationService::class)->approve($doc, $this->admin);
        Notification::assertSentTo($guest, KycUpdate::class, fn ($n) => $n->event === 'approved');
        Notification::assertSentTo($this->admin, KycUpdate::class, fn ($n, $channels) => $n->event === 'approved' && $channels === ['mail']);

        // Rejected: the existing notice goes to the guest, not a second one from here.
        $other = $this->makeUser();
        app(VerificationService::class)->reject($this->idFrom($other), $this->admin, 'The photo is too blurry to read.');
        Notification::assertSentToTimes($other, VerificationDocumentRejected::class, 1);
        // It sends a guest to "Your ID", not to the host documents page.
        $mail = Notification::sent($other, VerificationDocumentRejected::class)->first()->toMail($other);
        $this->assertSame(route('kyc'), $mail->actionUrl);
        $this->assertStringNotContainsString('account cannot be approved', implode(' ', $mail->outroLines));
        $hostDoc = app(VerificationService::class)->submit($booking->host, VerificationDocumentType::Pan, UploadedFile::fake()->image('p.jpg'));
        app(VerificationService::class)->reject($hostDoc, $this->admin, 'The PAN number is not readable.');
        $this->assertSame(url('/host/verification'),
            Notification::sent($booking->host, VerificationDocumentRejected::class)->first()->toMail($booking->host)->actionUrl);
        Notification::assertNotSentTo($other, KycUpdate::class);
        Notification::assertSentTo($this->admin, KycUpdate::class, fn ($n) => $n->event === 'rejected'
            && str_contains(implode(' ', $n->toMail($this->admin)->introLines), 'too blurry'));

        // A host's own documents do not raise guest ID alerts.
        $before = Notification::sent($this->admin, KycUpdate::class)->count();
        app(VerificationService::class)->submit($booking->host, VerificationDocumentType::Pan, UploadedFile::fake()->image('p.jpg'));
        $this->assertCount($before, Notification::sent($this->admin, KycUpdate::class));
    }

    public function test_an_alert_about_an_id_survives_that_id_being_replaced(): void
    {
        $guest = $this->makeUser();
        $n = new KycUpdate($this->idFrom($guest), 'submitted', 'admin');
        $queued = serialize($n);
        $this->idFrom($guest);   // replaces and deletes the first

        $this->assertStringContainsString($guest->name, unserialize($queued)->toMail($this->admin)->introLines[0]);
        $this->actingAs($this->admin)->get($n->toAlert($this->admin)->url)->assertRedirect('/admin/verification-documents');
    }

    public function test_booking_events_are_not_doubled_and_the_host_hears_the_outcome(): void
    {
        $b = $this->requested();
        Notification::assertSentToTimes($b->customer, BookingUpdate::class, 1);      // payment received, as before
        app(BookingService::class)->decline($b, $b->host, 'Closed for repairs');

        Notification::assertSentToTimes($b->customer, BookingDeclined::class, 1);
        Notification::assertSentToTimes($b->host, HostBookingOutcome::class, 1);
        Notification::assertNotSentTo($b->customer, HostBookingOutcome::class);
        Notification::assertNotSentTo($this->admin, HostBookingOutcome::class);

        // Never paid: the host never saw the request, so hears nothing when it lapses.
        $host = $this->payableHost();
        $unpaid = app(BookingService::class)->createRequest($this->makeUser(), $this->makeListing($host),
            CarbonImmutable::parse('2027-01-10'), CarbonImmutable::parse('2027-01-12'), 1)['booking'];
        $unpaid->refresh()->forceFill(['status' => BookingStatus::Expired])->save();
        Notification::assertNotSentTo($host, HostBookingOutcome::class);
    }

    public function test_invoice_pdf_goes_to_guest_and_team_but_never_to_the_host(): void
    {
        $b = $this->requested();
        app(BookingService::class)->approve($b, $b->host);
        $invoice = $b->invoices()->where('type', InvoiceType::BookingInvoice)->firstOrFail();

        foreach ([$b->customer, $this->admin] as $who) {
            Notification::assertSentToTimes($who, InvoiceIssued::class, 1);
            $mail = Notification::sent($who, InvoiceIssued::class)->first()->toMail($who);
            $this->assertCount(1, $mail->rawAttachments);
            $this->assertStringStartsWith('%PDF', $mail->rawAttachments[0]['data']);
            $this->assertSame(str_replace('/', '-', $invoice->number).'.pdf', $mail->rawAttachments[0]['name']);
        }

        $mail = Notification::sent($b->host, InvoiceIssued::class)->first()->toMail($b->host);
        $this->assertSame([], $mail->rawAttachments);
        $this->assertStringNotContainsString($b->customer->email, implode(' ', $mail->introLines));
        $this->assertStringContainsString('You receive', implode(' ', $mail->introLines));
    }

    public function test_review_links_need_an_admin_and_opening_one_changes_nothing(): void
    {
        $guest = $this->makeUser(['is_identity_verified' => false]);
        $doc = $this->idFrom($guest);
        $url = route('admin.quick.kyc', $doc->id);

        $this->get($url)->assertRedirect('/admin/login');
        $this->post($url, ['decision' => 'approve'])->assertRedirect('/admin/login');
        $this->actingAs($guest)->get($url)->assertForbidden();
        $this->actingAs($guest)->post($url, ['decision' => 'approve'])->assertForbidden();

        $support = $this->makeUser(['admin_role' => AdminRole::Support], UserRole::Admin);
        $this->actingAs($support)->get($url)->assertOk()->assertDontSee('Approve this ID');
        $this->actingAs($support)->post($url, ['decision' => 'approve'])->assertForbidden();

        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Approve this ID');
        $this->assertSame(VerificationStatus::Pending, $doc->refresh()->status);

        $this->post($url, ['decision' => 'reject'])->assertSessionHasErrors('reason');
        $this->post($url, ['decision' => 'approve'])->assertSessionHas('status', 'Approved.');
        $this->assertTrue($guest->refresh()->is_identity_verified);
        $this->post($url, ['decision' => 'reject', 'reason' => 'Changed my mind later'])->assertSessionHas('status', 'Already decided. Nothing was changed.');
        $this->assertSame(VerificationStatus::Approved, $doc->refresh()->status);
    }

    public function test_a_host_is_only_approved_from_the_link_once_documents_are_verified(): void
    {
        $user = $this->makeUser(['is_identity_verified' => false], UserRole::Host);
        $profile = HostProfile::query()->findOrFail($user->hostProfile()->create(['display_name' => 'Pine View'])->id);
        $url = route('admin.quick.host', $profile->id);

        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Still needed: legal name as on PAN');
        $this->post($url, ['decision' => 'approve'])->assertSessionHasErrors('decision');
        $this->assertSame(HostStatus::PendingReview, $profile->refresh()->status);

        $this->giveLegalDetails($user);
        foreach ([VerificationDocumentType::GovernmentId, VerificationDocumentType::Selfie, VerificationDocumentType::Pan, VerificationDocumentType::PropertyOwnership] as $type) {
            $d = app(VerificationService::class)->submit($user, $type, UploadedFile::fake()->image('d.jpg'));
            app(VerificationService::class)->approve($d, $this->admin);
        }
        $this->post($url, ['decision' => 'approve'])->assertSessionHas('status');
        $this->assertSame(HostStatus::Approved, $profile->refresh()->status);
    }

    public function test_the_delivery_log_shows_sent_off_and_failed(): void
    {
        $guest = $this->makeUser();
        $guest->deviceTokens()->create(['token' => 't1', 'token_hash' => hash('sha256', 't1'), 'platform' => 'android', 'last_seen_at' => now()]);
        $doc = $this->idFrom($guest);
        Notification::swap(new ChannelManager($this->app));   // send for real, to the array mailer

        $guest->notify(new KycUpdate($doc, 'approved', 'guest'));
        $this->assertSame(['in-app' => 'sent', 'mail' => 'sent', 'push' => 'off'],
            NotificationLog::query()->where('user_id', $guest->id)->orderBy('channel')->pluck('status', 'channel')->all());

        // A mail server that refuses: recorded as failed, with the reason.
        Notification::forgetDrivers();
        Notification::extend('mail', fn () => new class
        {
            public function send(): void
            {
                throw new RuntimeException('Connection timed out');
            }
        });
        try {
            $this->admin->notifyNow(new KycUpdate($doc, 'approved', 'admin'));
            $this->fail('the failure should still surface to the queue');
        } catch (RuntimeException) {
        }
        $row = NotificationLog::query()->where('user_id', $this->admin->id)->firstOrFail();
        $this->assertSame(['failed', 'Connection timed out', 'admin'], [$row->status, $row->error, $row->role]);

        $this->actingAs($this->admin)->get('/admin/delivery-log')->assertOk()->assertSee('Connection timed out');
    }
}
