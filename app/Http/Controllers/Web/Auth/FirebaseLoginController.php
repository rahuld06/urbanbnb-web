<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Services\Auth\FirebaseTokenException;
use App\Services\Auth\FirebaseTokenVerifier;
use App\Services\Auth\SocialAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * The website's Google button and OTP box post here. Same verification as the
 * app, but the result is a normal session cookie rather than an API token.
 */
class FirebaseLoginController extends Controller
{
    public function __construct(
        private readonly FirebaseTokenVerifier $verifier,
        private readonly SocialAuthService $social,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id_token' => ['required', 'string', 'min:100', 'max:4096'],
        ]);

        try {
            $identity = $this->verifier->verify($data['id_token']);
        } catch (FirebaseTokenException $e) {
            Log::warning('Rejected a social sign-in on the website', [
                'reason' => $e->reason,
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => $e->getMessage()], 401);
        }

        $user = $this->social->resolve($identity);

        if ($user->role === UserRole::Admin || ! $user->is_active) {
            return response()->json(['message' => 'This account cannot sign in here.'], 403);
        }

        Auth::login($user, remember: true);
        // A fresh session id after sign-in, so a fixated one is useless.
        $request->session()->regenerate();

        // Same rule as the password form: the page they were heading to
        // (e.g. /host/dashboard) wins, otherwise hosts go to their desk.
        $fallback = match (true) {
            $user->isHost() => route('host.dashboard'),
            $user->isPartner() => route('partner.dashboard'),
            default => route('home'),
        };

        return response()->json([
            'redirect' => $request->session()->pull('url.intended', $fallback),
        ]);
    }
}
