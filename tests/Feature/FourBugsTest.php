<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Message;
use App\Models\MessageThread;
use App\Services\BookingService;
use App\Services\Messaging\MessagingService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Support\VideoDuration;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * 1. Message notifications open the conversation and are cleared by reading it;
 *    chat takes a live photo with GPS and a video of at most 10 seconds.
 * 2. The check-in code stays the same, so a QR on screen keeps working (now shown by the host).
 * 3. The confirmation shows payment details only after a real payment.
 * 4. Unpaid or released bookings never show as paid.
 */
final class FourBugsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'manual']);
        $this->fakeRazorpay();
        \Illuminate\Support\Facades\Notification::swap(new \Illuminate\Notifications\ChannelManager($this->app));
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function host()
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill(['bank_account_number_encrypted' => '50100123456789', 'bank_ifsc' => 'HDFC0001234'])->save();

        return $host;
    }

    /** @return array{0: Booking, 1: \App\Models\User, 2: \App\Models\User} */
    private function booking(bool $pay = true, bool $approve = true): array
    {
        $host = $this->host();
        $guest = $this->makeUser();
        $listing = $this->makeListing($host, ['nightly_price_minor' => 10_000, 'cleaning_fee_minor' => 0]);
        $svc = app(BookingService::class);
        $booking = $svc->createRequest($guest, $listing, CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-21'), 1)['booking'];
        if ($pay) {
            $e = $booking->escrowTransaction;
            $svc->handleAuthorized($e, new AuthorizationResult('pay_test_1', $e->gross_amount_minor, 'upi', now()->addDays(2)));
            if ($approve) {
                $svc->approve($booking->refresh(), $host);
            }
        }

        return [$booking->refresh()->load('escrowTransaction'), $guest, $host];
    }

    /** A minimal MP4: ftyp + moov/mvhd with the given length. */
    private function mp4(int $seconds): string
    {
        $box = fn (string $type, string $body) => pack('N', 8 + strlen($body)).$type.$body;
        $mvhd = $box('mvhd', "\0\0\0\0".pack('N', 0).pack('N', 0).pack('N', 1000).pack('N', $seconds * 1000).str_repeat("\0", 80));

        return $box('ftyp', 'mp42'.pack('N', 0).'mp42isom').$box('moov', $mvhd).$box('mdat', str_repeat("\0", 64));
    }

    // ── 4 ──

    public function test_unpaid_and_released_bookings_never_show_as_paid(): void
    {
        [$unpaid, $guest] = $this->booking(pay: false);
        $this->assertSame('unpaid', $unpaid->paymentStatus());
        $this->actingAs($guest)->get(route('trips.sheet', $unpaid))->assertOk()
            ->assertDontSee('Total paid')->assertSee('Not paid');

        app(BookingService::class)->cancelByCustomer($unpaid, $guest, 'changed plans');
        $this->assertSame('unpaid', $unpaid->refresh()->load('escrowTransaction')->paymentStatus());
        Sanctum::actingAs($guest, ['*']);
        $r = $this->getJson("/api/v1/customer/bookings/{$unpaid->reference}"); $r->assertOk()
            ->assertJsonFragment(['payment_status' => 'unpaid', 'payment_status_label' => 'Not paid']);

        [$authorised, $guest2] = $this->booking(pay: true, approve: false);
        $this->assertSame('authorised', $authorised->paymentStatus());
        app(BookingService::class)->cancelByCustomer($authorised, $guest2, 'changed plans');
        $this->assertSame('not_charged', $authorised->refresh()->load('escrowTransaction')->paymentStatus());
        $this->app['auth']->forgetGuards();
        $this->actingAs($guest2)->get(route('trips.sheet', $authorised))->assertSee('Not charged')->assertDontSee('Total paid');
    }

    public function test_paid_bookings_show_as_paid(): void
    {
        [$booking, $guest] = $this->booking();
        $this->assertSame('paid', $booking->paymentStatus());
        $this->actingAs($guest)->get(route('trips.sheet', $booking))->assertSee('Total paid');
    }

    // ── 3 ──

    public function test_confirmation_pops_up_only_after_a_real_payment(): void
    {
        [$booking, $guest] = $this->booking(approve: false);
        $this->actingAs($guest)->get(route('checkout.done', $booking))->assertOk()
            ->assertSee('Payment successful')->assertSee($booking->reference)->assertSee('pay_test_1')
            ->assertSee('₹'.number_format($booking->total_price_minor / 100, 2))->assertSee('View booking');

        [$unpaid, $guest2] = $this->booking(pay: false);
        $this->app['auth']->forgetGuards();
        $this->actingAs($guest2)->get(route('checkout.done', $unpaid))->assertOk()
            ->assertDontSee('Payment successful')->assertSee('Payment not completed')->assertSee('Finish paying');
    }

    // ── 2 ──

    public function test_the_check_in_code_stays_the_same_and_the_scanned_code_works(): void
    {
        [$booking, $guest, $host] = $this->booking();
        Sanctum::actingAs($host, ['*']);
        $first = $this->getJson("/api/v1/host/bookings/{$booking->reference}/check-in-code")->json('code');
        $second = $this->getJson("/api/v1/host/bookings/{$booking->reference}/check-in-code")->json('code');
        $this->assertSame($first, $second, 'opening the code again must not replace it');

        // The host's website page shows the same code, as the QR the guest scans.
        $this->actingAs($host)->get('/host/requests')->assertSee("URBANBNB-IN|{$booking->reference}|{$first}", false);

        CarbonImmutable::setTestNow('2026-12-20 15:00:00');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($guest, ['*']);
        $this->postJson("/api/v1/customer/bookings/{$booking->reference}/check-in",
            ['code' => "URBANBNB-IN|{$booking->reference}|{$first}", 'check' => array_fill_keys(array_keys(config('stays.check_in')), true)])
            ->assertOk();
        $this->assertNotNull($booking->refresh()->checked_in_at);
    }

    // ── 1A ──

    public function test_a_message_notification_points_at_its_conversation_and_reading_clears_it(): void
    {
        [$booking, $guest, $host] = $this->booking();
        $thread = MessageThread::query()->where('booking_id', $booking->id)->firstOrFail();
        app(MessagingService::class)->send($thread, $host, 'Welcome! Gate code is 4421.');

        $n = $guest->unreadNotifications()->where('type', \App\Notifications\NewMessage::class)->firstOrFail();
        $this->assertSame($thread->id, $n->data['thread']);
        $this->assertSame($booking->reference, $n->data['booking_reference']);

        Sanctum::actingAs($guest, ['*']);
        $this->getJson("/api/v1/messages/{$thread->id}")->assertOk()->assertJsonFragment(['body' => 'Welcome! Gate code is 4421.']);
        $this->assertNotNull($n->refresh()->read_at);
    }

    // ── 1B ──

    public function test_video_length_is_read_from_the_file(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'mp4');
        file_put_contents($path, $this->mp4(8));
        $this->assertSame(8000, VideoDuration::milliseconds($path));
        file_put_contents($path, 'not a video');
        $this->assertNull(VideoDuration::milliseconds($path));
        @unlink($path);
    }

    public function test_chat_takes_a_live_photo_with_gps_and_a_short_video(): void
    {
        [$booking, $guest, $host] = $this->booking();
        $thread = MessageThread::query()->where('booking_id', $booking->id)->firstOrFail();
        Sanctum::actingAs($guest, ['*']);
        $url = "/api/v1/messages/{$thread->id}";

        // Photo without location: refused.
        $this->post($url, ['photo' => UploadedFile::fake()->image('p.jpg'), 'captured_at' => now()->toIso8601String()],
            ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('latitude');
        // An old photo: refused.
        $this->post($url, ['photo' => UploadedFile::fake()->image('p.jpg'), 'latitude' => 25.57, 'longitude' => 91.88,
            'captured_at' => now()->subHour()->toIso8601String()], ['Accept' => 'application/json'])->assertStatus(422);

        // Live photo with GPS: sent, no text needed.
        $res = $this->post($url, ['photo' => UploadedFile::fake()->image('p.jpg', 800, 600), 'latitude' => 25.5788, 'longitude' => 91.8933,
            'accuracy' => 12, 'captured_at' => now()->toIso8601String()], ['Accept' => 'application/json'])->assertCreated();
        $a = $res->json('message.attachment');
        $this->assertSame('photo', $a['kind']);
        $this->assertEqualsWithDelta(25.5788, $a['latitude'], 0.0001);
        $this->assertSame(12, $a['accuracy_m']);
        $this->get($a['url'])->assertOk();                      // the signed link opens the file
        $this->get(strtok($a['url'], '?'))->assertForbidden();   // without the signature it does not

        // Video: 12 seconds refused, 8 seconds accepted.
        $this->post($url, ['video' => UploadedFile::fake()->createWithContent('long.mp4', $this->mp4(12)),
            'captured_at' => now()->toIso8601String()], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('video');
        $ok = $this->post($url, ['video' => UploadedFile::fake()->createWithContent('clip.mp4', $this->mp4(8)), 'body' => 'The view!',
            'captured_at' => now()->toIso8601String()], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(8000, $ok->json('message.attachment.video_ms'));

        // The host is told "📷 Photo", and the website chat shows both.
        $this->assertTrue($host->notifications()->get()->contains(fn ($n) => ($n->data['body'] ?? '') === '📷 Photo'));
        $this->app['auth']->forgetGuards();
        $this->actingAs($host)->get(route('messages.show', $thread))->assertOk()
            ->assertSee('<img', false)->assertSee('<video', false)->assertSee('25.57880')->assertSee('The view!');
        $this->assertSame(2, Message::query()->whereNotNull('attachment_path')->count());
    }
}
