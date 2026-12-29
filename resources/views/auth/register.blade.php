@extends('layouts.app')
@section('title', 'Create your account')

@section('content')
@include('partials.hero-landscape', ['heading' => 'Create your account', 'subheading' => 'Book somewhere worth coming back to, with your money held until after your stay.'])

<div class="mx-auto max-w-sm">

    <p class="mt-2">Book a stay today, or list your own place later.</p>

    <form method="POST" action="{{ route('register') }}" class="glass mt-7 space-y-4 rounded-xl p-6">
        @csrf
        <label>
            <span class="label">Full name</span>
            <input name="name" required value="{{ old('name') }}" class="field">
        </label>
        <label>
            <span class="label">Email</span>
            <input type="email" name="email" required value="{{ old('email') }}" class="field">
        </label>
        <label>
            <span class="label">Phone, with country code (optional)</span>
            <input name="phone" value="{{ old('phone') }}" placeholder="+919876543210" class="field num">
        </label>
        <label>
            <span class="label">Password</span>
            <input type="password" name="password" required class="field">
            <span class="mt-1 block text-xs text-muted">At least 10 characters, with upper and lower case and a number.</span>
        </label>
        <label>
            <span class="label">Confirm password</span>
            <input type="password" name="password_confirmation" required class="field">
        </label>
        <button class="btn btn-primary w-full">Create account</button>
    </form>

    @include('partials.social-auth')
</div>
@endsection
