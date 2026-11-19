<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Http\Controllers\Controller;
use App\Notifications\VerifyEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        return $request->user()->hasVerifiedEmail()
            ? redirect()->route('trips')
            : view('auth.verify-email');
    }

    /**
     * The link is signed, so the signature middleware has already proved it was
     * not tampered with. What is left to check is that the hash matches this
     * user's current address: otherwise an old link would verify a new email.
     */
    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = $request->user();

        if ($user === null || $user->getKey() !== $id) {
            return redirect()->route('login')
                ->with('error', 'Sign in first, then open the link again.');
        }

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect()->route('verification.notice')
                ->with('error', 'That link was for a different email address. Send a new one.');
        }

        if ($user->hasVerifiedEmail()) {
            return redirect()->route('trips')->with('status', 'Your email is already confirmed.');
        }

        $user->forceFill(['email_verified_at' => now()])->save();
        event(new Verified($user));

        return redirect()->route('trips')->with('status', 'Email confirmed. Thank you.');
    }

    public function send(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return back()->with('status', 'Already confirmed.');
        }

        $request->user()->notify(new VerifyEmail);

        return back()->with('status', 'Sent. Check your inbox, and the spam folder.');
    }
}
