@extends('layouts.app')
@section('title', 'Reset your password')

@section('content')
<div class="mx-auto max-w-md">
    <h1 class="text-[26px] font-bold text-ink">Forgotten your password?</h1>
    <p class="mt-2 text-[15px]">
        Tell us the address you signed up with and we will send you a link to set a new one.
    </p>

    <form method="POST" action="{{ route('password.email') }}" class="glass mt-7 space-y-4 rounded-xl p-6">
        @csrf
        <label class="block">
            <span class="label mb-1">Email</span>
            <input type="email" name="email" required autofocus value="{{ old('email') }}" class="field">
        </label>
        <button class="btn btn-primary w-full">Send the link</button>
    </form>

    <p class="mt-5 text-sm text-muted">
        Remembered it? <a href="{{ route('login') }}" class="link-quiet">Sign in</a>
    </p>
</div>
@endsection
