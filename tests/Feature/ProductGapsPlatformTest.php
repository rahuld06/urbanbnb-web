<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\DeviceToken;
use App\Models\GuestReview;
use App\Models\Listing;
use App\Models\PricingRule;
use App\Notifications\BookingConfirmed;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\GuestReviewReminder;
use App\Notifications\ReviewReminder;
use App\Services\Notify\Alert;
use App\Services\Reviews\GuestReviewService;
use App\Services\Search\ListingSearch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** Search, host pricing rules, guest reviews and reminders, and the phone alert channels. */
final class ProductGapsPlatformTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-01 10:00:00');
        config(['payments.gateway' => 'razorpay', 'payments.payout_driver' => 'razorpayx']);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    // ── search ──────────────────────────────────────────────────────────────

    private function place(string $title, string $city, float $lat, float $lng, array $more = []): Listing
    {
        return $this->makeListing($this->makeHost(), array_merge(
            ['title' => $title, 'city' => $city, 'latitude' => $lat, 'longitude' => $lng], $more));
    }

    public function test_text_search_matches_every_word_across_title_area_and_description(): void
    {
        $a = $this->place('Pine view cottage', 'Shillong', 25.57, 91.88, ['locality' => 'Laitumkhrah']);
        $this->place('River house', 'Guwahati', 26.14, 91.74);

        $find = fn (string $q) => Listing::query()->tap(fn ($b) => app(ListingSearch::class)->text($b, $q))->pluck('id')->all();

        $this->assertSame([$a->id], $find('laitumkhrah cottage'));
        $this->assertSame([$a->id], $find('SHILLONG pine'));
        $this->assertSame([], $find('shillong river'), 'every word has to match');
        $this->assertSame([], $find('%'), 'a percent sign is just a character');
    }

    public function test_radius_search_returns_only_places_inside_it_nearest_first(): void
    {
        $shillong = $this->place('Shillong stay', 'Shillong', 25.5788, 91.8933);
        $guwahati = $this->place('Guwahati stay', 'Guwahati', 26.1445, 91.7362);    // ~ 65 km away
        $this->place('Imphal stay', 'Imphal', 24.8170, 93.9368);                      // ~ 250 km away

        $within = fn (float $km) => Listing::query()
            ->tap(fn ($q) => app(ListingSearch::class)->near($q, 25.5788, 91.8933, $km))
            ->orderBy('distance_km')->get();

        $this->assertSame([$shillong->id], $within(50)->pluck('id')->all());
        $near = $within(150);
        $this->assertSame([$shillong->id, $guwahati->id], $near->pluck('id')->all());
        $this->assertEqualsWithDelta(0.0, (float) $near[0]->distance_km, 0.5);
        $this->assertEqualsWithDelta(65.0, (float) $near[1]->distance_km, 6.0);
    }

    public function test_map_bounds_are_validated_and_applied(): void
    {
        $this->assertSame([25.0, 91.0, 26.0, 92.0], ListingSearch::parseBounds('25,91,26,92'));
        $this->assertNull(ListingSearch::parseBounds('26,91,25,92'), 'south above north');
        $this->assertNull(ListingSearch::parseBounds('1,2,3'), 'wrong number of parts');
        $this->assertNull(ListingSearch::parseBounds('a,b,c,d'));
        $this->assertNull(ListingSearch::parseBounds('-80,-170,80,170'), 'a whole-world viewport is refused');
    }

    public function test_the_home_page_and_api_search_by_text_and_distance(): void
    {
        $this->place('Pine view cottage', 'Shillong', 25.5788, 91.8933);
        $this->place('Far away lodge', 'Imphal', 24.8170, 93.9368);

        $this->get('/?q=pine')->assertOk()->assertSee('Pine view cottage')->assertDontSee('Far away lodge');
        $this->get('/?lat=25.58&lng=91.89&radius_km=50')->assertOk()->assertSee('Pine view cottage')->assertDontSee('Far away lodge');
        $this->get('/?lat=25.58')->assertSessionHasErrors('lng');

        $this->getJson('/api/v1/listings?q=pine')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/listings?lat=25.58&lng=91.89&radius_km=300&sort=distance')->assertOk()
            ->assertJsonPath('data.0.title', 'Pine view cottage')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/listings/map?bounds=25,91,26,92')->assertOk()
            ->assertJsonPath('count', 1)->assertJsonPath('pins.0.lat', 25.58);   // rounded: the area, not the door
        $this->getJson('/api/v1/listings/map?bounds=nonsense')->assertStatus(422);
    }

    // ── host pricing rules ─────────────────────────────────────────────────

    public function test_a_hosts_season_rule_applies_to_the_stay_dates_not_to_today(): void
    {
        config(['pricing.enabled' => 1]);
        $host = $this->makeHost();
        $listing = $this->makeListing($host);

        $this->actingAs($host)->post(route('host.pricing.store', $listing), [
            'name' => 'Christmas week', 'rule_type' => 'season', 'percent' => 25,
            'effective_from' => '2026-12-24', 'effective_until' => '2026-12-31',
        ])->assertRedirect();

        $rule = PricingRule::query()->where('listing_id', $listing->id)->firstOrFail();
        $this->assertSame(2500, $rule->adjustment_bps);

        $engine = app(\App\Services\Pricing\PricingEngine::class);
        $inSeason = $engine->nightlyFor($listing, CarbonImmutable::parse('2026-12-26'), CarbonImmutable::parse('2026-12-28'));
        $before = $engine->nightlyFor($listing, CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-12'));
        $straddling = $engine->nightlyFor($listing, CarbonImmutable::parse('2026-12-30'), CarbonImmutable::parse('2027-01-03'));

        $this->assertSame(500_000, $inSeason['nightly_minor']);     // 4000 + 25%, today is 1 Dec, still applies
        $this->assertSame(400_000, $before['nightly_minor']);
        $this->assertSame(500_000, $straddling['nightly_minor'], 'a stay that touches the season is in it');
    }

    public function test_hosts_cannot_touch_someone_elses_rules_or_set_absurd_percentages(): void
    {
        $host = $this->makeHost();
        $listing = $this->makeListing($host);
        $other = $this->makeHost();

        $this->actingAs($other)->post(route('host.pricing.store', $listing), [
            'name' => 'x', 'rule_type' => 'weekend', 'percent' => 10,
        ])->assertForbidden();

        $this->actingAs($host)->post(route('host.pricing.store', $listing), [
            'name' => 'Free stays', 'rule_type' => 'weekend', 'percent' => -90,
        ])->assertSessionHasErrors('percent');

        $this->actingAs($host)->post(route('host.pricing.store', $listing), [
            'name' => 'Weekend', 'rule_type' => 'weekend', 'percent' => 15,
        ]);
        $rule = PricingRule::query()->firstOrFail();

        $this->actingAs($other)->delete(route('host.pricing.destroy', [$listing, $rule]))->assertForbidden();
        $this->actingAs($host)->get(route('host.pricing', $listing))->assertOk()->assertSee('Weekend');
    }

    // ── listing form (was a parse error before) ───────────────────────────

    public function test_the_host_can_create_a_listing_with_rules_extra_guest_fee_and_deposit(): void
    {
        $host = $this->makeHost();

        $this->actingAs($host)->get(route('host.listings.create'))->assertOk()->assertSee('House rules and extra guests');

        $this->actingAs($host)->post(route('host.listings.store'), [
            '_form' => 1,
            'title' => 'Hill homestay near the lake', 'description' => 'Three quiet rooms with a view of the hills and breakfast.',
            'category' => 'private_villa', 'address_line1' => '4 Lake Road', 'city' => 'Shillong',
            'latitude' => 25.57, 'longitude' => 91.88, 'max_guests' => 6, 'nightly_price' => 3500,
            'cleaning_fee' => 500, 'security_deposit' => 2000, 'extra_guest_fee' => 400, 'base_guests' => 4,
            'cancellation_policy' => 'moderate', 'house_rules' => 'Shoes off inside.', 'smoking_allowed' => 0,
            'quiet_hours_start' => '22:00', 'quiet_hours_end' => '07:00', 'pets_allowed' => 1,
        ])->assertRedirect();

        $listing = Listing::query()->firstOrFail();
        $this->assertSame(200_000, $listing->security_deposit_minor);
        $this->assertSame(40_000, $listing->extra_guest_fee_minor);
        $this->assertSame(4, $listing->base_guests);
        $this->assertSame('moderate', $listing->cancellation_policy);
        $this->assertTrue($listing->pets_allowed);
        $this->assertFalse($listing->smoking_allowed);
        $this->assertSame('Shoes off inside.', $listing->house_rules);

        // Unticking a box on edit has to switch it off (an unticked box is simply missing from the post).
        $this->actingAs($host)->put(route('host.listings.update', $listing), ['_form' => 1, 'pets_allowed' => 0])->assertRedirect();
        $this->assertFalse($listing->refresh()->pets_allowed);
    }

    public function test_the_listing_page_shows_rules_deposit_and_rooms(): void
    {
        $listing = $this->makeListing($this->makeHost(), [
            'house_rules' => 'Gate closes at ten.', 'security_deposit_minor' => 150_000, 'cancellation_policy' => 'strict',
        ]);
        $this->makeUnit($listing, 'Garden room');
        $this->makeUnit($listing, 'Hill room');

        $this->get(route('stays.show', $listing))->assertOk()
            ->assertSee('Gate closes at ten.')->assertSee('Strict')->assertSee('Garden room')->assertSee('Hill room');
    }

    // ── guest reviews and reminders ──────────────────────────────────────

    private function stayedBooking(string $checkOut = '2026-11-28'): Booking
    {
        $host = $this->makeHost();
        $guest = $this->makeUser();
        $listing = $this->makeListing($host);

        $booking = Booking::query()->forceCreate([
            'reference' => 'UB-'.strtoupper(bin2hex(random_bytes(4))), 'customer_id' => $guest->id, 'listing_id' => $listing->id,
            'host_id' => $host->id, 'check_in_date' => CarbonImmutable::parse($checkOut)->subDays(2)->toDateString(),
            'check_out_date' => $checkOut, 'nights' => 2, 'guests_count' => 2, 'currency' => 'INR',
            'nightly_rate_minor' => 400_000, 'subtotal_minor' => 800_000, 'cleaning_fee_minor' => 0,
            'guest_service_fee_minor' => 0, 'total_price_minor' => 800_000, 'status' => BookingStatus::Completed,
        ]);

        return $booking->refresh();
    }

    public function test_a_host_can_review_a_guest_once_after_the_stay_and_the_rating_builds(): void
    {
        $booking = $this->stayedBooking();
        $svc = app(GuestReviewService::class);
        $data = ['rating' => 4, 'comment' => 'Respectful, left the room tidy and on time.'];

        $this->assertFalse($svc->canReview($booking, $booking->customer), 'the guest cannot review themselves');
        $this->assertTrue($svc->canReview($booking, $booking->host));

        $svc->create($booking, $booking->host, $data);

        $guest = $booking->customer->refresh();
        $this->assertSame(1, $guest->guest_rating_count);
        $this->assertEquals(4.0, (float) $guest->guest_rating_avg);
        $this->assertFalse($svc->canReview($booking, $booking->host), 'only once');

        $this->expectException(\App\Exceptions\EscrowException::class);
        $svc->create($booking, $booking->host, $data);
    }

    public function test_guest_reviews_close_after_the_window_and_before_the_stay_ends(): void
    {
        $svc = app(GuestReviewService::class);

        $old = $this->stayedBooking('2026-10-01');
        $this->assertFalse($svc->canReview($old, $old->host), '60 days ago is past the 30-day window');

        $future = $this->stayedBooking('2026-12-05');
        $this->assertFalse($svc->canReview($future, $future->host), 'they have not left yet');
    }

    public function test_hiding_a_guest_review_takes_it_out_of_the_rating(): void
    {
        $booking = $this->stayedBooking();
        $svc = app(GuestReviewService::class);
        $review = $svc->create($booking, $booking->host, ['rating' => 1, 'comment' => 'This review is deliberately long enough.']);

        $svc->hide($review, $this->makeUser([], \App\Enums\UserRole::Admin), 'Retaliation, no evidence');

        $this->assertSame(0, $booking->customer->refresh()->guest_rating_count);
    }

    public function test_the_host_can_review_through_the_website_and_the_api(): void
    {
        $booking = $this->stayedBooking();
        $payload = ['rating' => 5, 'comment' => 'A lovely guest, clear messages and tidy.'];

        $this->actingAs($booking->host)->get(route('host.guest-reviews'))->assertOk()->assertSee($booking->customer->name);
        $this->actingAs($booking->host)->post(route('host.guest-reviews.store', $booking), $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, GuestReview::query()->count());

        $second = $this->stayedBooking();
        Sanctum::actingAs($second->host, ['host']);
        $this->getJson('/api/v1/host/guest-reviews/pending')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/host/bookings/{$second->reference}/guest-review", $payload)->assertCreated();
        $this->postJson("/api/v1/host/bookings/{$second->reference}/guest-review", $payload)->assertStatus(422);
    }

    public function test_reminders_go_out_on_a_schedule_once_and_stop_when_reviewed(): void
    {
        Notification::fake();
        $booking = $this->stayedBooking('2026-11-30');                                // left yesterday

        $this->artisan('reviews:remind')->assertSuccessful();
        Notification::assertSentToTimes($booking->customer, ReviewReminder::class, 1);
        Notification::assertSentToTimes($booking->host, GuestReviewReminder::class, 1);

        $this->artisan('reviews:remind');                                              // same day: nothing more
        Notification::assertSentToTimes($booking->customer, ReviewReminder::class, 1);

        CarbonImmutable::setTestNow('2026-12-04 10:00:00');                           // 4 days out: second is due at 7
        $this->artisan('reviews:remind');
        Notification::assertSentToTimes($booking->customer, ReviewReminder::class, 1);

        CarbonImmutable::setTestNow('2026-12-08 10:00:00');
        $this->artisan('reviews:remind');
        Notification::assertSentToTimes($booking->customer, ReviewReminder::class, 2);

        // The guest reviews; the host does not. Only the host is nudged from here on.
        \App\Models\Review::query()->forceCreate([
            'booking_id' => $booking->id, 'listing_id' => $booking->listing_id, 'author_id' => $booking->customer_id,
            'host_id' => $booking->host_id, 'rating' => 5, 'comment' => 'Wonderful stay, thank you.',
        ]);
        CarbonImmutable::setTestNow('2026-12-26 10:00:00');
        $this->artisan('reviews:remind');
        Notification::assertSentToTimes($booking->customer, ReviewReminder::class, 2);
        Notification::assertSentToTimes($booking->host, GuestReviewReminder::class, 3);

        CarbonImmutable::setTestNow('2026-12-29 10:00:00');                           // 29 days out, but only 3 per person
        $this->artisan('reviews:remind');
        Notification::assertSentToTimes($booking->host, GuestReviewReminder::class, 3);
    }

    public function test_no_reminders_after_the_review_window_closes(): void
    {
        Notification::fake();
        $this->stayedBooking('2026-10-20');

        $this->artisan('reviews:remind');

        Notification::assertSentTimes(ReviewReminder::class, 0);
        Notification::assertSentTimes(GuestReviewReminder::class, 0);
    }

    // ── notification channels ────────────────────────────────────────────

    public function test_push_sms_and_whatsapp_only_where_the_person_can_actually_receive_them(): void
    {
        $user = $this->makeUser(['phone' => '+919876543210', 'is_phone_verified' => false]);
        $confirmed = new BookingConfirmed($this->stayedBooking());

        $this->assertSame(['mail', 'database'], $confirmed->via($user), 'no device, no verified phone');

        DeviceToken::query()->forceCreate(['user_id' => $user->id, 'token' => str_repeat('t', 40), 'token_hash' => DeviceToken::hash(str_repeat('t', 40)), 'platform' => 'android']);
        $this->assertContains(PushChannel::class, $confirmed->via($user->refresh()));
        $this->assertNotContains(SmsChannel::class, $confirmed->via($user), 'unverified phone gets no text');

        $user->forceFill(['is_phone_verified' => true])->save();
        $via = $confirmed->via($user->refresh());
        $this->assertContains(SmsChannel::class, $via);
        $this->assertNotContains(\App\Notifications\Channels\WhatsAppChannel::class, $via, 'WhatsApp is opt-in');

        $user->forceFill(['channel_preferences' => ['whatsapp' => true, 'sms' => false, 'push' => false]])->save();
        $via = $confirmed->via($user->refresh());
        $this->assertContains(\App\Notifications\Channels\WhatsAppChannel::class, $via);
        $this->assertNotContains(SmsChannel::class, $via);
        $this->assertNotContains(PushChannel::class, $via);
    }

    public function test_a_muted_category_drops_the_email_but_keeps_the_in_app_copy(): void
    {
        $user = $this->makeUser(['notification_preferences' => ['messages' => false, 'review_requests' => false]]);
        $booking = $this->stayedBooking();

        $this->assertSame(['database'], (new ReviewReminder($booking))->via($user));
        $this->assertSame(['mail', 'database'], (new \App\Notifications\PayoutSent(
            \App\Models\EscrowTransaction::query()->forceCreate(['reference' => 'ESC-1-IN', 'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id, 'host_id' => $booking->host_id, 'currency' => 'INR',
                'gateway_order_id' => 'order_x', 'gross_amount_minor' => 0, 'guest_service_fee_minor' => 0, 'commission_rate_bps' => 0,
                'platform_commission_minor' => 0, 'host_payout_minor' => 0, 'gateway' => 'razorpay',
                'payout_driver' => 'razorpayx', 'status' => 'held_in_escrow'])
        ))->via($user), 'money emails cannot be muted');
    }

    public function test_the_device_endpoint_registers_moves_and_limits_tokens(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $token = str_repeat('x', 60);

        Sanctum::actingAs($a, ['customer']);
        $this->postJson('/api/v1/devices', ['token' => $token, 'platform' => 'android'])->assertCreated();
        $this->postJson('/api/v1/devices', ['token' => $token, 'platform' => 'android'])->assertCreated();
        $this->assertSame(1, DeviceToken::query()->count(), 'the same token is one device');

        Sanctum::actingAs($b, ['customer']);
        $this->postJson('/api/v1/devices', ['token' => $token, 'platform' => 'android'])->assertCreated();
        $this->assertSame(0, $a->deviceTokens()->count(), 'a shared phone alerts whoever is signed in now');
        $this->assertSame(1, $b->deviceTokens()->count());

        for ($i = 0; $i < 14; $i++) {
            $this->postJson('/api/v1/devices', ['token' => str_repeat((string) ($i % 10), 30).$i, 'platform' => 'ios'])->assertCreated();
        }
        $this->assertLessThanOrEqual(10, $b->deviceTokens()->count());

        $this->postJson('/api/v1/devices', ['token' => 'short', 'platform' => 'android'])->assertStatus(422);
        $this->deleteJson('/api/v1/devices', ['token' => $token])->assertOk();

        $this->patchJson('/api/v1/account/channels', ['whatsapp' => true])->assertOk()->assertJsonPath('channels.whatsapp', true)
            ->assertJsonPath('channels.push', true);
    }

    public function test_providers_receive_the_documented_request_shapes(): void
    {
        $alert = new Alert('booking_confirmed', 'Booking confirmed', 'Garden homestay, 20 to 23 Dec 2026.', ['Garden homestay', '20 to 23 Dec', 'UB-1'], 'https://urbanbnb.in/trips');

        config(['notify.sms.msg91' => ['authkey' => 'k', 'sender' => 'URBNBN', 'templates' => ['booking_confirmed' => 'tpl_1']]]);
        Http::fake(['control.msg91.com/*' => Http::response(['type' => 'success'])]);
        (new \App\Services\Notify\Msg91Sms)->send('+919876543210', $alert);
        Http::assertSent(fn ($r) => $r->url() === 'https://control.msg91.com/api/v5/flow/'
            && $r->header('authkey')[0] === 'k'
            && $r['recipients'][0]['mobiles'] === '919876543210'
            && $r['recipients'][0]['VAR1'] === 'Garden homestay' && $r['recipients'][0]['VAR3'] === 'UB-1'
            && $r['template_id'] === 'tpl_1');

        config(['notify.whatsapp.meta' => ['token' => 't', 'phone_number_id' => '123', 'version' => 'v21.0', 'language' => 'en', 'templates' => ['booking_confirmed' => 'booking_confirmed_v1']]]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid']]])]);
        (new \App\Services\Notify\MetaWhatsApp)->send('+919876543210', $alert);
        Http::assertSent(fn ($r) => $r->url() === 'https://graph.facebook.com/v21.0/123/messages'
            && $r['type'] === 'template' && $r['template']['name'] === 'booking_confirmed_v1'
            && $r['template']['components'][0]['parameters'][2]['text'] === 'UB-1' && $r['to'] === '919876543210');

        // A template that was never configured is skipped, not sent as free text.
        Http::fake();
        (new \App\Services\Notify\Msg91Sms)->send('+919876543210', new Alert('unknown_key', 't', 'b'));
        Http::assertNothingSent();
    }

    public function test_fcm_signs_in_as_the_service_account_and_forgets_dead_tokens(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $file = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($file, json_encode(['client_email' => 'svc@proj.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token']));

        config(['notify.push.driver' => 'fcm', 'notify.push.fcm' => ['project_id' => 'proj', 'credentials' => $file, 'android_channel' => 'ch']]);
        \Illuminate\Support\Facades\Cache::flush();

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/v1/projects/proj/messages:send' => Http::sequence()
                ->push(['name' => 'projects/proj/messages/1'])
                ->push(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
        ]);

        $alert = new Alert('booking_confirmed', 'Booking confirmed', 'Body', url: 'https://urbanbnb.in/trips');
        $gateway = new \App\Services\Notify\FcmPush;

        $this->assertTrue($gateway->send('device-token-1', 'android', $alert));
        $this->assertFalse($gateway->send('device-token-2', 'android', $alert), 'an unregistered token is reported dead');

        Http::assertSent(fn ($r) => str_contains($r->url(), 'messages:send') && $r->hasHeader('Authorization', 'Bearer ya29.test')
            && $r['message']['token'] === 'device-token-1' && $r['message']['data']['type'] === 'booking_confirmed');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'oauth2') && str_contains((string) $r['assertion'], '.'));

        unlink($file);
    }

    public function test_the_push_channel_deletes_a_dead_token(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $file = tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($file, json_encode(['client_email' => 'svc@proj.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://oauth2.googleapis.com/token']));
        config(['notify.push.driver' => 'fcm', 'notify.push.fcm' => ['project_id' => 'proj', 'credentials' => $file, 'android_channel' => 'ch']]);
        \Illuminate\Support\Facades\Cache::flush();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404),
        ]);

        $user = $this->makeUser();
        DeviceToken::query()->forceCreate(['user_id' => $user->id, 'token' => str_repeat('d', 40), 'token_hash' => DeviceToken::hash(str_repeat('d', 40)), 'platform' => 'android']);

        $user->notify(new BookingConfirmed($this->stayedBooking()));

        $this->assertSame(0, $user->deviceTokens()->count());
        unlink($file);
    }
}
