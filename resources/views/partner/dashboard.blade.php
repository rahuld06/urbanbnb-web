@extends('layouts.app')
@section('title', 'Partner dashboard')

@section('content')
@php
    $status = $user->partner_status;
    $paid = collect($summary['referrals'])->where('status', 'rewarded');
    $tab = 'border-b-2 px-1 pb-3 text-sm font-bold';
@endphp
<div class="mx-auto max-w-3xl" x-data="{ tab: 'refer' }">
    <div class="flex flex-wrap items-center gap-3">
        <h1 class="font-display text-[2rem] font-extrabold tracking-[-0.03em] text-ink">Partner dashboard</h1>
        <span class="rounded-full px-3 py-1 text-xs font-bold {{ $status->value === 'approved' ? 'bg-brand-wash text-brand-on' : 'bg-vault-wash text-vault' }}">{{ $status->label() }}</span>
    </div>
    <p class="mt-2">{{ $user->name }} · {{ $user->service_area }}</p>

    <div class="mt-6 flex gap-6 border-b border-line" role="tablist">
        <button type="button" role="tab" class="{{ $tab }}" @click="tab = 'refer'" :aria-selected="tab === 'refer'"
                :class="tab === 'refer' ? 'border-brand text-ink' : 'border-transparent text-muted'">Refer &amp; Earn</button>
        <button type="button" role="tab" class="{{ $tab }}" @click="tab = 'payouts'" :aria-selected="tab === 'payouts'"
                :class="tab === 'payouts' ? 'border-brand text-ink' : 'border-transparent text-muted'">Earnings &amp; Payouts</button>
    </div>

    <div x-show="tab === 'refer'">
        @if ($status->value === 'pending')
            <div class="mt-7 rounded-xl bg-vault-wash px-5 py-4 text-sm text-vault">
                <p class="font-semibold">We are checking your details</p>
                <p class="mt-1">Your referral code appears here as soon as you are approved. We email you then.</p>
            </div>
        @elseif ($status->value === 'suspended')
            <div class="mt-7 rounded-xl border border-[#F0D2CE] bg-[#FDF3F1] px-5 py-4 text-sm text-[#9F2C1E]">
                <p class="font-semibold">Your partner account is suspended</p>
                <p class="mt-1">Your code does not work for now. Write to us and we will look into it with you.</p>
            </div>
        @else
            <p class="mt-6">Earn ₹{{ number_format($summary['reward_inr']) }} for each host you bring in, once we have verified them, approved their first listing and confirmed the reward.</p>
        @endif

        @include('partials.refer-and-earn')
    </div>

    <div x-show="tab === 'payouts'" x-cloak>
        <section class="mt-7 grid gap-4 sm:grid-cols-3">
            @foreach ([['Total earned', $summary['total_earned_inr']], ['Paid to you', $summary['paid_inr']], ['Waiting to be paid', $summary['balance_inr']]] as [$label, $value])
                <div class="card p-5">
                    <p class="text-sm text-muted">{{ $label }}</p>
                    <p class="num mt-1 text-2xl font-extrabold text-ink">₹{{ number_format($value, 2) }}</p>
                </div>
            @endforeach
        </section>
        <p class="num mt-5 text-sm">We pay to: <span class="font-semibold text-ink">{{ $payoutLabel ?? 'no account on file yet. Write to us to add one' }}</span></p>

        <div class="card mt-5 divide-y divide-line">
            @forelse ($paid as $row)
                <div class="flex flex-wrap items-center gap-4 px-5 py-4">
                    <p class="flex-1 font-semibold text-ink">{{ $row['host'] }}</p>
                    <span class="num font-semibold text-ink">₹{{ number_format($row['reward_inr'], 2) }}</span>
                    <span class="num text-sm text-muted">
                        {{ $row['paid_at'] ? 'Paid '.\Illuminate\Support\Carbon::parse($row['paid_at'])->timezone('Asia/Kolkata')->format('j M Y').' · '.$row['payout_reference'] : 'Waiting to be paid' }}
                    </span>
                </div>
            @empty
                <p class="px-5 py-10 text-center text-muted">No earnings yet. Each reward appears here with its bank reference.</p>
            @endforelse
        </div>
    </div>

    @include('partials.support-email', ['audience' => 'host'])
</div>
@endsection
