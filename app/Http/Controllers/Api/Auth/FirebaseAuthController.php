<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Services\Auth\FirebaseTokenException;
use App\Services\Auth\FirebaseTokenVerifier;
use App\Services\Auth\SocialAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Google and phone sign-in for the app.
 *
 * The app authenticates with Firebase, then sends us the resulting ID token.
 * We verify that token ourselves and issue our own Sanctum token, so Firebase
 * is a way of proving identity, never a way of holding a session here.
 */
class FirebaseAuthController extends Controller
{
    public function __construct(
        private readonly FirebaseTokenVerifier $verifier,
        private readonly SocialAuthService $social,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id_token' => ['required', 'string', 'min:100', 'max:4096'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        try {
            $identity = $this->verifier->verify($data['id_token']);
        } catch (FirebaseTokenException $e) {
            Log::warning('Rejected a social sign-in', [
                'reason' => $e->reason,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'message' => $e->getMessage(),
                'code' => $e->reason,
            ], $e->reason === 'NOT_CONFIGURED' ? 503 : 401);
        }

        $user = $this->social->resolve($identity);

        // Admins belong in the panel, and a suspended account stays out.
        if ($user->role === UserRole::Admin || ! $user->is_active) {
            return response()->json([
                'message' => 'This account cannot sign in here.',
                'code' => 'ACCOUNT_UNAVAILABLE',
            ], 403);
        }

        $token = $user->createToken(
            name: $data['device_name'],
            abilities: $user->role->tokenAbilities(),
            expiresAt: now()->addDays(30),
        );

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'role' => $user->role->value,
            'abilities' => $user->role->tokenAbilities(),
            'signed_in_with' => $identity->provider,
            // True on a first-time account, so the app can ask for the details
            // Google and SMS cannot give us.
            'is_new' => $user->wasRecentlyCreated,
            'needs_email' => str_ends_with($user->email, '@users.urbanbnb.invalid'),
        ], 200);
    }
}
