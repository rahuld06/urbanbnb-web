<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\SafeRedirect;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function showLogin(Request $request): View
    {
        $this->rememberReturnPath($request);

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($data, $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        $request->session()->regenerate();
        $user = $request->user();

        if (! $user->is_active) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => 'This account is suspended.']);
        }

        return redirect()->intended(match (true) {
            $user->isAdmin() => '/admin',
            $user->isHost() => route('host.dashboard'),
            $user->isPartner() => route('partner.dashboard'),
            default => route('home'),
        });
    }

    public function showRegister(Request $request): View
    {
        $this->rememberReturnPath($request);

        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'regex:/^\+[1-9]\d{7,14}$/', 'unique:users,phone'],
            'password' => ['required', 'confirmed', Password::min(10)->mixedCase()->numbers()],
        ]);

        // Always a customer; hosting requires an approved application.
        $user = User::query()->create($data);
        $user->forceFill(['role' => UserRole::Customer, 'password_set_at' => now()])->save();

        Auth::login($user);

        // Sent now rather than later: an unconfirmed address is the commonest
        // reason a guest never receives their check-in code.
        $user->sendEmailVerificationNotification();
        $request->session()->regenerate();

        // Back to where they were heading (e.g. the host desk), otherwise home.
        return redirect()->intended(route('home'))->with('status', 'Welcome to UrbanBNB!');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    /**
     * /login?redirect=/host/dashboard: after signing in by any method, the
     * user lands there. Stored as Laravel's "intended" URL, the same place the
     * auth middleware puts it, so all sign-in paths read it the same way.
     */
    private function rememberReturnPath(Request $request): void
    {
        $path = SafeRedirect::path($request->query('redirect'));

        if ($path !== null) {
            $request->session()->put('url.intended', url($path));
        }
    }
}
