<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Enums\BookingStatus;
use App\Enums\EscrowStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\EscrowTransaction;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HostDashboardController extends Controller
{
    /** "Escrow Treasury & Settlements" */
    public function index(Request $request): View
    {
        $host = $request->user();
        $base = EscrowTransaction::query()->where('host_id', $host->id);

        $next = (clone $base)->where('status', EscrowStatus::HeldInEscrow)
            ->whereNotNull('release_eligible_at')->orderBy('release_eligible_at')->first();

        return view('host.dashboard', [
            'profile' => $host->hostProfile,
            'inEscrow' => (int) (clone $base)->whereIn('status', [EscrowStatus::HeldInEscrow, EscrowStatus::Disputed, EscrowStatus::PayoutProcessing])->sum('host_payout_minor'),
            'upcoming' => (clone $base)->whereIn('status', [EscrowStatus::HeldInEscrow, EscrowStatus::PayoutProcessing])->count(),
            'releasedYtd' => (int) (clone $base)->where('status', EscrowStatus::ReleasedToHost)
                ->where('released_at', '>=', now()->startOfYear())->sum('host_payout_minor'),
            'next' => $next,
            'pendingRequests' => $host->hostedBookings()->where('status', BookingStatus::Requested)->count(),
            'ledger' => (clone $base)->with(['booking.listing', 'booking.customer', 'booking.invoices'])->latest('id')->limit(10)->get(),
        ]);
    }

    /** Status page for hosts who are not approved yet. */
    public function pending(Request $request): View|RedirectResponse
    {
        $profile = $request->user()->hostProfile;

        if ($profile === null) {
            return redirect()->route('host.apply.form');
        }
        if ($profile->status->value === 'approved') {
            return redirect()->route('host.dashboard');
        }

        return view('host.pending', ['profile' => $profile]);
    }

    public function showApply(Request $request): View|RedirectResponse
    {
        return $request->user()->hostProfile
            ? redirect()->route('host.pending')
            : view('host.apply');
    }

    /** Customer applies to host: role becomes host, profile starts as pending review. */
    public function apply(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hostProfile !== null) {
            return redirect()->route('host.pending');
        }

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120', new \App\Rules\NoContactDetails],
            'bio' => ['nullable', 'string', 'max:2000', new \App\Rules\NoContactDetails],
            'gstin' => ['nullable', 'string', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', 'unique:host_profiles,gstin'],
        ]);

        DB::transaction(function () use ($user, $data) {
            $user->hostProfile()->create($data);
            $user->forceFill(['role' => UserRole::Host])->save();
        });

        return redirect()->route('host.pending')
            ->with('status', 'Application received. Add your payout account while we verify your details.');
    }
}
