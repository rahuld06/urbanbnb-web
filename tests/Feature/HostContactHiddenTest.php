<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Listing;
use App\Models\Message;
use App\Models\MessageThread;
use App\Models\User;
use App\Notifications\NewMessage;
use App\Rules\NoContactDetails;
use App\Services\BookingService;
use App\Services\Messaging\MessagingService;
use App\Services\Payments\Data\AuthorizationResult;
use App\Support\ContactDetails;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** A host's address, exact location, phone and email reach a guest only once the booking is confirmed and paid. */
final class HostContactHiddenTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private const SECRETS = ['9876543210', 'host.private@mail.test', 'House 77 Secret Lane', '793999', '25.5788', '91.8933'];

    private User $host;

    private User $guest;

    private Listing $listing;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'manual']);
        $this->fakeRazorpay();
        $this->host = $this->makeHost();
        $this->host->forceFill(['phone' => '+919876543210', 'email' => 'host.private@mail.test'])->save();
        $this->host->hostProfile->forceFill(['payout_method' => 'bank_account', 'bank_account_holder' => 'Test Host', 'bank_ifsc' => 'HDFC0001234',
            'bank_account_last4' => '6789', 'bank_account_number_encrypted' => '50100123456789'])->save();
        $this->guest = $this->makeUser();
        $this->listing = $this->makeListing($this->host, ['address_line1' => 'House 77 Secret Lane', 'postal_code' => '793999',
            'latitude' => 25.5788123, 'longitude' => 91.8933456, 'instant_book' => false]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function book(): Booking
    {
        return app(BookingService::class)->createRequest($this->guest, $this->listing,
            CarbonImmutable::parse('2026-12-20'), CarbonImmutable::parse('2026-12-22'), 2)['booking'];
    }

    private function pay(Booking $booking): void
    {
        $e = $booking->escrowTransaction;
        app(BookingService::class)->handleAuthorized($e, new AuthorizationResult('pay_test_1', $e->gross_amount_minor, 'upi', now()->addDays(2)));
    }

    /** Everything the guest can open, as one string. */
    private function everythingTheGuestSees(?Booking $booking): string
    {
        $web = ['/', route('stays.show', $this->listing)];
        $api = ['/api/v1/listings', "/api/v1/listings/{$this->listing->public_id}", '/api/v1/listings/map?bounds=20,85,30,97'];
        if ($booking) {
            $thread = app(MessagingService::class)->threadFor($booking)->refresh();
            array_push($web, '/trips', "/trips/{$booking->reference}/sheet", "/trips/{$booking->reference}/calendar.ics", '/messages', "/messages/{$thread->id}");
            array_push($api, '/api/v1/customer/bookings', "/api/v1/customer/bookings/{$booking->reference}", '/api/v1/messages', "/api/v1/messages/{$thread->id}");
        }

        $seen = '';
        $this->actingAs($this->guest);
        foreach ($web as $url) {
            $seen .= $this->get($url)->assertOk()->getContent();
        }
        Sanctum::actingAs($this->guest, ['*']);
        foreach ($api as $url) {
            $seen .= $this->getJson($url)->assertOk()->getContent();
        }

        return $seen;
    }

    public function test_nothing_leaks_until_the_booking_is_confirmed_and_paid(): void
    {
        $assertHidden = function (?Booking $booking, string $when) {
            $seen = $this->everythingTheGuestSees($booking);
            foreach (self::SECRETS as $secret) {
                $this->assertStringNotContainsString($secret, $seen, "{$secret} {$when}");
            }
        };

        $assertHidden(null, 'before booking');

        $booking = $this->book();
        $thread = app(MessagingService::class)->threadFor($booking)->refresh();
        $message = app(MessagingService::class)->send($thread, $this->host,
            'Call 98765 43210 or host.private@mail.test. Map: 25.5788123, 91.8933456');
        $this->assertStringContainsString('once the booking is confirmed and paid', $message['warning']);
        Message::query()->create(['message_thread_id' => $thread->id, 'sender_id' => $this->host->id, 'body' => '', 'attachment_path' => 'messages/1/a.jpg',
            'attachment_kind' => 'photo', 'attachment_mime' => 'image/jpeg', 'latitude' => 25.5788123, 'longitude' => 91.8933456, 'captured_at' => now()]);
        $assertHidden($booking, 'before paying');

        $this->pay($booking);
        $this->assertSame('requested', $booking->refresh()->status->value);
        $assertHidden($booking, 'paid but not confirmed');

        $mail = (string) (new NewMessage($thread->refresh(), $message['message']))->toMail($this->guest)->render();
        $this->assertStringNotContainsString('43210', $mail);
        $this->assertStringNotContainsString('host.private', $mail);

        app(BookingService::class)->approve($booking, $this->host);
        $seen = $this->everythingTheGuestSees($booking->refresh());
        foreach (['98765 43210', 'host.private@mail.test', 'House 77 Secret Lane', '25.5788123'] as $now) {
            $this->assertStringContainsString($now, $seen, $now);
        }
    }

    public function test_the_host_still_sees_what_they_wrote_and_the_guests_words_are_untouched(): void
    {
        $thread = app(MessagingService::class)->threadFor($this->book())->refresh();
        $mine = app(MessagingService::class)->send($thread, $this->host, 'Call 9876543210')['message'];
        $theirs = app(MessagingService::class)->send($thread, $this->guest, 'I am on 9123456789')['message'];

        $this->assertSame('Call 9876543210', $thread->bodyFor($this->host, $mine));
        $this->assertSame('Call '.ContactDetails::HIDDEN, $thread->bodyFor($this->guest, $mine));
        $this->assertSame('I am on 9123456789', $thread->bodyFor($this->host, $theirs));
    }

    public function test_shrinking_the_map_cannot_find_the_exact_position(): void
    {
        // A tiny box around the real spot finds nothing; one around the rounded spot does.
        $this->getJson('/api/v1/listings/map?bounds=25.5785,91.8930,25.5791,91.8937')->assertOk()->assertJsonMissing(['id' => $this->listing->public_id]);
        $this->getJson('/api/v1/listings/map?bounds=25.5795,91.8895,25.5805,91.8905')->assertOk()->assertJsonFragment(['id' => $this->listing->public_id]);
    }

    public function test_contact_details_are_recognised_and_ordinary_text_is_not(): void
    {
        foreach (['9876543210', '+91 98765-43210', '098765 43210', '9 8 7 6 5 4 3 2 1 0', 'me@gmail.com', 'name@okaxis', 'https://evil.com/x',
            'https://urbanbnb.in.evil.com', 'wa.me/919876543210', 'nine eight seven six five four three two one zero', '+44 20 7946 0958', '0364 2223344',
            '25.5788, 91.8933'] as $text) {
            $this->assertTrue(Validator::make(['t' => $text], ['t' => [new NoContactDetails]])->fails(), $text);
        }
        foreach (['Flight 6E 231 lands at 14:30 on 20-12-2026', 'Rs 12,500 for 3 nights, 1,00,000 deposit', 'Built in 1998, 2 rooms, 5 km from the lake, PIN 793001',
            'See https://urbanbnb.in/help', 'One or two guests, three beds', 'Check-in 14:00 - 22:00, 2026 2027'] as $text) {
            $this->assertSame($text, ContactDetails::hide($text));
        }
    }

    public function test_a_host_cannot_put_a_phone_number_in_the_listing(): void
    {
        Sanctum::actingAs($this->host, ['*']);
        $this->patchJson("/api/v1/host/listings/{$this->listing->public_id}", ['description' => 'Lovely garden stay near the lake. Call 9876543210 to book direct.'])
            ->assertUnprocessable()->assertJsonValidationErrors('description');
    }
}
