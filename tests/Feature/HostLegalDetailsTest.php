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
            'pan' => 'ABCDE1234F',                       // 4th letter D: not an individual's PAN
            'date_of_birth' => now()->subYears(17)->toDateString(),
            'residence_pincode' => '012345',
            'id_document_type' => 'ration_card',
            'id_number_last4' => '12',
            'agree' => false,
            'signature' => 'Someone Else',
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'pan', 'date_of_birth', 'residence_pincode', 'id_document_type', 'id_number_last4', 'agree', 'signature',
        ]);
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
        $this->actingAs($host = $this->pendingHost());

        $this->get('/host/verification')->assertOk()->assertSee('Tax and legal details')->assertSee('Live photo of you')
            ->assertSee('Open camera')->assertSee('getUserMedia', false)->assertSee('name="latitude"', false);
        $this->get('/host/legal-details')->assertOk()->assertSee('Legal name');

        $this->post('/host/legal-details', $this->valid())
            ->assertRedirect(route('host.verification'))->assertSessionHas('status');
        $this->assertSame([], $host->hostProfile()->first()->legalDetailsMissing());
    }

    public function test_approval_needs_the_legal_details_and_a_verified_live_photo(): void
    {
        $host = $this->pendingHost();
        $admin = $this->makeUser([], UserRole::Admin);
        $verify = app(VerificationService::class);

        foreach ([VerificationDocumentType::GovernmentId, VerificationDocumentType::Pan, VerificationDocumentType::PropertyOwnership] as $type) {
            $verify->approve($verify->submit($host, $type, UploadedFile::fake()->image('d.jpg')), $admin);
        }
        $this->assertContains('verified live photo', $verify->missing($host));
        $this->assertContains('PAN number', $verify->missing($host));

        $this->giveLegalDetails($host);
        $verify->approve($verify->submit($host, VerificationDocumentType::Selfie, UploadedFile::fake()->image('me.jpg')), $admin);

        $this->assertSame([], $verify->missing($host->refresh()));
        $this->assertTrue($verify->isComplete($host));
    }
}
