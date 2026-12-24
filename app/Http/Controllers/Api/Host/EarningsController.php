<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Host;

use App\Enums\EscrowStatus;
use App\Http\Controllers\Controller;
use App\Models\EscrowTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Feeds the "Escrow Treasury & Settlements" stat cards and ledger table. */
class EarningsController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $base = EscrowTransaction::query()->where('host_id', $request->user()->id);

        $held = (clone $base)->whereIn('status', [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed, EscrowStatus::PayoutProcessing]);
        $next = (clone $base)->where('status', EscrowStatus::HeldInEscrow)
            ->whereNotNull('release_eligible_at')->orderBy('release_eligible_at')->first();

        $profile = $request->user()->hostProfile;

        return response()->json([
            'currency' => 'INR',
            'payout_account' => $profile->razorpayx_fund_account_id
                ? \App\Services\Payments\Payouts\RazorpayXPayoutGateway::label($profile) : null,
            'withdrawable_minor' => 0, // payouts are automatic; nothing accumulates host-side
            'funds_in_escrow_minor' => (int) $held->sum('host_payout_minor'),
            'upcoming_stays' => $held->count(),
            'released_ytd_minor' => (int) (clone $base)->where('status', EscrowStatus::ReleasedToHost)
                ->where('released_at', '>=', now()->startOfYear())->sum('host_payout_minor'),
            'next_disbursement' => $next ? [
                'amount_minor' => $next->host_payout_minor,
                'eligible_at' => $next->release_eligible_at->toIso8601String(),
            ] : null,
            'trust_score' => (float) $profile->trust_score,
            // Same words the web and emails use, following the admin release setting.
            'payout_timing' => \App\Support\PayoutTiming::afterShort(),
        ]);
    }

    public function ledger(Request $request): JsonResponse
    {
        $page = EscrowTransaction::query()
            ->where('host_id', $request->user()->id)
            ->with(['booking:id,reference,listing_id,customer_id,nights,check_in_date', 'booking.listing:id,title', 'booking.customer:id,name'])
            ->latest('id')
            ->cursorPaginate(25);

        return response()->json($page->through(fn (EscrowTransaction $t) => [
            'reference' => $t->reference,
            'status' => $t->status->value,
            'listing_title' => $t->booking->listing->title,
            'guest_name' => $t->booking->customer->name,
            'nights' => $t->booking->nights,
            'release_eligible_at' => $t->release_eligible_at?->toIso8601String(),
            'released_at' => $t->released_at?->toIso8601String(),
            'net_amount_minor' => $t->host_payout_minor,
            'commission_minor' => $t->platform_commission_minor,
            'payout_mode' => $t->payout_mode,                 // IMPS / NEFT / UPI
            'payout_utr' => $t->payout_utr,                   // "Receipt: UTR-993041"
            'payout_destination' => $t->payout_destination_label, // "HDFC ****4401"

        ]));
    }
}
