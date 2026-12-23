<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Enums\BookingStatus;
use App\Enums\DisputeStatus;
use App\Enums\EscrowStatus;
use App\Enums\ListingStatus;
use App\Enums\ReferralStatus;
use App\Models\Booking;
use App\Models\Dispute;
use App\Models\EscrowTransaction;
use App\Models\HostReferral;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Deletes an account from the admin panel.
 *
 * Bookings, payments and invoices must be kept (tax and dispute records) and
 * point at the user, so the user row can only disappear when there are none:
 *  - no history: the account and everything hanging off it is removed for good;
 *  - with history: personal details are erased and the account is closed, so
 *    the person can no longer sign in, but the records stay intact.
 */
final class DeleteUser
{
    /** Why this account cannot be deleted right now, or null if it can. */
    public function blocker(User $user, User $admin): ?string
    {
        if ($user->is($admin)) {
            return 'You cannot delete your own account.';
        }
        if ($user->isAdmin()) {
            return 'This is an admin account. Remove its admin access first.';
        }

        $live = [BookingStatus::PendingPayment, BookingStatus::Requested, BookingStatus::Confirmed, BookingStatus::CheckedIn];
        if (Booking::query()->where(fn ($q) => $q->where('customer_id', $user->id)->orWhere('host_id', $user->id))
            ->whereIn('status', $live)->exists()) {
            return 'They have a booking that is not finished. Cancel or complete it first.';
        }

        $moneyInFlight = [EscrowStatus::AwaitingPayment, EscrowStatus::Authorized, EscrowStatus::HeldInEscrow,
            EscrowStatus::Disputed, EscrowStatus::PayoutProcessing];
        if (EscrowTransaction::query()->where(fn ($q) => $q->where('customer_id', $user->id)->orWhere('host_id', $user->id))
            ->whereIn('status', $moneyInFlight)->exists()) {
            return 'Money for one of their bookings has not been paid out or refunded yet.';
        }

        if ($user->rewardEntries()->whereNull('paid_at')->exists()
            || $user->hostReferrals()->where('status', ReferralStatus::Qualified)->exists()) {
            return 'They have a referral reward that has not been approved or paid yet.';
        }

        if (Dispute::query()->where('raised_by', $user->id)
            ->whereIn('status', [DisputeStatus::Open, DisputeStatus::UnderReview])->exists()) {
            return 'They have an open dispute. Resolve it first.';
        }

        return null;
    }

    public function hasHistory(User $user): bool
    {
        return Booking::query()->where('customer_id', $user->id)->orWhere('host_id', $user->id)->exists()
            || EscrowTransaction::query()->where('customer_id', $user->id)->orWhere('host_id', $user->id)->exists()
            || Invoice::query()->where('user_id', $user->id)->exists()
            || Dispute::query()->where('raised_by', $user->id)->exists()
            || HostReferral::query()->where('referrer_id', $user->id)->orWhere('referred_host_id', $user->id)->exists()
            || $user->listings()->withTrashed()->exists();
    }

    /** @return 'removed'|'erased' */
    public function delete(User $user): string
    {
        $avatar = $user->avatar_path;

        if (! $this->hasHistory($user)) {
            $files = $user->verificationDocuments()->pluck('path')->all();
            DB::transaction(fn () => $user->forceDelete()); // the database removes profile, logins, KYC rows, wishlist…
            Storage::disk('local')->delete($files); // where KYC documents are kept
            if ($avatar) {
                Storage::disk('public')->delete($avatar);
            }

            return 'removed';
        }

        DB::transaction(function () use ($user) {
            $user->listings()->whereIn('status', [ListingStatus::Approved, ListingStatus::PendingApproval, ListingStatus::Draft])
                ->update(['status' => ListingStatus::Archived]);
            $user->tokens()->delete();
            $user->deviceTokens()->delete();
            $user->socialAccounts()->delete();
            $user->wishlists()->delete();
            $user->partnerProfile()->delete();

            $user->forceFill([
                'name' => 'Deleted user',
                'email' => 'deleted-'.$user->id.'@users.urbanbnb.invalid',
                'phone' => null,
                'is_phone_verified' => false,
                'avatar_path' => null,
                'password' => Hash::make(Str::random(40)),
                'date_of_birth' => null,
                'emergency_contact_name' => null,
                'emergency_contact_phone' => null,
                'is_active' => false,
                'deactivated_at' => now(),
            ])->save();

            $user->delete(); // soft delete: hidden everywhere, records kept
        });

        if ($avatar) {
            Storage::disk('public')->delete($avatar);
        }

        return 'erased';
    }
}
