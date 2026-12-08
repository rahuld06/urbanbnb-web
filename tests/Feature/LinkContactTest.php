<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Services\Auth\FirebaseIdentity;
use App\Services\Auth\SocialAuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Support\BuildsMarketplace;
use Tests\TestCase;

/** A host adds a verified mobile number or Gmail to the account they are signed in to. */
final class LinkContactTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private function google(string $email, bool $verified = true, string $uid = 'g-1'): FirebaseIdentity
    {
        return new FirebaseIdentity($uid, 'google.com', $email, $verified, null, 'Asha');
    }

    private function phone(string $phone, string $uid = 'p-1'): FirebaseIdentity
    {
        return new FirebaseIdentity($uid, 'phone', null, false, $phone, null);
    }

    public function test_a_phone_sign_up_links_a_gmail_and_a_google_sign_up_verifies_a_mobile(): void
    {
        $phoneUser = $this->makeUser(['email' => 'phone-abc@users.urbanbnb.invalid', 'phone' => '+919800000001',
            'is_phone_verified' => true, 'is_email_verified' => false, 'email_verified_at' => null], UserRole::Host);
        $this->assertSame(['verified email'], $phoneUser->contactsMissing());

        app(SocialAuthService::class)->link($phoneUser, $this->google('asha@gmail.com'));
        $phoneUser->refresh();
        $this->assertSame('asha@gmail.com', $phoneUser->email);
        $this->assertSame([], $phoneUser->contactsMissing());
        $this->assertDatabaseHas('social_accounts', ['user_id' => $phoneUser->id, 'provider' => 'google.com']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.contact_verified']);

        // Google sign-up whose typed number was never verified: the SMS code replaces it with the verified one.
        $googleUser = $this->makeUser(['email' => 'ravi@gmail.com', 'is_email_verified' => true,
            'phone' => '+919800000002', 'is_phone_verified' => false], UserRole::Host);
        $this->assertSame(['verified mobile number'], $googleUser->contactsMissing());
        app(SocialAuthService::class)->link($googleUser, $this->phone('+919800000003'));
        $this->assertSame('+919800000003', $googleUser->refresh()->phone);
        $this->assertSame([], $googleUser->contactsMissing());
    }

    public function test_a_contact_owned_by_another_account_or_an_unconfirmed_email_is_refused(): void
    {
        $this->makeUser(['email' => 'taken@gmail.com', 'phone' => '+919800000009']);
        $host = $this->makeUser(['phone' => null, 'is_phone_verified' => false], UserRole::Host);

        foreach ([$this->google('taken@gmail.com'), $this->phone('+919800000009'), $this->google('new@gmail.com', verified: false)] as $identity) {
            try {
                app(SocialAuthService::class)->link($host, $identity);
                $this->fail('Linking should have been refused.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('id_token', $e->errors());
            }
        }
        $this->assertNull($host->refresh()->phone);
    }

    public function test_the_endpoint_needs_a_valid_firebase_token(): void
    {
        Sanctum::actingAs($this->makeUser([], UserRole::Host), ['*']);

        $this->postJson('/api/v1/auth/link', [])->assertUnprocessable()->assertJsonValidationErrors('id_token');
        $response = $this->postJson('/api/v1/auth/link', ['id_token' => str_repeat('x', 120)]);
        $this->assertContains($response->status(), [422, 503]);
    }
}
