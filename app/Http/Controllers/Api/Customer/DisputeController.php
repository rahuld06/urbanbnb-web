<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Customer;

use App\Enums\BookingStatus;
use App\Enums\EscrowStatus;
use App\Exceptions\EscrowException;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Dispute;
use App\Services\Escrow\EscrowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DisputeController extends Controller
{
    /** Guest raises an issue inside the 24h window. Funds freeze immediately. */
    public function store(Request $request, Booking $booking, EscrowService $escrow): JsonResponse
    {
        $this->authorize('viewAsCustomer', $booking);

        $data = $request->validate([
            'reason_code' => ['required', 'in:not_as_described,no_access,safety,cleanliness,other'],
            'description' => ['required', 'string', 'max:3000'],
            'evidence' => ['sometimes', 'array', 'max:10'],
            'evidence.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
        ]);

        $tx = $booking->escrowTransaction;

        if (! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::CheckedIn], true)
            || $tx->release_eligible_at?->isPast()) {
            throw new EscrowException('The dispute window for this stay has closed.', 'DISPUTE_WINDOW_CLOSED', 409);
        }

        // Check the money can actually be frozen BEFORE writing a dispute row,
        // so a failed freeze cannot leave an open case that blocks payouts.
        if (! $tx->status->canTransitionTo(EscrowStatus::Disputed) && $tx->status !== EscrowStatus::Disputed) {
            throw new EscrowException(
                'This payment is already being paid out and can no longer be held. Contact support.',
                'PAYOUT_IN_FLIGHT',
                409,
            );
        }

        $paths = collect($request->file('evidence', []))
            ->map(fn ($f) => $f->store("disputes/{$booking->reference}", 'local')) // non-public disk
            ->all();

        $dispute = DB::transaction(function () use ($request, $booking, $tx, $data, $paths) {
            return Dispute::query()->forceCreate([
                'reference' => 'DSP-'.Str::upper(Str::random(8)),
                'booking_id' => $booking->id,
                'escrow_transaction_id' => $tx->id,
                'raised_by' => $request->user()->id,
                'source' => 'guest',
                'reason_code' => $data['reason_code'],
                'description' => $data['description'],
                'evidence' => $paths,
            ]);
        });

        if ($tx->status !== EscrowStatus::Disputed) {
            $escrow->freeze($tx, "Guest dispute {$dispute->reference}", $request->user());
        }

        return response()->json(['reference' => $dispute->reference, 'status' => $dispute->status->value], 201);
    }
}
