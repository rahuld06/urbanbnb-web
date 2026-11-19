@extends('layouts.app')
@section('title', 'Choose a new password')

@section('content')
<div class="mx-auto max-w-md">
    <h1 class="text-[26px] font-bold text-ink">Choose a new password</h1>
    <p class="mt-2 text-[15px]">
        Setting a new password signs you out of the app on every device, which is what you want
        if someone else had access.
    </p>

    <form method="POST" action="{{ route('password.update') }}" class="glass mt-7 space-y-4 rounded-xl p-6">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <label class="block">
            <span class="label mb-1">Email</span>
            <input type="email" name="email" required value="{{ old('email', $email) }}" class="field">
        </label>
        <label class="block">
            <span class="label mb-1">New password</span>
            <input type="password" name="password" required class="field">
            <span class="mt-1 block text-xs text-muted">
                At least 10 characters, with upper and lower case and a number.
            </span>
        </label>
        <label class="block">
            <span class="label mb-1">New password again</span>
            <input type="password" name="password_confirmation" required class="field">
        </label>

        <button class="btn btn-primary w-full">Change password</button>
    </form>
</div>
@endsection
