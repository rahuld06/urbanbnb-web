<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    /** Emails a person may switch off. Anything tied to money is not here. */
    public const OPTIONAL_EMAILS = [
        'messages' => 'When your host or guest sends you a message',
        'reminders' => 'Reminders before check-in and check-out',
        'review_requests' => 'A nudge to review a stay after you leave',
        'product' => 'Occasional news about UrbanBNB',
    ];

    public function show(Request $request): View
    {
        return view('profile.show', [
            'user' => $request->user(),
            'optionalEmails' => self::OPTIONAL_EMAILS,
            'guestReviews' => \App\Models\GuestReview::query()->published()->where('guest_id', $request->user()->id)
                ->with('host')->latest()->limit(10)->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 \-]{7,20}$/'],
            'date_of_birth' => ['nullable', 'date', 'before:-18 years'],
            'country' => ['nullable', 'string', 'size:2'],
            'preferred_language' => ['nullable', 'string', 'max:5'],
            'emergency_contact_name' => ['nullable', 'string', 'max:120'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 \-]{7,20}$/'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'date_of_birth.before' => 'You must be 18 or older to book a stay.',
        ]);

        // Changing the email un-verifies it: otherwise anyone could inherit a
        // verified status by editing the address afterwards.
        if ($data['email'] !== $user->email) {
            $user->email_verified_at = null;
        }

        // Same for the number: it counts as verified only after an SMS code.
        if (array_key_exists('phone', $data) && $data['phone'] !== $user->phone) {
            $user->is_phone_verified = false;
        }

        if ($request->hasFile('avatar')) {
            if ($user->avatar_path) {
                Storage::disk('public')->delete($user->avatar_path);
            }
            $data['avatar_path'] = $request->file('avatar')->store('avatars', 'public');
        }

        unset($data['avatar']);
        $user->fill($data)->save();

        return back()->with('status', 'Your details are saved.');
    }

    public function password(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(10)->mixedCase()->numbers()],
        ], [
            'current_password.current_password' => 'That is not your current password.',
        ]);

        $request->user()->forceFill(['password' => Hash::make($request->string('password')), 'password_set_at' => now()])->save();

        // Every other device is signed out: a password change usually means
        // the old one is no longer trusted.
        $request->user()->tokens()->delete();
        Auth::logoutOtherDevices($request->string('password'));

        return back()->with('status', 'Password changed. Other devices have been signed out.');
    }

    public function notifications(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'emails' => ['nullable', 'array'],
            'emails.*' => [Rule::in(array_keys(self::OPTIONAL_EMAILS))],
        ]);

        $chosen = $data['emails'] ?? [];

        $request->user()->forceFill([
            'notification_preferences' => collect(array_keys(self::OPTIONAL_EMAILS))
                ->mapWithKeys(fn (string $key) => [$key => in_array($key, $chosen, true)])
                ->all(),
        ])->save();

        return back()->with('status', 'Email preferences saved.');
    }

    /** Push, SMS and WhatsApp. Separate from the email list, which rewrites its own column in full. */
    public function channels(Request $request): RedirectResponse
    {
        $request->validate(['channels' => ['nullable', 'array'], 'channels.*' => [Rule::in(['push', 'sms', 'whatsapp'])]]);
        $chosen = $request->input('channels', []);

        $request->user()->forceFill([
            'channel_preferences' => collect(['push', 'sms', 'whatsapp'])
                ->mapWithKeys(fn (string $c) => [$c => in_array($c, $chosen, true)])->all(),
        ])->save();

        return back()->with('status', 'Alert preferences saved.');
    }

    /**
     * Deactivation, not deletion.
     *
     * Bookings, invoices and payout records have to survive: they are tax
     * documents and the other side of a transaction someone else was part of.
     * The account is closed, tokens are revoked, and listings come down.
     */
    public function deactivate(Request $request): RedirectResponse
    {
        $request->validate([
            'confirm' => ['required', 'in:DEACTIVATE'],
            'password' => ['required', 'current_password'],
        ], [
            'confirm.in' => 'Type DEACTIVATE to confirm.',
        ]);

        $user = $request->user();

        if ($user->hostedBookings()->whereIn('status', ['requested', 'confirmed', 'checked_in'])->exists()
            || $user->bookings()->whereIn('status', ['requested', 'confirmed', 'checked_in'])->exists()) {
            return back()->with('error',
                'You have a stay that has not finished yet. Finish or cancel it first, then deactivate.');
        }

        $user->forceFill(['deactivated_at' => now(), 'is_active' => false])->save();
        $user->tokens()->delete();
        $user->listings()->where('status', 'approved')->update(['status' => 'archived']);

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('status',
            'Your account is closed. Email us within 30 days if you want it back.');
    }
}
