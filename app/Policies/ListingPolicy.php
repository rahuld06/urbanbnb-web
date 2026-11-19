<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;

class ListingPolicy
{
    public function manage(User $user, Listing $listing): bool
    {
        return $listing->host_id === $user->id;
    }

    /** Approved listings are edited through a re-review flow, not in place. */
    public function update(User $user, Listing $listing): bool
    {
        return $this->manage($user, $listing)
            && in_array($listing->status, [ListingStatus::Draft, ListingStatus::Rejected], true);
    }
}
