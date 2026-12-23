<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\ProfileController;
use App\Models\User;
use App\Notifications\VerifyEmail;
use App\Services\Messaging\MessagingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** The signed-in person's own account, for both apps. Mirrors /account on the website. */
class AccountController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(self::present($request->user()));
    }

    public function update(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'email' => ['sometimes', 'email', 'max:190', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 \-]{7,20}$/'],
            'date_of_birth' => ['nullable', 'date', 'before:-18 years'],
            'country' => ['nullable', 'string', 'size:2'],
            'preferred_language' => ['nullable', 'string', 'max:5'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 \-]{7,20}$/'],
        ], [
            'date_of_birth.before' => 'You must be 18 or older to book a stay.',
        ]);

        if (isset($data['email']) && $data['email'] !== $user->email) {
            $user->email_verified_at = null;
        }

        // A number counts as verified only after an SMS code.
        if (array_key_exists('phone', $data) && $data['phone'] !== $user->phone) {
            $user->is_phone_verified = false;
        }

        $user->fill($data)->save();

        return response()->json(self::present($user->fresh()));
    }

    public function avatar(Request $request): JsonResponse
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096']]);
        $user = $request->user();

        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }
        $user->forceFill(['avatar_path' => $request->file('avatar')->store('avatars', 'public')])->save();

        return response()->json(self::present($user));
    }

    public function password(Request $request): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)->mixedCase()->numbers()],
        ], [
            'current_password.current_password' => 'That is not your current password.',
        ]);

        $user = $request->user();
        $current = $user->currentAccessToken();
        $user->forceFill(['password' => Hash::make((string) $request->string('password')), 'password_set_at' => now()])->save();
        // Sign out every other device; keep this one.
        $user->tokens()->where('id', '!=', $current->id)->delete();

        return response()->json(['message' => 'Password changed. Other devices have been signed out.']);
    }

    public function setPassword(Request $request): JsonResponse
    {
        $user = $request->user();
        // Google and phone sign-ups get a random password nobody knows; they may choose their own once.
        abort_if($user->password_set_at !== null, 422, 'You already have a password. Use change password instead.');

        $request->validate([
            'password' => ['required', 'confirmed', PasswordRule::min(10)->mixedCase()->numbers()],
        ]);

        $user->forceFill(['password' => Hash::make((string) $request->string('password')), 'password_set_at' => now()])->save();

        return response()->json(['message' => 'Password set. You can now sign in with email and password.']);
    }

    public function notifications(Request $request): JsonResponse
    {
        $keys = array_keys(ProfileController::OPTIONAL_EMAILS);
        $data = $request->validate([
            'emails' => ['present', 'array'],
            'emails.*' => [Rule::in($keys)],
        ]);

        $request->user()->forceFill([
            'notification_preferences' => collect($keys)
                ->mapWithKeys(fn (string $k) => [$k => in_array($k, $data['emails'], true)])->all(),
        ])->save();

        return response()->json(self::present($request->user()));
    }

    public function sendVerification(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return response()->json(['message' => 'Already confirmed.']);
        }
        $request->user()->notify(new VerifyEmail);

        return response()->json(['message' => 'Sent. Check your inbox, and the spam folder.']);
    }

    /** Public: always answers the same way, so it cannot be used to find accounts. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:190']]);
        Password::sendResetLink($request->only('email'));

        return response()->json([
            'message' => 'If that address has an account, a reset link is on its way. It expires in an hour.',
        ]);
    }

    public function deactivate(Request $request): JsonResponse
    {
        $request->validate([
            'confirm' => ['required', 'in:DEACTIVATE'],
            'password' => ['required', 'current_password:sanctum'],
        ], ['confirm.in' => 'Type DEACTIVATE to confirm.']);

        $user = $request->user();
        $active = ['requested', 'confirmed', 'checked_in'];
        abort_if(
            $user->hostedBookings()->whereIn('status', $active)->exists()
            || $user->bookings()->whereIn('status', $active)->exists(),
            409,
            'You have a stay that has not finished yet. Finish or cancel it first, then deactivate.',
        );

        $user->forceFill(['deactivated_at' => now(), 'is_active' => false])->save();
        $user->listings()->where('status', 'approved')->update(['status' => 'archived']);
        $user->tokens()->delete();

        return response()->json(['message' => 'Your account is closed. Email us within 30 days if you want it back.']);
    }

    /**
     * Swap this device's token for a new one carrying the person's current
     * abilities, e.g. right after a host application turns a guest into a host.
     */
    public function refreshToken(Request $request): JsonResponse
    {
        $user = $request->user()->fresh();
        $old = $request->user()->currentAccessToken();
        $token = $user->createToken(
            name: $old->name,
            abilities: $user->role->tokenAbilities(),
            expiresAt: now()->addDays(30),
        );
        $old->delete();

        return response()->json([
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'role' => $user->role->value,
            'abilities' => $user->role->tokenAbilities(),
        ]);
    }

    public function notificationsFeed(Request $request): JsonResponse
    {
        $page = $request->user()->notifications()->latest()->cursorPaginate(30);

        return response()->json($page->through(fn ($n) => [
            'id' => $n->id,
            'type' => class_basename($n->type),
            'data' => $n->data,
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
        ]));
    }

    public function markNotificationsRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public static function present(User $user): array
    {
        $user->loadMissing('hostProfile');
        $prefs = $user->notification_preferences ?? [];

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->hasVerifiedEmail(),
            'needs_email' => str_ends_with((string) $user->email, '@users.urbanbnb.invalid'),
            'has_password' => $user->password_set_at !== null,
            'phone' => $user->phone,
            'avatar_url' => $user->avatarUrl(),
            'date_of_birth' => $user->date_of_birth?->toDateString(),
            'country' => $user->country,
            'preferred_language' => $user->preferred_language,
            'emergency_contact_name' => $user->emergency_contact_name,
            'emergency_contact_phone' => $user->emergency_contact_phone,
            'role' => $user->role->value,
            'notification_emails' => collect(array_keys(ProfileController::OPTIONAL_EMAILS))
                ->mapWithKeys(fn ($k) => [$k => (bool) ($prefs[$k] ?? true)])->all(),
            'unread_messages' => app(MessagingService::class)->unreadCount($user),
            'unread_notifications' => $user->unreadNotifications()->count(),
            'host' => $user->hostProfile ? [
                'status' => $user->hostProfile->status->value,
                'display_name' => $user->hostProfile->display_name,
                'rejection_reason' => $user->hostProfile->rejection_reason,
                'can_receive_payouts' => $user->hostProfile->canReceivePayouts(),
            ] : null,
            'partner' => $user->isPartner() ? ['status' => $user->partner_status?->value, 'service_area' => $user->service_area] : null,
        ];
    }
}
