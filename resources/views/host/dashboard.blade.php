@extends('layouts.app')
@section('title', 'Host desk')

@section('content')
<header class="flex flex-wrap items-end gap-x-8 gap-y-4">
    <div>
        <h1 class="font-display text-[2rem] font-extrabold tracking-[-0.03em] text-ink">Host desk</h1>
        <p class="mt-2">Guest money sits with us until {{ \App\Support\PayoutTiming::afterShort() }}, then moves to your bank.</p>
    </div>
    <div class="ml-auto flex flex-wrap gap-2">
        <a href="{{ route('host.requests') }}" class="btn btn-outline">
            Booking requests
            @if ($pendingRequests)
                <span class="num rounded-full bg-vault-wash px-2 py-0.5 text-xs font-bold text-vault">{{ $pendingRequests }}</span>
            @endif
        </a>
        <a href="{{ route('host.listings') }}" class="btn btn-outline">Your places</a>
        <a href="{{ route('host.analytics') }}" class="btn btn-outline">Your numbers</a>
        <a href="{{ route('host.reviews') }}" class="btn btn-outline">Reviews</a>
        <a href="{{ route('host.guest-reviews') }}" class="btn btn-outline">Review guests</a>
        <a href="{{ route('host.calendar.all') }}" class="btn btn-outline">Calendars</a>
        <a href="{{ route('host.calendar') }}" class="btn btn-outline">Calendar sync</a>
        <a href="{{ route('host.referrals') }}" class="btn btn-outline">Refer a host</a>
        <a href="{{ route('host.verification') }}" class="btn btn-outline">Verification</a>
        <a href="{{ route('host.payout-account') }}" class="btn btn-primary">Payout account</a>
    </div>
</header>

@include('host.partials.phone-missing')

<section class="card mt-8 grid gap-px overflow-hidden bg-line sm:grid-cols-2 lg:grid-cols-4">
    <div class="bg-white p-6">
        <p class="text-sm text-muted">In safekeeping</p>
        <p class="num mt-2 font-display text-[1.75rem] font-extrabold text-ink">₹{{ number_format($inEscrow / 100, 2) }}</p>
        <p class="mt-1.5 text-sm text-vault">{{ $upcoming }} {{ Str::plural('stay', $upcoming) }} funded and waiting</p>
    </div>
    <div class="bg-white p-6">
        <p class="text-sm text-muted">Paid to you this year</p>
        <p class="num mt-2 font-display text-[1.75rem] font-extrabold text-ink">₹{{ number_format($releasedYtd / 100, 2) }}</p>
        <p class="mt-1.5 text-sm text-muted">After our commission</p>
    </div>
    <div class="bg-white p-6">
        <p class="text-sm text-muted">Next payout</p>
        <p class="num mt-2 font-display text-[1.75rem] font-extrabold text-ink">
            {{ $next ? '₹'.number_format($next->host_payout_minor / 100, 2) : '—' }}
        </p>
        <p class="num mt-1.5 text-sm text-muted">
            {{ $next?->release_eligible_at?->format('j M, H:i') ?? 'Nothing scheduled' }}
        </p>
    </div>
    <div class="bg-white p-6">
        <p class="text-sm text-muted">Trust score</p>
        <p class="num mt-2 font-display text-[1.75rem] font-extrabold text-ink">{{ number_format((float) $profile->trust_score, 1) }}%</p>
        <p class="mt-1.5 text-sm {{ $profile->is_bank_mandate_verified ? 'text-brand-deep' : 'text-vault' }}">
            {{ $profile->is_bank_mandate_verified ? 'Bank account verified' : 'Bank account not verified yet' }}
        </p>
    </div>
</section>

<h2 class="mt-12 font-display text-xl font-bold text-ink">Payment history</h2>
<div class="card mt-4 overflow-x-auto">
    <table class="min-w-full text-[0.9375rem]">
        <thead>
            <tr class="border-b border-line text-left text-sm text-muted">
                <th class="px-5 py-3 font-medium">Reference</th>
                <th class="px-5 py-3 font-medium">Stay</th>
                <th class="px-5 py-3 font-medium">Pays out</th>
                <th class="px-5 py-3 text-right font-medium">You receive</th>
                <th class="px-5 py-3 font-medium">Status</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-line">
            @forelse ($ledger as $row)
                <tr>
                    <td class="px-5 py-4">
                        <span class="num font-semibold text-ink">{{ $row->reference }}</span>
                        @if ($row->payout_utr)
                            <span class="num mt-0.5 block text-xs text-muted">Bank ref {{ $row->payout_utr }}</span>
                        @endif
                    </td>
                    <td class="px-5 py-4">
                        {{ $row->booking->listing->title }}
                        <span class="mt-0.5 block text-xs text-muted">
                            {{ $row->booking->customer->name }}, {{ $row->booking->nights }} nights
                        </span>
                    </td>
                    <td class="num px-5 py-4">{{ $row->release_eligible_at?->format('j M, H:i') ?? '—' }}</td>
                    <td class="px-5 py-4 text-right">
                        <span class="num font-semibold text-ink">₹{{ number_format($row->host_payout_minor / 100, 2) }}</span>
                        <span class="num mt-0.5 block text-xs text-muted">less ₹{{ number_format($row->platform_commission_minor / 100, 2) }} fee</span>
                    </td>
                    <td class="px-5 py-4">
                        @include('partials.escrow-badge', ['status' => $row->status->value])
                        @php($statement = $row->booking->invoices->firstWhere('type', \App\Enums\InvoiceType::PayoutStatement))
                        @if ($statement)
                            <a href="{{ route('invoices.show', $statement) }}" target="_blank"
                               class="mt-1 block text-xs font-semibold underline">Statement</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-5 py-14 text-center">
                    <p class="font-display font-bold text-ink">No payments yet</p>
                    <p class="mt-1 text-muted">Once a guest books and checks in, each payout appears here with its bank reference.</p>
                </td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@include('partials.support-email', ['audience' => 'host'])
@endsection
