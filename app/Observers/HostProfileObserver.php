<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\HostStatus;
use App\Models\HostProfile;
use App\Notifications\HostRegistered;
use App\Services\Notify\AdminNotifier;
use App\Services\Referrals\ReferralRewards;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** A host profile is created by every way of applying to host (website form, quick sign-up, app). */
final class HostProfileObserver implements ShouldHandleEventsAfterCommit
{
    public function created(HostProfile $profile): void
    {
        AdminNotifier::safely(function () use ($profile) {
            $profile->loadMissing('user');
            $profile->user->notify(new HostRegistered($profile, 'host'));
            AdminNotifier::send(new HostRegistered($profile, 'admin'));
        });
    }

    /** KYC approved: the person who referred this host may have earned their reward. */
    public function updated(HostProfile $profile): void
    {
        if ($profile->wasChanged('status') && $profile->status === HostStatus::Approved) {
            AdminNotifier::safely(fn () => app(ReferralRewards::class)->evaluate($profile->user_id));
        }
    }
}
