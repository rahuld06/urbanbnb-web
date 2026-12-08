<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\HostStatus;
use App\Enums\UserRole;
use App\Enums\VerificationDocumentType;
use App\Models\HostProfile;
use App\Models\User;
use App\Services\Verification\VerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** PAN, legal name, date of birth, home address, photo ID, host agreement and the live photo. */
final class HostLegalDetailsTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private function pendingHost(): User
    {
        $host = $this->makeUser(['is_identity_verified' => false], UserRole::Host);
        HostProfile::query()->forceCreate(['user_id' => $host->id, 'display_name' => 'New Host', 'status' => HostStatus::PendingReview]);

        return $host;
    }

    private function valid(array $override = []): array
    {
        return $override + [
            'legal_name' => 'Asha Sharma', 'business_type' => 'individual', 'pan' => 'abcpe1234f',
            'date_of_birth' => '1990-04-12', 'residence_address' => '12 Laitumkhrah Road',
            'residence_city' => 'Shillong', 'residence_state' => 'Meghalaya', 'residence_pincode' => '793003',
            'id_document_type' => 'aadhaar', 'id_number_last4' => '4321', 'agree' => true, 'signature' => 'Asha Sharma',
            'host_relationship' => 'owner', 'property_address_line1' => 'Pine Hollow, House 4',
            'property_locality' => 'Laitumkhrah', 'property_city' => 'Shillong', 'property_state' => 'Meghalaya',
            'property_pincode' => '793003', 'property_landmark' => 'Opposite Don Bosco Museum',
            'property_latitude' => '25.5729', 'property_longitude' => '91.8968', 'property_location_accuracy' => '12',
            'property_location_source' => 'gps',
        ];
    }

    public function test_app_saves_the_details_and_keeps_only_the_last_four_of_the_pan(): void
    {
        Sanctum::actingAs($host = $this->pendingHost(), ['*']);

        $this->getJson('/api/v1/host/legal-details')->assertOk()
            ->assertJsonPath('missing', fn ($m) => in_array('PAN number', $m, true) && in_array('host agreement', $m, true));

        $this->putJson('/api/v1/host/legal-details', $this->valid())->assertOk()
            ->assertJsonPath('pan_last4', '234F')->assertJsonPath('missing', [])
            ->assertJsonMissing(['pan' => 'ABCPE1234F']);

        $profile = $host->hostProfile()->first();
        $this->assertSame('ABCPE1234F', $profile->pan_encrypted);
        $this->assertNotSame('ABCPE1234F', $profile->getRawOriginal('pan_encrypted'));
        $this->assertSame('1990-04-12', $host->refresh()->date_of_birth->format('Y-m-d'));
        $this->assertNotNull($profile->agreement_accepted_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'host.legal_details_saved']);

        // Saving again without the PAN keeps it, and the agreement need not be ticked twice.
        $this->putJson('/api/v1/host/legal-details', $this->valid(['pan' => '', 'agree' => null, 'residence_city' => 'Tura']))
            ->assertOk()->assertJsonPath('pan_last4', '234F')->assertJsonPath('residence_city', 'Tura');
    }

    public function test_bad_details_are_refused(): void
    {
        Sanctum::actingAs($this->pendingHost(), ['*']);

        $this->putJson('/api/v1/host/legal-details', $this->valid([
            'pan' => 'ABCD1234F',
            'date_of_birth' => now()->subYears(17)->toDateString(),
            'residence_pincode' => '012345',
            'id_document_type' => 'ration_card',
            'agree' => false,
            'signature' => 'Someone Else',
            'host_relationship' => 'tenant',
            'property_landmark' => '',
            'property_latitude' => '51.5072',            // London: not in India
            'property_location_source' => 'guess',
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'pan', 'date_of_birth', 'residence_pincode', 'id_document_type', 'agree', 'signature',
            'host_relationship', 'property_landmark', 'property_latitude', 'property_location_source',
        ]);

        // A voter ID needs its full number in the right format.
        $this->putJson('/api/v1/host/legal-details', $this->valid(['id_document_type' => 'voter_id', 'id_number' => 'AB12']))
            ->assertUnprocessable()->assertJsonValidationErrors('id_number');
    }

    public function test_full_id_numbers_are_kept_encrypted_but_never_a_full_aadhaar(): void
    {
        Sanctum::actingAs($host = $this->pendingHost(), ['*']);

        $this->putJson('/api/v1/host/legal-details', $this->valid(['id_document_type' => 'voter_id', 'id_number' => 'abc 1234567']))
            ->assertOk()->assertJsonPath('id_number_last4', '4567')->assertJsonPath('id_number_saved', true)
            ->assertJsonMissing(['ABC1234567'])
            ->assertJsonPath('property_maps_url', 'https://www.google.com/maps?q=25.5729,91.8968');
        $profile = $host->hostProfile()->first();
        $this->assertSame('ABC1234567', $profile->id_number_encrypted);
        $this->assertNotSame('ABC1234567', $profile->getRawOriginal('id_number_encrypted'));
        $this->assertSame('gps', $profile->property_location_source);
        $this->assertSame(12, $profile->property_location_accuracy_m);

        // Switching to Aadhaar: a full 12-digit number is cut to its last 4 and the old number is dropped.
        $this->putJson('/api/v1/host/legal-details', $this->valid(['pan' => '', 'agree' => null, 'id_number_last4' => '',
            'id_document_type' => 'aadhaar', 'id_number' => '1234 5678 9012']))->assertOk()->assertJsonPath('id_number_last4', '9012');
        $profile->refresh();
        $this->assertNull($profile->id_number_encrypted);
        $this->assertSame('9012', $profile->id_number_last4);
    }

    public function test_the_live_photo_must_be_a_camera_image_with_gps_taken_just_now(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($host = $this->pendingHost(), ['*']);
        $gps = ['latitude' => '25.5800', 'longitude' => '91.8900', 'accuracy' => '18.4', 'captured_at' => now()->toIso8601String()];

        $this->postJson('/api/v1/host/verification', [
            'type' => 'selfie', 'document' => UploadedFile::fake()->create('me.pdf', 100, 'application/pdf'),
        ] + $gps)->assertUnprocessable()->assertJsonValidationErrors('document');

        // No location, or an old picture: refused.
        $this->postJson('/api/v1/host/verification', ['type' => 'selfie', 'document' => UploadedFile::fake()->image('me.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors(['latitude', 'longitude', 'captured_at']);
        $this->postJson('/api/v1/host/verification', [
            'type' => 'selfie', 'document' => UploadedFile::fake()->image('me.jpg'), 'captured_at' => now()->subHour()->toIso8601String(),
        ] + $gps)->assertUnprocessable()->assertJsonValidationErrors('captured_at');

        // Other documents still need no location.
        $this->postJson('/api/v1/host/verification', ['type' => 'pan', 'document' => UploadedFile::fake()->image('pan.jpg')])->assertOk();

        $this->postJson('/api/v1/host/verification', ['type' => 'selfie', 'document' => UploadedFile::fake()->image('me.jpg')] + $gps)
            ->assertOk();
        $doc = $host->verificationDocuments()->where('type', 'selfie')->firstOrFail();
        $this->assertEquals(25.58, (float) $doc->latitude);
        $this->assertSame(18, $doc->location_accuracy_m);
        $this->assertNotNull($doc->captured_at);
        $this->assertSame('https://www.google.com/maps?q=25.58,91.89', $doc->mapsUrl());

        // Admin sees how far it was taken from the host's listing (0.01° east at this latitude is ~1.0 km).
        $this->makeListing($host, ['latitude' => 25.58, 'longitude' => 91.90]);
        $this->assertSame('On map · ±18 m · 1.0 km from their first listing', $doc->locationLabel());
    }

    public function test_website_form_saves_and_the_verification_page_lists_what_is_missing(): void
    {
        config(['firebase.web.api_key' => 'test-key', 'firebase.project_id' => 'test-project']);
        $this->actingAs($host = $this->pendingHost());
        $host->forceFill(['phone' => null, 'is_phone_verified' => false, 'is_email_verified' => true])->save();

        // Mobile not verified yet: both pages ask for it first and hold back the KYC forms.
        $this->get('/host/verification')->assertOk()->assertSee('First, verify your mobile number')
            ->assertSee('Verify your mobile number by SMS')->assertDontSee('Open camera')
            ->assertSee('host\/link-contact', false);
        $this->get('/host/legal-details')->assertOk()->assertSee('First, verify your mobile number')->assertDontSee('Save details');

        $host->forceFill(['phone' => '+919800000011', 'is_phone_verified' => true])->save();
        $this->get('/host/verification')->assertOk()->assertDontSee('First, verify your')
            ->assertSee('Tax and legal details')->assertSee('Live photo of you')
            ->assertSee('Government photo ID (front)')->assertSee('Government photo ID (back)')
            ->assertSee('name="side" value="back"', false)->assertSee('Cancelled cheque or passbook')
            ->assertSee('Address proof (optional)')
            ->assertSee('Open camera')->assertSee('getUserMedia', false)->assertSee('name="latitude"', false);
        $this->get('/host/legal-details')->assertOk()->assertSee('Legal name')->assertSee('Your role')
            ->assertSee('Use my current location')->assertSee('name="property_landmark"', false);
        $this->get('/host/payout-account')->assertOk()->assertSee('name="account_type"', false)->assertSee('cancelled cheque');

        $this->post('/host/legal-details', $this->valid())
            ->assertRedirect(route('host.verification'))->assertSessionHas('status');
        $this->assertSame([], $host->hostProfile()->first()->legalDetailsMissing());
    }

    public function test_approval_needs_contacts_legal_details_both_id_sides_live_photo_and_bank_proof(): void
    {
        $host = $this->pendingHost();
        $host->forceFill(['phone' => null, 'is_phone_verified' => false])->save();
        $admin = $this->makeUser([], UserRole::Admin);
        $verify = app(VerificationService::class);

        // The front of the photo ID alone does not verify identity.
        $verify->approve($verify->submit($host, VerificationDocumentType::GovernmentId, UploadedFile::fake()->image('f.jpg'), side: 'front'), $admin);
        $this->assertFalse((bool) $host->refresh()->is_identity_verified);
        $missing = $verify->missing($host);
        foreach (['verified mobile number', 'verified photo ID (back)', 'verified live photo', 'PAN number',
            'property location (GPS)', 'verified cancelled cheque or passbook'] as $item) {
            $this->assertContains($item, $missing);
        }
        $this->assertNotContains('verified photo ID (front)', $missing);

        $this->giveLegalDetails($host);
        foreach ($this->kycDocumentsForApproval() as [$type, $side]) {
            $verify->approve($verify->submit($host, VerificationDocumentType::from($type), UploadedFile::fake()->image('d.jpg'), side: $side), $admin);
        }

        $this->assertTrue((bool) $host->refresh()->is_identity_verified);
        $this->assertSame([], $verify->missing($host));
        $this->assertTrue($verify->isComplete($host));
    }

    public function test_photo_id_front_and_back_are_separate_uploads_and_the_checklist_shows_both(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($host = $this->pendingHost(), ['*']);

        $this->postJson('/api/v1/host/verification', ['type' => 'government_id', 'side' => 'front', 'document' => UploadedFile::fake()->image('f.jpg')])->assertOk();
        $this->postJson('/api/v1/host/verification', ['type' => 'government_id', 'side' => 'back', 'document' => UploadedFile::fake()->image('b.jpg')])->assertOk();
        // Re-sending the back replaces only the back.
        $this->postJson('/api/v1/host/verification', ['type' => 'government_id', 'side' => 'back', 'document' => UploadedFile::fake()->image('b2.jpg')])
            ->assertOk()
            ->assertJsonPath('documents.0.side', 'front')->assertJsonPath('documents.0.document.file_name', 'f.jpg')
            ->assertJsonPath('documents.1.side', 'back')->assertJsonPath('documents.1.document.file_name', 'b2.jpg')
            ->assertJsonPath('documents.0.label', 'Government photo ID (front)');
        $this->assertSame(2, $host->verificationDocuments()->where('type', 'government_id')->count());

        $types = collect($this->getJson('/api/v1/host/verification')->json('documents'))->pluck('type');
        $this->assertContains('bank_proof', $types);
    }

    public function test_bank_name_and_account_type_are_saved_with_the_payout_account(): void
    {
        config(['payments.payout_driver' => 'manual']);
        Sanctum::actingAs($host = $this->pendingHost(), ['*']);

        $this->postJson('/api/v1/host/payouts/bank-account', [
            'method' => 'bank_account', 'account_holder' => 'Asha Sharma', 'bank_name' => 'State Bank of India',
            'account_type' => 'savings', 'ifsc' => 'SBIN0001234', 'account_number' => '123456789012',
            'account_number_confirmation' => '123456789012',
        ])->assertCreated()->assertJsonPath('bank_name', 'State Bank of India')->assertJsonPath('account_type', 'savings');

        $this->postJson('/api/v1/host/payouts/bank-account', ['method' => 'bank_account', 'account_holder' => 'Asha Sharma',
            'account_type' => 'fixed', 'ifsc' => 'SBIN0001234', 'account_number' => '123456789012',
            'account_number_confirmation' => '123456789012'])->assertUnprocessable()->assertJsonValidationErrors('account_type');
    }
}
