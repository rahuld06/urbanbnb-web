@extends('layouts.app')
@section('title', 'Become an UrbanBNB Freelancer Partner and Earn')
@section('description', 'Bring homestays to UrbanBNB as a freelancer partner and earn.')

@section('content')
<div class="mx-auto max-w-lg">
    <h1 class="font-display text-[2rem] font-extrabold leading-tight tracking-[-0.03em] text-ink">Bring homestays to UrbanBNB and earn</h1>
    <p class="mt-3">Join as a freelancer partner. You earn ₹{{ number_format($reward) }} for every host who signs up with your code, once we have verified them, approved their first listing and confirmed the reward.</p>

    @if ($user?->isHost())
        <div class="card mt-7 p-6">
            <p class="font-bold text-ink">You already host with us</p>
            <p class="mt-1 text-sm">Hosts have their own referral code and rewards.</p>
            <a href="{{ route('host.referrals') }}" class="btn btn-primary mt-4">Refer a host</a>
        </div>
    @elseif ($user?->isAdmin())
        <p class="card mt-7 p-6 text-sm">Admin accounts cannot be partners. Add partners from the admin panel.</p>
    @elseif (! $phoneVerified)
        <div class="card mt-7 p-6">
            <h2 class="font-bold text-ink">First, verify your mobile number</h2>
            <p class="mt-1 text-sm">We send a code by SMS. Already have an account with this number? This signs you in to it.</p>
            <div class="mt-4">
                @include('partials.social-auth', ['showGoogle' => false, 'mode' => $user ? 'link' : 'signin', 'prefillPhone' => $user?->phone])
            </div>
            @if (blank(config('firebase.web.api_key')) || blank(config('firebase.project_id')))
                <p class="mt-3 text-sm text-muted">SMS codes are not available right now. Write to us and we will set up your account.</p>
            @endif
        </div>
    @else
        <form method="POST" action="{{ route('partner.register') }}" class="card mt-7 space-y-4 p-6"
              x-data="{ method: @js(old('payout_method', 'bank_account')) }">
            @csrf
            @error('phone')<p class="rounded-xl bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]">{{ $message }}</p>@enderror
            <p class="num text-sm">Mobile number: <span class="font-semibold text-ink">{{ $user->phone }}</span> · verified</p>
            @foreach ([
                ['name', 'Full name', $user->name === 'Guest' ? '' : $user->name, 'name'],
                ['email', 'Email', $user->needsEmail() ? '' : $user->email, 'email'],
                ['service_area', 'City or area you work in', '', 'address-level2'],
                ['pan', 'PAN', '', 'off'],
            ] as [$name, $label, $default, $auto])
                <label class="block">
                    <span class="label">{{ $label }}</span>
                    <input name="{{ $name }}" type="{{ $name === 'email' ? 'email' : 'text' }}" required autocomplete="{{ $auto }}"
                           value="{{ old($name, $default) }}" class="field {{ $name === 'pan' ? 'uppercase' : '' }}">
                    @error($name)<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
            @endforeach

            <label class="block">
                <span class="label">Pay me by</span>
                <select name="payout_method" x-model="method" class="field">
                    <option value="bank_account">Bank transfer</option>
                    <option value="vpa">UPI</option>
                </select>
            </label>
            @foreach ([
                ['account_holder', 'Name on the account', null],
                ['account_number', 'Account number', 'bank_account'],
                ['account_number_confirmation', 'Account number again', 'bank_account'],
                ['ifsc', 'IFSC', 'bank_account'],
                ['vpa', 'UPI ID', 'vpa'],
            ] as [$name, $label, $for])
                <label class="block" @if ($for) x-show="method === '{{ $for }}'" @endif>
                    <span class="label">{{ $label }}</span>
                    <input name="{{ $name }}" autocomplete="off" @if ($for) :disabled="method !== '{{ $for }}'" :required="method === '{{ $for }}'" @else required @endif
                           value="{{ str_starts_with($name, 'account_number') ? '' : old($name) }}" class="field num">
                    @error($name)<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
            @endforeach

            <button class="btn btn-primary w-full">Send for review</button>
        </form>
    @endif

    @include('partials.support-email', ['audience' => 'host'])
</div>
@endsection
