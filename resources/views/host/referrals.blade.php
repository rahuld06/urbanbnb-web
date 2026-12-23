@extends('layouts.app')
@section('title', 'Refer a host')

@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="font-display text-[2rem] font-extrabold tracking-[-0.03em] text-ink">Refer a host</h1>
    <p class="mt-2">Earn ₹{{ number_format($summary['reward_inr']) }} for each host you bring in, once we have verified them, approved their first listing and confirmed the reward.</p>

    @include('partials.refer-and-earn')

    @if ($summary['balance_inr'] > 0)
        <p class="num mt-5 text-sm">₹{{ number_format($summary['balance_inr'], 2) }} is in your reward balance. We pay it to your <a href="{{ route('host.payout-account') }}" class="link-quiet">payout account</a>.</p>
    @endif
    @include('partials.support-email', ['audience' => 'host'])
</div>
@endsection
