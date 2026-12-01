<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Listing;
use App\Models\MessageThread;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/**
 * Does what guests and hosts actually do, through the real forms and the app
 * API, and reports every action that crashes or is refused when it should
 * have worked.
 */
final class EveryActionWorksTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private array $problems = [];

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'manual',
            'payments.razorpay.key_id' => 'rzp_test_key', 'payments.razorpay.key_secret' => 'rzp_secret', 'listings.min_photos' => 1]);
        // Like real Razorpay: the payment carries its amount and time (matched to the booking it belongs to).
        \Illuminate\Support\Facades\Http::fake(['*/payments/pay_test_1' => function () {
            $e = \App\Models\EscrowTransaction::query()->where('gateway_order_id', 'order_test_1')->first();

            return \Illuminate\Support\Facades\Http::response(['id' => 'pay_test_1', 'status' => 'authorized', 'order_id' => 'order_test_1',
                'amount' => $e?->gross_amount_minor, 'currency' => 'INR', 'method' => 'upi', 'created_at' => now()->timestamp]);
        }]);
        $this->fakeRazorpay();
        Storage::fake('public');
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function sign(string $order, string $payment): string
    {
        return hash_hmac('sha256', "{$order}|{$payment}", 'rzp_secret');
    }

    public function test_guest_and_host_journey_through_the_website(): void
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill(['bank_account_number_encrypted' => '50100123456789', 'bank_ifsc' => 'HDFC0001234'])->save();
        $listing = $this->makeListing($host, ['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0, 'timezone' => 'Asia/Kolkata']);

        // Guest signs up and books.
        $this->check('register', $this->post('/register', ['name' => 'Asha Guest', 'email' => 'asha@example.com',
            'password' => 'Str0ngPassw0rd', 'password_confirmation' => 'Str0ngPassw0rd']));
        // Each page load reads the account fresh, as on the live site.
        $guest = User::query()->where('email', 'asha@example.com')->firstOrFail();
        $guest->forceFill(['email_verified_at' => now(), 'is_identity_verified' => false])->save();
        $this->actingAs($guest);
        $this->post("/stays/{$listing->public_id}/book", ['check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests' => 2])
            ->assertRedirect(route('kyc'));
        $this->check('give ID', $this->post('/account/kyc', ['type' => 'aadhaar', 'phone' => '+919876543210', 'whatsapp' => '1',
            'document' => UploadedFile::fake()->create('aadhaar.pdf', 200, 'application/pdf')]));

        $this->check('book', $this->post("/stays/{$listing->public_id}/book",
            ['check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests' => 2]));
        $booking = Booking::query()->latest('id')->firstOrFail();
        $this->check('checkout page', $this->get("/checkout/{$booking->reference}"));
        $this->check('pay', $this->post("/checkout/{$booking->reference}/verify", ['razorpay_order_id' => 'order_test_1',
            'razorpay_payment_id' => 'pay_test_1', 'razorpay_signature' => $this->sign('order_test_1', 'pay_test_1')]));
        $this->assertSame(BookingStatus::Requested, $booking->refresh()->status, 'paid booking waits for the host');

        $this->check('save stay', $this->post("/saved/{$listing->public_id}"));
        $this->check('ticket', $this->post('/support/tickets', ['category' => 'booking_problem',
            'subject' => 'Question about my stay', 'body' => 'What time can we arrive on the first day please?']));
        $ticket = \App\Models\SupportTicket::query()->latest('id')->first();
        if ($ticket) {
            $this->check('ticket reply', $this->post("/support/tickets/{$ticket->id}/reply", ['body' => 'Thanks a lot!']));
        }

        // Host accepts.
        $this->actingAs($host);
        $this->check('host approve', $this->post("/host/requests/{$booking->reference}/approve"));
        $this->assertSame(BookingStatus::Confirmed, $booking->refresh()->status);

        // Both message each other.
        $thread = MessageThread::query()->where('booking_id', $booking->id)->first();
        $this->check('host message', $this->post("/messages/{$thread?->id}", ['body' => 'Welcome! See you soon.']));
        $this->actingAs($guest);
        $this->check('guest message', $this->post("/messages/{$thread?->id}", ['body' => 'Thank you!']));

        // Arrival: the host shows the QR, the guest scans it and checks the room.
        CarbonImmutable::setTestNow('2026-12-20 15:00:00');
        $this->actingAs($host);
        $this->check('host QR page', $this->get('/host/requests'));
        $code = app(\App\Services\BookingService::class)->issueCheckInCode($booking->refresh());
        $this->actingAs($guest);
        $this->check('check-in page', $this->get("/trips/{$booking->reference}/check-in"));
        $this->check('guest check-in', $this->post("/trips/{$booking->reference}/check-in", ['code' => "URBANBNB-IN|{$booking->reference}|{$code}",
            'check' => ['matches_photos' => 1, 'clean' => 1, 'amenities' => 1, 'utilities' => 0, 'access' => 1], 'notes' => 'Wi-Fi down']));
        $this->assertNotNull($booking->refresh()->checked_in_at);

        // Leaving: the guest shows their QR, the host scans it and inspects the room.
        CarbonImmutable::setTestNow('2026-12-22 10:30:00');
        $this->actingAs($host);
        $this->check('check-out page', $this->get("/host/bookings/{$booking->reference}/check-out"));
        $out = app(\App\Services\BookingService::class)->checkOutCode($booking);
        $this->check('host check-out', $this->post("/host/bookings/{$booking->reference}/check-out", ['code' => $out,
            'check' => ['clean' => 1, 'keys' => 1, 'no_damage' => 1, 'appliances' => 1, 'nothing_missing' => 1],
            'photos' => [UploadedFile::fake()->image('room.jpg')]]));
        $this->assertNotNull($booking->refresh()->checked_out_at);

        // After the stay: both review.
        CarbonImmutable::setTestNow('2026-12-23 12:00:00');
        $this->check('host reviews guest', $this->post("/host/bookings/{$booking->reference}/guest-review",
            ['rating' => 5, 'comment' => 'Lovely guests, left the place tidy and on time.']));
        $this->actingAs($guest);
        $this->check('guest reviews stay', $this->post("/trips/{$booking->reference}/review",
            ['rating' => 5, 'comment' => 'Beautiful place, warm hosts, would come again.']));

        // A second booking the guest cancels.
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        $this->check('book again', $this->post("/stays/{$listing->public_id}/book",
            ['check_in' => '2027-01-10', 'check_out' => '2027-01-12', 'guests' => 1]));
        $second = Booking::query()->latest('id')->firstOrFail();
        $this->check('cancel', $this->post("/trips/{$second->reference}/cancel"));

        $this->report();
    }

    public function test_host_manages_a_stay_through_the_website(): void
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill(['bank_account_number_encrypted' => '50100123456789', 'bank_ifsc' => 'HDFC0001234'])->save();
        $this->actingAs($host);

        $this->check('create stay', $this->post('/host/listings', [
            'title' => 'Riverside Bamboo Cottage', 'description' => str_repeat('A quiet bamboo cottage by the river. ', 3),
            'category' => 'homestay', 'address_line1' => 'Near the old bridge', 'city' => 'Shillong', 'state' => 'Meghalaya',
            'latitude' => 25.57, 'longitude' => 91.88, 'max_guests' => 4, 'bedrooms' => 2, 'beds' => 2, 'bathrooms' => 1,
            'amenities' => ['wifi'], 'nightly_price_minor' => 250_000,
        ]));
        $listing = Listing::query()->where('host_id', $host->id)->latest('id')->first();
        if (! $listing) {
            $this->report();
        }
        $id = $listing->public_id;

        $this->check('edit stay', $this->put("/host/listings/{$id}", ['title' => 'Riverside Bamboo Cottage (edited)']));
        $this->check('photo', $this->post("/host/listings/{$id}/photos", ['photos' => [UploadedFile::fake()->image('a.jpg', 1200, 800)]]));
        $this->check('room', $this->post("/host/listings/{$id}/units", ['name' => 'Garden room', 'max_guests' => 2, 'bedrooms' => 1, 'beds' => 1]));
        $this->check('price rule', $this->post("/host/listings/{$id}/pricing", ['name' => 'Weekends', 'rule_type' => 'weekend', 'percent' => 10]));
        $this->check('block dates', $this->post("/host/listings/{$id}/calendar/block", ['from' => '2026-12-24', 'to' => '2026-12-25']));
        $this->check('unblock dates', $this->post("/host/listings/{$id}/calendar/unblock", ['from' => '2026-12-24', 'to' => '2026-12-25']));
        $this->check('offline booking', $this->post("/host/listings/{$id}/calendar/reserve", ['from' => '2026-12-26', 'to' => '2026-12-28', 'guest_name' => 'Walk-in']));
        $this->check('calendar page', $this->get('/host/calendar'));
        $this->check('send for review', $this->post("/host/listings/{$id}/submit"));
        $this->check('upload ID', $this->post('/host/verification', ['type' => 'government_id',
            'document' => UploadedFile::fake()->create('id.pdf', 200, 'application/pdf')]));

        $this->report();
    }

    public function test_guest_and_host_journey_through_the_app_api(): void
    {
        $host = $this->makeHost();
        $host->hostProfile->forceFill(['bank_account_number_encrypted' => '50100123456789', 'bank_ifsc' => 'HDFC0001234'])->save();
        $listing = $this->makeListing($host, ['nightly_price_minor' => 200_000, 'cleaning_fee_minor' => 0]);

        $reg = $this->postJson('/api/v1/auth/register', ['name' => 'App Guest', 'email' => 'app@example.com',
            'password' => 'Zx9!qLm2Rt8w', 'device_name' => 'test']);
        $this->check('api register', $reg);
        $token = $reg->json('token') ?? $reg->json('data.token') ?? $reg->json('access_token');
        $login = $this->postJson('/api/v1/auth/login', ['email' => 'app@example.com', 'password' => 'Zx9!qLm2Rt8w', 'device_name' => 'test']);
        $this->check('api login', $login);
        $token = $token ?: ($login->json('token') ?? $login->json('data.token') ?? $login->json('access_token'));
        $auth = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
        User::query()->where('email', 'app@example.com')->update(['is_identity_verified' => false]);
        $this->check('api give ID', $this->post('/api/v1/customer/kyc', ['type' => 'passport', 'phone' => '+919876500001', 'whatsapp' => '1',
            'document' => UploadedFile::fake()->image('passport.jpg')], $auth));

        $book = $this->postJson('/api/v1/customer/bookings', ['listing_id' => $listing->public_id,
            'check_in' => '2026-12-20', 'check_out' => '2026-12-22', 'guests' => 2], $auth);
        $this->check('api book', $book);
        $booking = Booking::query()->latest('id')->first();
        if ($booking) {
            $this->check('api pay', $this->postJson("/api/v1/customer/bookings/{$booking->reference}/payment/verify",
                ['razorpay_order_id' => 'order_test_1', 'razorpay_payment_id' => 'pay_test_1',
                    'razorpay_signature' => $this->sign('order_test_1', 'pay_test_1')], $auth));
            $this->check('api wishlist', $this->postJson("/api/v1/customer/wishlist/{$listing->public_id}", [], $auth));
            $this->check('api ticket', $this->postJson('/api/v1/tickets', ['category' => 'booking_problem',
                'subject' => 'Arrival time', 'body' => 'What time can we arrive on the first day please?'], $auth));

            $hostToken = $host->createToken('test')->plainTextToken;
            $hostAuth = ['Authorization' => 'Bearer '.$hostToken, 'Accept' => 'application/json'];
            $this->app['auth']->forgetGuards();
            $this->check('api host approve', $this->postJson("/api/v1/host/booking-requests/{$booking->reference}/approve", [], $hostAuth));
            $this->check('api host block', $this->postJson("/api/v1/host/listings/{$listing->public_id}/calendar/block",
                ['from' => '2027-01-05', 'to' => '2027-01-06'], $hostAuth));
        }

        $this->report();
    }

    public function test_a_google_or_phone_user_sets_a_password_in_the_app(): void
    {
        // As Google sign-in leaves it: a random password the person never saw.
        $user = $this->makeUser();
        $user->forceFill(['password' => \Illuminate\Support\Str::password(32), 'password_set_at' => null])->save();
        \Laravel\Sanctum\Sanctum::actingAs($user);
        $this->assertFalse($this->getJson('/api/v1/account')->json('data.has_password') ?? $this->getJson('/api/v1/account')->json('has_password'));

        $this->check('api set password', $this->postJson('/api/v1/account/set-password',
            ['password' => 'Zx9!qLm2Rt8w', 'password_confirmation' => 'Zx9!qLm2Rt8w']));
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Zx9!qLm2Rt8w', (string) $user->refresh()->password));
        // Only once: after that it is change password, which needs the current one.
        $this->postJson('/api/v1/account/set-password', ['password' => 'Ab3!xYz9Qw7e', 'password_confirmation' => 'Ab3!xYz9Qw7e'])->assertStatus(422);

        $this->report();
    }

    // ── helpers ──

    private function check(string $what, TestResponse $res): void
    {
        $status = $res->status();
        $errors = session('errors')?->all() ?? [];
        $jsonErrors = $res->headers->get('content-type') === 'application/json' && $status === 422 ? ($res->json('errors') ?? $res->json('message')) : null;

        if ($status >= 500) {
            $ex = $res->exception;
            $this->problems[] = "{$what}: {$status} ".($ex ? mb_substr($ex->getMessage(), 0, 200).' @ '
                .str_replace(base_path().DIRECTORY_SEPARATOR, '', $ex->getFile()).':'.$ex->getLine() : '');
        } elseif (in_array($status, [403, 404, 405, 419, 422], true) || $errors) {
            $this->problems[] = "{$what}: {$status} ".json_encode($errors ?: $jsonErrors ?: mb_substr((string) $res->getContent(), 0, 160));
        } elseif (session('error')) {
            $this->problems[] = "{$what}: refused: ".session('error');
        }
        session()->forget(['errors', 'error']);
    }

    private function report(): void
    {
        fwrite(STDERR, "\n".($this->problems ? implode("\n", $this->problems) : 'ALL ACTIONS WORK')."\n");
        $this->assertSame([], $this->problems);
    }
}
