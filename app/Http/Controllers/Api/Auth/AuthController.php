<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'regex:/^\+[1-9]\d{7,14}$/', 'unique:users,phone'],
            'password' => ['required', Password::min(10)->mixedCase()->numbers()->uncompromised()],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        // Everyone registers as a customer. Host status comes from an approved application.
        $user = User::query()->create(Arr::except($data, ['device_name']));
        $user->forceFill(['password_set_at' => now()])->save();
        // The role comes from the column default, so read the row back before using it.
        $user->refresh();

        return $this->tokenResponse($user, $data['device_name'], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        // Admins use the Filament panel; no API tokens for them.
        if ($user->role === UserRole::Admin || ! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'This account cannot sign in here.']);
        }

        return $this->tokenResponse($user, $data['device_name']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('hostProfile');

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role->value,
            'abilities' => $request->user()->currentAccessToken()->abilities,
            'verification' => [
                'email' => $user->is_email_verified,
                'phone' => $user->is_phone_verified,
                'identity' => $user->is_identity_verified,
                'pan' => $user->is_pan_verified,
                'aadhaar' => $user->is_aadhaar_verified,
            ],
            'host' => $user->hostProfile ? [
                'status' => $user->hostProfile->status->value,
                'payout_driver' => config('payments.payout_driver'),
                // Destination ready (bank added + verified); approval is reported separately.
                'payouts_enabled' => app(\App\Services\Payments\PaymentManager::class)
                    ->payouts()->isReady($user->hostProfile),
            ] : null,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(status: 204);
    }

    private function tokenResponse(User $user, string $device, int $status = 200): JsonResponse
    {
        $token = $user->createToken(
            name: $device,
            abilities: $user->role->tokenAbilities(),
            expiresAt: now()->addDays(30),
        );

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'role' => $user->role->value,
            'abilities' => $user->role->tokenAbilities(),
        ], $status);
    }
}
