@extends('layouts.app')
@section('title', 'Host with us')

@section('content')
<div class="mx-auto max-w-lg">
    <h1 class="font-display text-[2rem] font-extrabold tracking-[-0.03em] text-ink">Host with us</h1>
    <p class="mt-2 max-w-[54ch]">
        Guests pay before they arrive and we hold the money, so a booking is funded before anyone walks through
        your door. We pay you {{ \App\Support\PayoutTiming::afterShort() }}.
    </p>

    <form method="POST" action="{{ route('host.apply') }}" class="card mt-7 space-y-4 p-6">
        @csrf
        <label>
            <span class="label">Name guests will see</span>
            <input name="display_name" required value="{{ old('display_name') }}" class="field">
        </label>
        <label>
            <span class="label">A few lines about you</span>
            <textarea name="bio" rows="3" class="field">{{ old('bio') }}</textarea>
        </label>
        <label>
            <span class="label">GSTIN (only if you have one)</span>
            <input name="gstin" value="{{ old('gstin') }}" class="field num uppercase">
        </label>
        <button class="btn btn-primary w-full">Send application</button>
    </form>
</div>
@endsection
