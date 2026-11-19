<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Verifies a Firebase ID token the way Google documents it: an RS256 signature
 * against Google's published certificates, then issuer, audience, expiry,
 * subject and sign-in-method checks.
 *
 * The phone or browser talks to Google; we never take its word for who the
 * person is. Only a token that passes every check below leads to a session,
 * and the session we hand back is our own, not Firebase's.
 */
final class FirebaseTokenVerifier
{
    private const CACHE_KEY = 'firebase.securetoken.certs';

    public function verify(string $idToken): FirebaseIdentity
    {
        $projectId = (string) config('firebase.project_id');

        if ($projectId === '') {
            throw new FirebaseTokenException('Social sign-in is not configured on this server.', 'NOT_CONFIGURED');
        }

        try {
            // php-jwt checks the signature, exp, iat and nbf, and accepts only
            // RS256, which is what blocks "alg: none" and HMAC confusion attacks.
            $claims = (array) JWT::decode($idToken, $this->signingKeys());
        } catch (FirebaseTokenException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new FirebaseTokenException('That sign-in could not be verified. Please try again.', 'SIGNATURE');
        }

        $this->assert(($claims['aud'] ?? null) === $projectId, 'AUDIENCE');
        $this->assert(($claims['iss'] ?? null) === 'https://securetoken.google.com/'.$projectId, 'ISSUER');
        $this->assert(isset($claims['sub']) && is_string($claims['sub']) && $claims['sub'] !== '', 'SUBJECT');

        // auth_time is when the person actually authenticated. A stale value
        // means someone is replaying an old token.
        $authTime = (int) ($claims['auth_time'] ?? 0);
        $maxAge = (int) config('firebase.max_auth_age_minutes') * 60;
        $this->assert($authTime > 0 && (time() - $authTime) <= $maxAge, 'STALE');

        $firebase = (array) ($claims['firebase'] ?? []);
        $provider = (string) ($firebase['sign_in_provider'] ?? '');
        $this->assert(in_array($provider, (array) config('firebase.allowed_providers'), true), 'PROVIDER');

        $email = $claims['email'] ?? null;
        $phone = $claims['phone_number'] ?? null;

        // A phone sign-in must carry a phone number; a Google one must carry an email.
        $this->assert($provider !== 'phone' || (is_string($phone) && $phone !== ''), 'NO_PHONE');
        $this->assert($provider !== 'google.com' || (is_string($email) && $email !== ''), 'NO_EMAIL');

        return new FirebaseIdentity(
            uid: (string) $claims['sub'],
            provider: $provider,
            email: is_string($email) ? mb_strtolower($email) : null,
            emailVerified: (bool) ($claims['email_verified'] ?? false),
            phone: is_string($phone) ? $phone : null,
            name: is_string($claims['name'] ?? null) ? $claims['name'] : null,
        );
    }

    /**
     * Google's signing certificates, cached so we are not fetching them on
     * every sign-in. Google rotates them roughly daily.
     *
     * @return array<string, Key>
     */
    private function signingKeys(): array
    {
        $certificates = Cache::remember(
            self::CACHE_KEY,
            now()->addMinutes((int) config('firebase.certs_cache_minutes')),
            function (): array {
                $response = Http::timeout(10)->get((string) config('firebase.certs_url'));

                if ($response->failed()) {
                    throw new FirebaseTokenException('Could not reach Google to check that sign-in.', 'CERTS');
                }

                return (array) $response->json();
            },
        );

        $keys = [];

        foreach ($certificates as $kid => $certificate) {
            $publicKey = openssl_pkey_get_public((string) $certificate);

            if ($publicKey !== false) {
                $keys[(string) $kid] = new Key($publicKey, 'RS256');
            }
        }

        if ($keys === []) {
            Cache::forget(self::CACHE_KEY);

            throw new FirebaseTokenException('Could not read Google\'s signing keys.', 'CERTS');
        }

        return $keys;
    }

    private function assert(bool $passed, string $reason): void
    {
        if (! $passed) {
            throw new FirebaseTokenException('That sign-in could not be verified.', $reason);
        }
    }
}
