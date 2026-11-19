<?php

use App\Jobs\ReleaseEscrowPayout;
use Illuminate\Support\Facades\Queue;

/*
 * Assumes factories for Booking and EscrowTransaction (not included).
 * Shows the contract the scheduled command must honour.
 */
it('dispatches payouts only for unfrozen escrows past arrival + 24h', function () {
    Queue::fake();

    $due = escrowFactory(heldHoursAgo: 25);
    $notYet = escrowFactory(heldHoursAgo: 23);
    $frozen = escrowFactory(heldHoursAgo: 30, frozen: true);

    $this->artisan('escrow:release-due')->assertSuccessful();

    Queue::assertPushed(ReleaseEscrowPayout::class, fn ($job) => $job->escrow->is($due));
    Queue::assertNotPushed(ReleaseEscrowPayout::class, fn ($job) => $job->escrow->is($notYet));
    Queue::assertNotPushed(ReleaseEscrowPayout::class, fn ($job) => $job->escrow->is($frozen));
})->todo('wire up factories');
