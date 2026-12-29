<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Exceptions\EscrowException;
use App\Models\EscrowTransaction;
use App\Notifications\EscrowReleaseFailed;
use App\Services\Escrow\EscrowService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

final class ReleaseEscrowPayout implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 90;          // keep below Supervisor stopwaitsecs and retry_after

    public int $uniqueFor = 3600;      // one pending payout job per escrow

    public function __construct(public readonly EscrowTransaction $escrow)
    {
        $this->onQueue(config('escrow.queue'));
        $this->afterCommit();
    }

    public function uniqueId(): string
    {
        return (string) $this->escrow->id;
    }

    /** @return list<int> seconds */
    public function backoff(): array
    {
        return [60, 300, 900, 3600];
    }

    public function handle(EscrowService $service): void
    {
        try {
            $service->release($this->escrow);
        } catch (EscrowException $e) {
            // Business-rule refusals (frozen, not due, manual review) are not worth retrying.
            if (in_array($e->errorCode, ['ESCROW_FROZEN', 'RELEASE_NOT_DUE', 'MANUAL_REVIEW_REQUIRED', 'ESCROW_INVALID_TRANSITION', 'PAYOUT_COOLDOWN', 'PAYOUT_DESTINATION_MISSING'], true)) {
                Log::channel('escrow')->notice('escrow.release_skipped', [
                    'escrow' => $this->escrow->reference, 'reason' => $e->errorCode,
                ]);
                $this->delete();

                return;
            }
            throw $e; // PAYOUT_INIT_FAILED (network, low balance…): retry with backoff
        }
    }

    public function failed(Throwable $e): void
    {
        Log::channel('escrow')->error('escrow.release_failed_permanently', [
            'escrow' => $this->escrow->reference, 'error' => $e->getMessage(),
        ]);

        if ($to = \App\Support\Settings::text('alert_email')) {
            Notification::route('mail', $to)->notify(new EscrowReleaseFailed($this->escrow, $e->getMessage()));
        }
    }
}
