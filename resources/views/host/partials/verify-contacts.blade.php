{{-- Shown before KYC while the host's mobile number or email is not verified. Needs $user. --}}
@php
    $missing = $user->contactsMissing();
    $needsPhone = in_array('verified mobile number', $missing, true);
    $needsEmail = in_array('verified email', $missing, true);
    $hasRealEmail = ! str_ends_with((string) $user->email, '@users.urbanbnb.invalid');
@endphp

@if ($missing)
    <section class="card mt-6 border-2 border-brand p-6">
        <h2 class="font-bold text-ink">First, verify your {{ $needsPhone && $needsEmail ? 'mobile number and email' : ($needsPhone ? 'mobile number' : 'email') }}</h2>
        <p class="mt-1 text-sm text-muted">
            Every host needs both a verified mobile number and a verified email, so guests and our team can always reach you
            and nobody else can use your account. This takes a minute.
        </p>

        <ul class="mt-3 space-y-1 text-sm">
            <li>{{ $needsPhone ? '○' : '✓' }} Mobile number {{ ! $needsPhone ? '· '.$user->phone : '' }}</li>
            <li>{{ $needsEmail ? '○' : '✓' }} Email {{ ! $needsEmail ? '· '.$user->email : '' }}</li>
        </ul>

        @include('partials.social-auth', [
            'mode' => 'link',
            'showGoogle' => $needsEmail,
            'showPhone' => $needsPhone,
            'prefillPhone' => $user->phone,
        ])

        @if ($needsEmail && $hasRealEmail)
            <form method="POST" action="{{ route('verification.send') }}" class="mt-3">
                @csrf
                <button class="text-sm font-semibold underline">Not Gmail? Email a verification link to {{ $user->email }}</button>
            </form>
        @endif
    </section>
@endif
