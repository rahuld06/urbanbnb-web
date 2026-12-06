@extends('layouts.app')
@section('title', 'Your account')

@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="text-[26px] font-bold text-ink">Your account</h1>
    <p class="mt-2 text-[15px]">{{ $user->email }}</p>

    {{-- Personal details --}}
    <section class="card mt-7 p-6">
        <h2 class="text-lg font-bold text-ink">Personal details</h2>

        <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-5 space-y-4">
            @csrf @method('PATCH')

            <div class="flex items-center gap-4">
                @if ($user->avatarUrl())
                    <img src="{{ $user->avatarUrl() }}" alt="" class="h-16 w-16 rounded-full object-cover">
                @else
                    <span class="grid h-16 w-16 place-items-center rounded-full bg-brand-wash text-xl font-bold text-brand-on">
                        {{ $user->initials() }}
                    </span>
                @endif
                <label class="flex-1">
                    <span class="label mb-1">Profile photo</span>
                    <input type="file" name="avatar" accept="image/*" class="field py-2 text-sm">
                </label>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="label mb-1">Full name</span>
                    <input name="name" required value="{{ old('name', $user->name) }}" class="field">
                </label>
                <label class="block">
                    <span class="label mb-1">Email</span>
                    <input type="email" name="email" required value="{{ old('email', $user->email) }}" class="field">
                </label>
                <label class="block">
                    <span class="label mb-1">Phone</span>
                    <input id="phone" name="phone" value="{{ old('phone', $user->phone) }}" placeholder="+919876543210" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Date of birth</span>
                    <input type="date" name="date_of_birth" class="field num"
                           value="{{ old('date_of_birth', $user->date_of_birth?->format('Y-m-d')) }}">
                </label>
                <label class="block">
                    <span class="label mb-1">Country</span>
                    <select name="country" class="field">
                        @foreach (['IN' => 'India', 'GB' => 'United Kingdom', 'US' => 'United States',
                                   'AE' => 'United Arab Emirates', 'SG' => 'Singapore', 'AU' => 'Australia'] as $code => $label)
                            <option value="{{ $code }}" @selected(old('country', $user->country) === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="label mb-1">Language</span>
                    <select name="preferred_language" class="field">
                        <option value="en" @selected(old('preferred_language', $user->preferred_language) === 'en')>English</option>
                        <option value="hi" @selected(old('preferred_language', $user->preferred_language) === 'hi')>हिन्दी</option>
                    </select>
                    <span class="mt-1 block text-xs text-muted">The site is English only for now.</span>
                </label>
            </div>

            <div class="rounded-xl bg-shell p-4">
                <p class="text-sm font-semibold text-ink">Emergency contact</p>
                <p class="mt-0.5 text-xs text-muted">
                    Only ever shown to our support team, and only if something happens during a stay.
                </p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <input name="emergency_contact_name" placeholder="Name" class="field"
                           value="{{ old('emergency_contact_name', $user->emergency_contact_name) }}">
                    <input name="emergency_contact_phone" placeholder="Phone" class="field num"
                           value="{{ old('emergency_contact_phone', $user->emergency_contact_phone) }}">
                </div>
            </div>

            <button class="btn btn-primary">Save details</button>
        </form>
    </section>

    {{-- Security --}}
    <section class="card mt-6 p-6">
        <h2 class="text-lg font-bold text-ink">Password</h2>
        <p class="mt-1 text-sm text-muted">Changing it signs you out everywhere else.</p>

        <form method="POST" action="{{ route('profile.password') }}" class="mt-5 space-y-4">
            @csrf
            <label class="block">
                <span class="label mb-1">Current password</span>
                <input type="password" name="current_password" required autocomplete="current-password" class="field">
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="label mb-1">New password</span>
                    <input type="password" name="password" required autocomplete="new-password" class="field">
                </label>
                <label class="block">
                    <span class="label mb-1">New password again</span>
                    <input type="password" name="password_confirmation" required autocomplete="new-password" class="field">
                </label>
            </div>
            <p class="text-xs text-muted">At least 10 characters, with upper and lower case and a number.</p>
            <button class="btn btn-outline">Change password</button>
        </form>
    </section>

    {{-- Emails --}}
    <section class="card mt-6 p-6">
        <h2 class="text-lg font-bold text-ink">Emails</h2>
        <p class="mt-1 text-sm text-muted">
            Booking confirmations, payment receipts and security notices are always sent. They are your
            record of money moving, so they are not optional.
        </p>

        <form method="POST" action="{{ route('profile.notifications') }}" class="mt-5 space-y-3">
            @csrf
            @foreach ($optionalEmails as $key => $label)
                <label class="flex items-center gap-3 rounded-lg border border-line px-3 py-2.5 text-sm">
                    <input type="checkbox" name="emails[]" value="{{ $key }}" @checked($user->wants($key))
                           class="rounded border-line text-brand focus:ring-brand">
                    {{ $label }}
                </label>
            @endforeach
            <button class="btn btn-outline">Save preferences</button>
        </form>
    </section>

    {{-- Phone alerts --}}
    <section class="card mt-6 p-6">
        <h2 class="text-lg font-bold text-ink">Alerts on your phone</h2>
        <p class="mt-1 text-sm text-muted">
            Push notifications need the UrbanBNB app. Text and WhatsApp go only to a verified phone number, and only
            for bookings, refunds and payouts.
            @if (! $user->is_phone_verified)
                <span class="font-semibold text-ink">Your phone number is not verified yet, so no texts are sent.</span>
            @endif
        </p>
        <form method="POST" action="{{ route('profile.channels') }}" class="mt-5 space-y-3">
            @csrf
            @foreach (['push' => 'Push notifications in the app', 'sms' => 'Text messages (SMS)', 'whatsapp' => 'WhatsApp messages'] as $key => $label)
                <label class="flex items-center gap-3 rounded-lg border border-line px-3 py-2.5 text-sm">
                    <input type="checkbox" name="channels[]" value="{{ $key }}" @checked($user->wantsChannel($key))
                           class="rounded border-line text-brand focus:ring-brand">
                    {{ $label }}
                </label>
            @endforeach
            <button class="btn btn-outline">Save alerts</button>
        </form>
    </section>

    @if ($guestReviews->isNotEmpty())
        <section class="card mt-6 p-6">
            <h2 class="text-lg font-bold text-ink">What hosts said about you</h2>
            <p class="num mt-1 text-sm text-muted">★ {{ number_format((float) $user->guest_rating_avg, 2) }} from {{ $user->guest_rating_count }} {{ \Illuminate\Support\Str::plural('review', $user->guest_rating_count) }}</p>
            @foreach ($guestReviews as $gr)
                <p class="mt-3 text-sm"><span class="num font-semibold">★ {{ $gr->rating }}</span> {{ $gr->comment }}
                    <span class="text-muted">— {{ str($gr->host?->name ?? 'A host')->before(' ') }}</span></p>
            @endforeach
        </section>
    @endif

    {{-- Closing the account --}}
    <section class="card mt-6 border-[#E8C4BF] p-6">
        <h2 class="text-lg font-bold text-ink">Close your account</h2>
        <p class="mt-1 text-sm">
            Your bookings, invoices and payout records stay on file. They are tax documents, and the
            other side of each transaction was someone else's stay. Everything else is closed: you are
            signed out everywhere and any live listings come down.
        </p>

        <form method="POST" action="{{ route('profile.deactivate') }}" class="mt-5 space-y-3"
              onsubmit="return confirm('Close your account? You will need to email us to get it back.')">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block">
                    <span class="label mb-1">Type DEACTIVATE</span>
                    <input name="confirm" required placeholder="DEACTIVATE" class="field">
                </label>
                <label class="block">
                    <span class="label mb-1">Your password</span>
                    <input type="password" name="password" required class="field">
                </label>
            </div>
            <button class="btn btn-danger">Close my account</button>
        </form>
    </section>
</div>
@endsection
