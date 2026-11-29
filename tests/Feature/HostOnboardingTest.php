<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ListingStatus;
use App\Enums\UserRole;
use App\Enums\VerificationDocumentType;
use App\Filament\Resources\HostProfileResource;
use App\Models\AuditLog;
use App\Models\Listing;
use App\Models\User;
use App\Models\VerificationDocument;
use App\Services\Host\HostOnboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** The six-step host onboarding form at /become-a-host. */
final class HostOnboardingTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Storage::fake('private');
        config(['payments.razorpayx.key_id' => null]);   // payout details are stored masked, no bank call
    }

    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Dapbiang', 'last_name' => 'Lyngdoh',
            'phone' => '98765 43210', 'residence_city' => 'Shillong', 'residence_state' => 'Meghalaya',
            'host_relationship' => 'owner',
            'property_name' => 'Pine View Homestay', 'property_type' => 'homestay', 'property_state' => 'Meghalaya',
            'locality' => 'Shillong', 'address' => '12 Laitumkhrah Main Road, near Don Bosco Square', 'pincode' => '793003',
            'maps_url' => 'https://www.google.com/maps/place/Pine+View/@25.5712,91.8971,17z/data=!4m6',
            'bedrooms' => 2, 'bathrooms' => 1.5, 'max_guests' => 4,
            'description' => 'A quiet pine-wood homestay with a view of the hills, ten minutes from Police Bazar.',
            'amenities' => ['wifi', 'geyser', 'breakfast', 'pets_allowed', 'washer'],
            'nightly_rate' => 2500, 'check_in_time' => '13:00', 'check_out_time' => '10:30',
            'house_rules' => 'No smoking indoors. Quiet hours 10 pm to 7 am.',
            'photos' => [
                UploadedFile::fake()->image('bedroom.jpg', 1200, 800),
                UploadedFile::fake()->image('bathroom.jpg', 1200, 800),
                UploadedFile::fake()->image('outside.png', 1200, 800),
            ],
            'id_document' => UploadedFile::fake()->create('aadhaar.pdf', 300, 'application/pdf'),
            'ownership_document' => UploadedFile::fake()->create('electricity-bill.pdf', 200, 'application/pdf'),
            'legal_name' => 'Dapbiang Lyngdoh', 'business_type' => 'individual', 'pan' => 'abcde1234f', 'gstin' => '',
            'payout_method' => 'bank_account', 'account_holder' => 'Dapbiang Lyngdoh', 'bank_name' => 'State Bank of India',
            'account_number' => '123456789012', 'account_number_confirmation' => '123456789012', 'ifsc' => 'sbin0001234',
            'agree_accuracy' => '1', 'agree_rules' => '1', 'agree_commission' => '1',
            'signature' => 'dapbiang  lyngdoh',
        ], $overrides);
    }

    public function test_the_form_opens_for_a_signed_in_guest_and_an_existing_host_is_sent_on(): void
    {
        $this->get(route('host.apply.form'))->assertRedirect();   // must sign in first

        $guest = $this->makeUser(['name' => 'Dapbiang Lyngdoh']);
        $this->actingAs($guest)->get(route('host.apply.form'))->assertOk()
            ->assertSee('UrbanBNB Host Onboarding Application')
            ->assertSee('only a 5% commission per completed booking')
            ->assertSee('Submit Host Application')
            ->assertSee('Breakfast included');

        $host = $this->makeHost();
        $this->actingAs($host)->get(route('host.apply.form'))->assertRedirect(route('host.pending'));
    }

    public function test_one_submission_creates_the_profile_listing_documents_and_payout_account(): void
    {
        $guest = $this->makeUser(['name' => 'D Lyngdoh']);

        $this->actingAs($guest)->postJson(route('host.apply'), $this->form())
            ->assertOk()->assertJson(['redirect' => route('host.onboarding.thanks')]);

        $guest->refresh();
        $this->assertSame(UserRole::Host, $guest->role);
        $this->assertSame('Dapbiang Lyngdoh', $guest->name);
        $this->assertSame('+919876543210', $guest->phone);

        $profile = $guest->hostProfile;
        $this->assertSame('owner', $profile->host_relationship);
        $this->assertSame('Shillong', $profile->residence_city);
        $this->assertSame('dapbiang  lyngdoh', $profile->agreement_name);
        $this->assertNotNull($profile->agreement_accepted_at);
        $this->assertSame(HostOnboarding::AGREEMENT_VERSION, $profile->agreement_version);
        $this->assertSame('State Bank of India', $profile->onboarding['bank_name']);
        // Payout account: masked only, never the full number.
        $this->assertSame('bank_account', $profile->payout_method);
        $this->assertSame('SBIN0001234', $profile->bank_ifsc);
        $this->assertSame('9012', $profile->bank_account_last4);
        $this->assertStringNotContainsString('123456789012', json_encode($profile->getAttributes()));

        /** @var Listing $listing */
        $listing = $guest->listings()->firstOrFail();
        $this->assertSame(ListingStatus::Draft, $listing->status);         // host not approved yet
        $this->assertSame('Pine View Homestay', $listing->title);
        $this->assertSame('homestay', $listing->category->value);
        $this->assertSame(250_000, $listing->nightly_price_minor);
        $this->assertSame(['wifi', 'geyser', 'breakfast', 'pets_allowed', 'washer'], $listing->amenities);
        $this->assertTrue((bool) $listing->pets_allowed);
        $this->assertSame('793003', $listing->postal_code);
        $this->assertEqualsWithDelta(25.5712, (float) $listing->latitude, 0.0001);   // from the Maps link
        $this->assertEqualsWithDelta(91.8971, (float) $listing->longitude, 0.0001);
        $this->assertSame(3, $listing->photos()->count());
        $this->assertSame('No smoking indoors. Quiet hours 10 pm to 7 am.', $listing->house_rules);

        $this->assertEqualsCanonicalizing(
            [VerificationDocumentType::GovernmentId->value, VerificationDocumentType::PropertyOwnership->value],
            VerificationDocument::query()->where('user_id', $guest->id)->get()->map(fn ($d) => $d->type->value)->all());

        $this->assertTrue(AuditLog::query()->where('action', 'host.onboarding_submitted')->exists());

        $this->get(route('host.onboarding.thanks'))->assertOk()
            ->assertSee('Thank you for applying to host on UrbanBNB!')
            ->assertSee('+91 98561 99162')
            ->assertSee('Pine View Homestay');
    }

    public function test_mistakes_come_back_as_field_errors_and_nothing_is_saved(): void
    {
        $guest = $this->makeUser(['name' => 'Dapbiang Lyngdoh']);

        $this->actingAs($guest)->postJson(route('host.apply'), $this->form([
            'signature' => 'Someone Else',
            'account_number_confirmation' => '999999999999',
            'photos' => [UploadedFile::fake()->image('only-one.jpg')],
            'pincode' => '12345',
            'phone' => '12345',
            'agree_rules' => null,
        ]))->assertStatus(422)->assertJsonValidationErrors([
            'signature', 'account_number', 'photos', 'pincode', 'phone', 'agree_rules',
        ]);

        $this->assertNull($guest->refresh()->hostProfile);
        $this->assertSame(0, Listing::query()->count());
        $this->assertSame(UserRole::Customer, $guest->role);
    }

    public function test_a_manager_sends_an_noc_and_upi_works_without_bank_fields(): void
    {
        $guest = $this->makeUser();

        $this->actingAs($guest)->postJson(route('host.apply'), $this->form([
            'host_relationship' => 'manager',
            'payout_method' => 'vpa', 'vpa' => 'Dapbiang@OKICICI',
            'bank_name' => null, 'account_number' => null, 'account_number_confirmation' => null, 'ifsc' => null,
            'maps_url' => null, 'property_state' => 'Other', 'property_state_other' => 'West Bengal', 'locality' => 'Darjeeling',
        ]))->assertOk();

        $guest->refresh();
        $this->assertSame('vpa', $guest->hostProfile->payout_method);
        $this->assertSame('dapbiang@okicici', $guest->hostProfile->vpa_masked);
        $this->assertTrue(VerificationDocument::query()->where('user_id', $guest->id)
            ->where('type', VerificationDocumentType::Noc->value)->exists());

        $listing = $guest->listings()->firstOrFail();
        $this->assertSame('West Bengal', $listing->state);
        $this->assertTrue($guest->hostProfile->onboarding['location_approximate'], 'no pin given, so the reviewer is told');
    }

    public function test_google_maps_links_are_read_for_a_pin(): void
    {
        $this->assertSame([25.5712, 91.8971], HostOnboarding::coordinatesFromMapsUrl('https://www.google.com/maps/@25.5712,91.8971,15z'));
        $this->assertSame([26.1445, 91.7362], HostOnboarding::coordinatesFromMapsUrl('https://www.google.com/maps/place/X/data=!3d26.1445!4d91.7362'));
        $this->assertSame([24.817, 93.9368], HostOnboarding::coordinatesFromMapsUrl('https://maps.google.com/?q=24.817,93.9368'));
        $this->assertNull(HostOnboarding::coordinatesFromMapsUrl('https://maps.app.goo.gl/AbCdEf123'));
        $this->assertNull(HostOnboarding::coordinatesFromMapsUrl(null));
    }

    public function test_the_admin_reviewer_sees_the_onboarding_answers(): void
    {
        $guest = $this->makeUser();
        $this->actingAs($guest)->postJson(route('host.apply'), $this->form())->assertOk();

        $admin = $this->makeUser(['admin_role' => \App\Enums\AdminRole::SuperAdmin], UserRole::Admin);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $this->actingAs($admin)
            ->get(HostProfileResource::getUrl('view', ['record' => $guest->refresh()->hostProfile]))
            ->assertOk()
            ->assertSee('Onboarding application')
            ->assertSee('Property owner')
            ->assertSee('Pine View Homestay')
            ->assertSee('State Bank of India');
    }
}
