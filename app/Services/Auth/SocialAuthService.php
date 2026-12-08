<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a verified Firebase identity into one of our accounts.
 *
 * Linking is where social sign-in usually goes wrong, so the rules are strict:
 *
 *   • A known provider UID always wins. That is the strongest signal we have.
 *   • Google may join an existing account only when Google says the address is
 *     verified. Otherwise anyone could register somebody else's address with a
 *     third-party provider and walk into their account.
 *   • A phone number may join an existing account because Firebase only issues
 *     a phone token after an SMS code was entered on that number.
 *   • Anything else creates a fresh account.
 *
 * A suspended account is never signed in, whichever route it arrives by.
 */
final class SocialAuthService
{
    public function resolve(FirebaseIdentity $identity): User
    {
        return DB::transaction(function () use ($identity) {
            $user = $this->findByProviderUid($identity)
                ?? $this->findByVerifiedContact($identity)
                ?? $this->createUser($identity);

            $this->rememberProvider($user, $identity);
            $this->markVerified($user, $identity);

            return $user->refresh();
        });
    }

    /**
     * Adds a contact the provider proved to an account that is already signed in:
     * a Google-verified email, or a phone number that received the SMS code.
     * Refused when it belongs to someone else, so nobody can take over an account.
     */
    public function link(User $user, FirebaseIdentity $identity): User
    {
        return DB::transaction(function () use ($user, $identity) {
            $owner = $this->findByProviderUid($identity);
            if ($owner && $owner->id !== $user->id) {
                throw ValidationException::withMessages(['id_token' => 'This '.($identity->isPhone() ? 'number' : 'Google account')
                    .' is already used by another UrbanBnB account. Sign in with it, or contact support.']);
            }

            if ($identity->isGoogle()) {
                if (! $identity->emailVerified || $identity->email === null) {
                    throw ValidationException::withMessages(['id_token' => 'Google did not confirm this email address.']);
                }
                if (User::withTrashed()->where('email', $identity->email)->whereKeyNot($user->id)->exists()) {
                    throw ValidationException::withMessages(['id_token' => 'This email is already used by another UrbanBnB account. Sign in with it, or contact support.']);
                }
                $user->forceFill(['email' => $identity->email, 'is_email_verified' => true, 'email_verified_at' => now()])->save();
            } elseif ($identity->isPhone() && $identity->phone !== null) {
                if (User::withTrashed()->where('phone', $identity->phone)->whereKeyNot($user->id)->exists()) {
                    throw ValidationException::withMessages(['id_token' => 'This number is already used by another UrbanBnB account. Sign in with it, or contact support.']);
                }
                $user->forceFill(['phone' => $identity->phone, 'is_phone_verified' => true])->save();
            } else {
                throw ValidationException::withMessages(['id_token' => 'Use Google or an SMS code to verify.']);
            }

            $this->rememberProvider($user, $identity);
            Audit::record('account.contact_verified', $user, new: ['via' => $identity->provider]);

            return $user->refresh();
        });
    }

    private function findByProviderUid(FirebaseIdentity $identity): ?User
    {
        $account = SocialAccount::query()
            ->where('provider', $identity->provider)
            ->where('provider_uid', $identity->uid)
            ->with('user')
            ->first();

        return $account?->user;
    }

    /** Join an existing account only on a contact detail the provider verified. */
    private function findByVerifiedContact(FirebaseIdentity $identity): ?User
    {
        if ($identity->isGoogle() && $identity->emailVerified && $identity->email !== null) {
            return User::query()->where('email', $identity->email)->first();
        }

        if ($identity->isPhone() && $identity->phone !== null) {
            return User::query()->where('phone', $identity->phone)->first();
        }

        return null;
    }

    private function createUser(FirebaseIdentity $identity): User
    {
        $user = new User([
            'name' => $identity->displayName(),
            // Phone-only sign-ups have no email yet; a placeholder keeps the
            // unique index honest until they add a real one.
            'email' => $identity->email ?? $this->placeholderEmail($identity),
            'phone' => $identity->phone,
            // Never null: a random secret means nobody can sign in with a
            // password until this person deliberately sets one.
            'password' => Str::password(32),
        ]);

        $user->role = UserRole::Customer;
        $user->is_active = true;
        $user->save();

        return $user;
    }

    private function rememberProvider(User $user, FirebaseIdentity $identity): void
    {
        SocialAccount::query()->updateOrCreate(
            ['provider' => $identity->provider, 'provider_uid' => $identity->uid],
            [
                'user_id' => $user->id,
                'email' => $identity->email,
                'phone' => $identity->phone,
                'last_login_at' => now(),
            ],
        );
    }

    /**
     * Carry across what the provider proved, and fill in blanks. Existing
     * values are never overwritten: a person who set their own name keeps it.
     */
    private function markVerified(User $user, FirebaseIdentity $identity): void
    {
        $changes = [];

        if ($identity->isGoogle() && $identity->emailVerified && ! $user->is_email_verified) {
            $changes['is_email_verified'] = true;
            $changes['email_verified_at'] = now();
        }

        if ($identity->isPhone() && ! $user->is_phone_verified) {
            $changes['is_phone_verified'] = true;
        }

        if ($identity->phone !== null && $user->phone === null) {
            $changes['phone'] = $identity->phone;
        }

        if ($identity->email !== null && $this->hasPlaceholderEmail($user)) {
            $changes['email'] = $identity->email;
        }

        if ($changes !== []) {
            $user->forceFill($changes)->save();
        }
    }

    private function placeholderEmail(FirebaseIdentity $identity): string
    {
        return 'phone-'.substr(hash('sha256', $identity->uid), 0, 24).'@users.urbanbnb.invalid';
    }

    private function hasPlaceholderEmail(User $user): bool
    {
        return str_ends_with($user->email, '@users.urbanbnb.invalid');
    }
}
