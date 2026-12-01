<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Enums\VerificationDocumentType;
use App\Filament\Resources\BookingResource as AdminBookings;
use App\Models\Booking;
use App\Models\StayInspection;
use App\Models\User;
use App\Notifications\BookingUpdate;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\BookingService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Services\Verification\VerificationService;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * 1. Guests give an ID (Aadhaar / DL / passport) before booking.
 * 2. Guest, host and admin get every booking update by email + WhatsApp, recorded on the site.
 * 3. Check-in: the guest scans the host's QR and checks the room.
 * 4. Check-out: the host scans the guest's QR and inspects the room, with photos.
 */
final class GuestKycAndDoorChecksTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'manual']);
        $this->fakeRazorpay();   // also fakes notifications, so we can see who was told
        Storage::fake('local');
        $this->admin = $this->makeUser(['admin_role' => AdminRole::SuperAdmin, 'phone' => '+919000000001',
            'is_phone_verified' => true, 'channel_preferences' => ['whatsapp' => true]], UserRole::Admin);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function listing()
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill(['bank_account_number_encrypted' => '50100123456789', 'bank_ifsc' => 'HDFC0001234'])->save();

        return $this->makeListing($host, ['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0, 'timezone' => 'Asia/Kolkata']);
    }

    private function confirmed(?User $guest = null): Booking
    {
        $listing = $this->listing();
        $svc = app(BookingService::class);
        $b = $svc->createRequest($guest ?? $this->makeUser(), $listing, CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-22'), 2)['booking'];
        $svc->handleAuthorized($b->escrowTransaction, new AuthorizationResult('pay_test_1', $b->escrowTransaction->gross_amount_minor, 'upi', now()->addDays(2)));

        return $svc->approve($b->refresh(), $listing->host)->refresh();
    }

    // ── 1 ──

    public function test_no_booking_without_an_id_then_booking_straight_after_submitting_one(): void
    {
        // Signed up by phone: no ID, no real email.
        $guest = $this->makeUser(['is_identity_verified' => false, 'email' => 'phone-abc@users.urbanbnb.invalid',
            'phone' => '+919811111111', 'is_phone_verified' => true]);
        $listing = $this->listing();
        Sanctum::actingAs($guest, ['*']);

        $this->postJson('/api/v1/customer/bookings', ['listing_id' => $listing->public_id, 'check_in' => '2026-12-20',
            'check_out' => '2026-12-22', 'guests' => 1])->assertStatus(403)->assertJson(['code' => 'KYC_REQUIRED']);
        $this->getJson('/api/v1/customer/kyc')->assertOk()->assertJson(['state' => 'missing', 'can_book' => false, 'needs_email' => true]);

        // The email is required for a phone sign-up; the ID is stored for review.
        $this->post('/api/v1/customer/kyc', ['type' => 'aadhaar', 'document' => UploadedFile::fake()->image('a.jpg'), 'whatsapp' => '1'],
            ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('email');
        $this->post('/api/v1/customer/kyc', ['type' => 'aadhaar', 'document' => UploadedFile::fake()->image('a.jpg'),
            'email' => 'asha@example.com', 'whatsapp' => '1'], ['Accept' => 'application/json'])
            ->assertCreated()->assertJson(['state' => 'pending', 'can_book' => true]);

        $guest->refresh();
        $this->assertSame('asha@example.com', $guest->email);
        $this->assertTrue($guest->reachableOnWhatsApp());

        // Booking works while the ID is under review.
        $this->postJson('/api/v1/customer/bookings', ['listing_id' => $listing->public_id, 'check_in' => '2026-12-20',
            'check_out' => '2026-12-22', 'guests' => 1])->assertCreated();

        // An admin approves it in the Verification Queue.
        $doc = $guest->verificationDocuments()->firstOrFail();
        $this->assertSame(VerificationDocumentType::Aadhaar, $doc->type);
        app(VerificationService::class)->approve($doc, $this->admin);
        $this->assertSame('approved', $guest->refresh()->guestKycState());
    }

    public function test_the_website_sends_a_guest_without_id_to_the_id_page(): void
    {
        $guest = $this->makeUser(['is_identity_verified' => false]);
        $listing = $this->listing();
        $this->actingAs($guest)->post("/stays/{$listing->public_id}/book", ['check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests' => 1])
            ->assertRedirect(route('kyc'));
        $this->get('/account/kyc')->assertOk()->assertSee('Aadhaar card')->assertSee('Driving licence')->assertSee('Passport')
            ->assertSee('masked Aadhaar');

        // The host's own document checklist does not list guest ID types.
        $this->actingAs($listing->host)->get('/host/verification')->assertOk()->assertDontSee('Driving licence');
    }

    // ── 2 ──

    public function test_guest_host_and_admin_are_told_by_email_and_whatsapp(): void
    {
        $guest = $this->makeUser(['phone' => '+919822222222', 'whatsapp_opt_in_at' => now(), 'channel_preferences' => ['whatsapp' => true]]);
        $booking = $this->confirmed($guest);

        Notification::assertSentTo($guest, BookingUpdate::class, fn ($n, $channels) => $n->event === 'payment_received'
            && in_array('mail', $channels, true) && in_array(WhatsAppChannel::class, $channels, true));
        Notification::assertSentTo($booking->host, BookingUpdate::class, fn ($n) => $n->event === 'confirmed');
        Notification::assertSentTo($this->admin, BookingUpdate::class, fn ($n, $channels) => $n->event === 'payment_received'
            && $n->audience === 'admin' && in_array(WhatsAppChannel::class, $channels, true));
        Notification::assertSentTo($this->admin, BookingUpdate::class, fn ($n) => $n->event === 'confirmed');

        // The confirmation email carries the address and the invoice.
        $mail = (new BookingUpdate($booking->load('invoices'), 'confirmed', 'admin'))->toMail($this->admin);
        $text = implode("\n", $mail->introLines);
        $this->assertStringContainsString('**Address:**', $text);
        $this->assertStringContainsString($booking->reference, $text);
        $this->assertSame([$guest->name, $booking->reference, $booking->listing->title],
            array_slice((new BookingUpdate($booking, 'confirmed', 'guest'))->toAlert($guest)->vars, 0, 3));
    }

    // ── 3 + 4 ──

    public function test_guest_checks_in_with_the_hosts_qr_and_host_checks_out_with_the_guests_qr(): void
    {
        $booking = $this->confirmed();
        $host = $booking->host;
        $guest = $booking->customer;
        $svc = app(BookingService::class);

        // Host shows the QR (app endpoint); the guest scans it at the door.
        Sanctum::actingAs($host, ['*']);
        $qr = $this->getJson("/api/v1/host/bookings/{$booking->reference}/check-in-code")->assertOk()->json('qr');
        $this->assertStringStartsWith("URBANBNB-IN|{$booking->reference}|", $qr);

        CarbonImmutable::setTestNow('2026-12-20 15:00:00');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($guest, ['*']);
        $url = "/api/v1/customer/bookings/{$booking->reference}/check-in";
        $this->postJson($url, ['code' => 'WRONGCODE1', 'check' => []])->assertStatus(422);
        $this->getJson('/api/v1/customer/stay-checklists')->assertOk()->assertJsonCount(5, 'check_in');
        $this->postJson($url, ['code' => $qr, 'notes' => 'Geyser not heating',
            'check' => ['matches_photos' => true, 'clean' => true, 'amenities' => false, 'utilities' => true, 'access' => true]])
            ->assertOk()->assertJsonPath('data.status', 'checked_in');

        $in = StayInspection::query()->where('kind', 'check_in')->firstOrFail();
        $this->assertFalse($in->all_ok);
        $this->assertSame(['The amenities listed are there and working'], $in->problems());
        Notification::assertSentTo($host, BookingUpdate::class, fn ($n) => $n->event === 'checked_in'
            && str_contains($n->headline(), 'amenities'));
        Notification::assertSentTo($this->admin, BookingUpdate::class, fn ($n) => $n->event === 'checked_in');

        // Leaving: the guest's QR, the host's inspection with photos.
        $out = $this->getJson("/api/v1/customer/bookings/{$booking->reference}/check-out-code")->assertOk()->json('qr');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($host, ['*']);
        $this->post("/api/v1/host/bookings/{$booking->reference}/check-out", ['code' => 'NOTTHEONE1'], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $res = $this->post("/api/v1/host/bookings/{$booking->reference}/check-out", ['code' => $out,
            'check' => ['clean' => '1', 'keys' => '1', 'no_damage' => '0', 'appliances' => '1', 'nothing_missing' => '1'],
            'notes' => 'Cracked bathroom mirror', 'photos' => [UploadedFile::fake()->image('mirror.jpg'), UploadedFile::fake()->image('room.jpg')]],
            ['Accept' => 'application/json'])->assertOk();

        $booking->refresh();
        $this->assertNotNull($booking->checked_out_at);
        $outInspection = $res->json('data.inspections.1') ?? collect($res->json('data.inspections'))->firstWhere('kind', 'check_out');
        $this->assertCount(2, $outInspection['photos']);
        $this->get($outInspection['photos'][0])->assertOk();
        Notification::assertSentTo($guest, BookingUpdate::class, fn ($n) => $n->event === 'checked_out'
            && str_contains($n->headline(), 'No damage'));

        // A second check-out is refused; the admin sees both records.
        $this->post("/api/v1/host/bookings/{$booking->reference}/check-out", ['code' => $out], ['Accept' => 'application/json'])->assertStatus(409);
        $this->actingAs($this->admin, 'web');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->get(AdminBookings::getUrl('view', ['record' => $booking]))->assertOk()
            ->assertSee('Check-in (room check by guest)')->assertSee('Check-out (inspection by host)')
            ->assertSee('Cracked bathroom mirror')->assertSee('Geyser not heating');
    }

    public function test_every_update_is_on_the_notifications_page(): void
    {
        $guest = $this->makeUser();
        Notification::swap(new \Illuminate\Notifications\ChannelManager($this->app));
        $this->confirmed($guest);

        $this->actingAs($guest)->get('/notifications')->assertOk()->assertSee('Payment received')->assertSee('Booking confirmed');
        $this->assertSame(0, $guest->unreadNotifications()->count());
    }
}
