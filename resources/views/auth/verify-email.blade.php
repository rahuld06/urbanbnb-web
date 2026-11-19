@extends('layouts.app')
@section('title', 'Confirm your email')

@section('content')
<div class="mx-auto max-w-md text-center">
    <div class="mx-auto grid h-16 w-16 place-items-center rounded-full bg-brand-wash">
        <svg viewBox="0 0 24 24" class="h-8 w-8 text-brand-deep" fill="currentColor" aria-hidden="true">
            <path d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2Zm0 4-8 5-8-5V6l8 5 8-5v2Z"/>
        </svg>
    </div>

    <h1 class="mt-5 text-[26px] font-bold text-ink">Confirm your email</h1>
    <p class="mt-2 text-[15px]">
        We sent a link to <span class="font-semibold text-ink">{{ auth()->user()->email }}</span>.
        It is how your booking confirmations, check-in codes and refunds reach you.
    </p>

    <form method="POST" action="{{ route('verification.send') }}" class="mt-7">
        @csrf
        <button class="btn btn-primary w-full justify-center">Send it again</button>
    </form>

    <p class="mt-4 text-sm text-muted">
        Wrong address? <a href="{{ route('profile') }}" class="link-quiet">Change it in your account</a>.
    </p>

    <p class="mt-6 text-xs text-muted">
        You can keep browsing without confirming. We will ask again before you book.
    </p>
</div>
@endsection
