<?php

declare(strict_types=1);

namespace App\Services\Partners;

use App\Enums\PartnerStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\PartnerStatusChanged;
use App\Services\Auth\FirebaseIdentity;
use App\Services\Auth\SocialAuthService;
use App\Services\Referrals\ReferralCodes;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Freelancer partners: joining, being added by an admin, approval and suspension. */
final class PartnerService
{
    public function __construct(private readonly SocialAuthService $social) {}

    /**
     * Self sign-up. The number must be proven by an SMS code: either the
     * account is signed in with a verified number, or $phone carries the proof.
     *
     * @param array<string, mixed> $data validated by PartnerRegistrationRequest
     */
    public function register(array $data, ?User $user, ?FirebaseIdentity $phone): User
    {
        return DB::transaction(function () use ($data, $user, $phone) {
            if ($phone !== null) {
                if (! $phone->isPhone()) {
                    throw ValidationException::withMessages(['id_token' => 'Verify your mobile number with the SMS code.']);
                }
                $user = $user ? $this->social->link($user, $phone) : $this->social->resolve($phone);
            }

            if ($user === null || blank($user->phone) || ! $user->is_phone_verified) {
                throw ValidationException::withMessages(['phone' => 'Verify your mobile number with the SMS code first.']);
            }
            if ($user->isPartner()) {
                throw ValidationException::withMessages(['phone' => 'You already have a partner account. Sign in to see its status.']);
            }
            if ($user->isHost()) {
                throw ValidationException::withMessages(['phone' => 'You already host on UrbanBNB. Use "Refer a host" in your host dashboard instead.']);
            }
            if ($user->isAdmin() || $user->isSuspended()) {
                throw ValidationException::withMessages(['phone' => 'This account cannot become a partner.']);
            }

            $emailChanged = Str::lower($user->email) !== $data['email'];
            if ($emailChanged && User::withTrashed()->where('email', $data['email'])->whereKeyNot($user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'This email is already used by another UrbanBNB account.']);
            }

            $user->forceFill(['name' => $data['name'], 'email' => $data['email']]
                + ($emailChanged ? ['email_verified_at' => null, 'is_email_verified' => false] : []));
            $this->makePartner($user, $data, PartnerStatus::Pending);
            Audit::record('partner.registered', $user);
            if ($emailChanged) {
                DB::afterCommit(fn () => rescue(fn () => $user->sendEmailVerificationNotification()));
            }

            return $user;
        });
    }

    /** An admin adds a field agent they already trust: approved, with a working code. */
    public function createApproved(array $data, User $admin): User
    {
        return DB::transaction(function () use ($data, $admin) {
            $user = new User(['name' => $data['name'], 'email' => Str::lower($data['email']), 'phone' => $data['phone'],
                // Nobody knows this: they sign in with an SMS code, Google or a password reset.
                'password' => Str::password(32)]);
            $this->makePartner($user, $data, PartnerStatus::Approved);
            $user->partnerProfile->update(['reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            Audit::record('partner.created', $user);

            return $user;
        });
    }

    public function approve(User $partner, User $admin): void
    {
        $this->decide($partner, $admin, PartnerStatus::Approved);
    }

    public function suspend(User $partner, User $admin, string $reason): void
    {
        $this->decide($partner, $admin, PartnerStatus::Suspended, $reason);
    }

    private function decide(User $partner, User $admin, PartnerStatus $status, ?string $reason = null): void
    {
        DB::transaction(function () use ($partner, $admin, $status, $reason) {
            $old = $partner->partner_status;
            $partner->forceFill(['partner_status' => $status])->save();
            ReferralCodes::ensure($partner);
            $partner->partnerProfile()->updateOrCreate([], ['reviewed_by' => $admin->id, 'reviewed_at' => now(), 'review_note' => $reason]);
            Audit::record('partner.'.$status->value, $partner, old: ['status' => $old?->value], new: ['status' => $status->value], reason: $reason);
            DB::afterCommit(fn () => rescue(fn () => $partner->notify(new PartnerStatusChanged($status, $reason))));
        });
    }

    private function makePartner(User $user, array $data, PartnerStatus $status): void
    {
        $user->forceFill(['role' => UserRole::Partner, 'partner_status' => $status, 'service_area' => $data['service_area']])->save();
        $user->refresh();
        ReferralCodes::ensure($user);

        $bank = ($data['payout_method'] ?? null) === 'bank_account';
        $upi = ($data['payout_method'] ?? null) === 'vpa';
        $user->partnerProfile()->create([
            'pan_encrypted' => $data['pan'] ?? null,
            'pan_last4' => filled($data['pan'] ?? null) ? substr($data['pan'], -4) : null,
            'payout_method' => $data['payout_method'] ?? null,
            'account_holder' => $bank || $upi ? $data['account_holder'] : null,
            'bank_ifsc' => $bank ? $data['ifsc'] : null,
            'bank_account_last4' => $bank ? substr($data['account_number'], -4) : null,
            'bank_account_number_encrypted' => $bank ? $data['account_number'] : null,
            'vpa_masked' => $upi ? Str::mask($data['vpa'], '*', 2, max(strpos($data['vpa'], '@') - 2, 0)) : null,
            'vpa_encrypted' => $upi ? $data['vpa'] : null,
        ]);

        DB::afterCommit(fn () => rescue(fn () => $user->notify(new PartnerStatusChanged($status))));
    }
}
