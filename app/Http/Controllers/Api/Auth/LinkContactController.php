<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\FirebaseTokenException;
use App\Services\Auth\FirebaseTokenVerifier;
use App\Services\Auth\SocialAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Adds a verified contact to the signed-in account: a Gmail proved by Google
 * sign-in, or a mobile number proved by an SMS code. Both arrive as a Firebase
 * ID token, which we verify ourselves. Used by the app and the website.
 */
class LinkContactController extends Controller
{
    public function __construct(
        private readonly FirebaseTokenVerifier $verifier,
        private readonly SocialAuthService $social,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['id_token' => ['required', 'string', 'min:100', 'max:4096']]);

        try {
            $identity = $this->verifier->verify($data['id_token']);
        } catch (FirebaseTokenException $e) {
            return response()->json(['message' => $e->getMessage(), 'code' => $e->reason],
                $e->reason === 'NOT_CONFIGURED' ? 503 : 422);
        }

        $user = $this->social->link($request->user(), $identity);

        return response()->json([
            'message' => $identity->isPhone() ? 'Mobile number verified.' : 'Email verified.',
            'email' => $user->email,
            'phone' => $user->phone,
            'contacts_missing' => $user->contactsMissing(),
        ]);
    }
}
