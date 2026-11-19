@extends('layouts.app')
@section('title', 'Sign in')

@section('content')
@include('partials.hero-landscape', ['heading' => 'Welcome back', 'subheading' => 'Your trips, payments and payouts in one place.'])

<div class="mx-auto max-w-sm">

    <form method="POST" action="{{ route('login') }}" class="glass mt-7 space-y-4 rounded-xl p-6">
        @csrf
        <label>
            <span class="label">Email</span>
            <input type="email" name="email" required autofocus value="{{ old('email') }}" class="field">
        </label>
        <label>
            <span class="label">Password</span>
            <input type="password" name="password" required class="field">
        </label>
        <label class="flex items-center gap-2 text-sm text-body">
            <input type="checkbox" name="remember" value="1" class="rounded border-line text-brand focus:ring-brand">
            Keep me signed in
        </label>
        <button class="btn btn-primary w-full">Sign in</button>
        <p class="text-center text-sm">
            <a href="{{ route('password.request') }}" class="link-quiet">Forgotten your password?</a>
        </p>
    </form>

    @include('partials.social-auth')

    <p class="mt-5 text-sm text-muted">
        No account yet? <a href="{{ route('register') }}" class="font-medium text-brand-deep hover:underline">Create one</a>
    </p>
</div>
@endsection
