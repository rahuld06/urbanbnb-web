<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Services\Notify\AdminNotifier;
use App\Services\Referrals\ReferralRewards;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

/** A listing went live: whoever referred this host may have earned their reward. */
final class ListingObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(Listing $listing): void
    {
        if ($listing->status === ListingStatus::Approved && ($listing->wasChanged('status') || $listing->wasRecentlyCreated)) {
            AdminNotifier::safely(fn () => app(ReferralRewards::class)->evaluate($listing->host_id));
        }
    }
}
