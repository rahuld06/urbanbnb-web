@extends('layouts.app')
@section('title', 'Host onboarding application')

@php
    $steps = ['About you', 'Your property', 'Listing & photos', 'Verification', 'Payouts', 'Agreement'];
    $initial = [
        'first_name' => old('first_name', \Illuminate\Support\Str::before((string) $user->name, ' ')),
        'last_name' => old('last_name', \Illuminate\Support\Str::contains((string) $user->name, ' ') ? \Illuminate\Support\Str::after((string) $user->name, ' ') : ''),
        'phone' => old('phone', preg_replace('/^\+91/', '', (string) $user->phone)),
        'residence_city' => old('residence_city', ''), 'residence_state' => old('residence_state', ''),
        'host_relationship' => old('host_relationship', ''),
        'property_name' => old('property_name', ''), 'property_type' => old('property_type', ''),
        'property_state' => old('property_state', ''), 'property_state_other' => old('property_state_other', ''),
        'locality' => old('locality', ''), 'address' => old('address', ''), 'pincode' => old('pincode', ''),
        'maps_url' => old('maps_url', ''), 'latitude' => old('latitude', ''), 'longitude' => old('longitude', ''),
        'bedrooms' => old('bedrooms', '1'), 'bathrooms' => old('bathrooms', '1'), 'max_guests' => old('max_guests', '2'),
        'description' => old('description', ''), 'amenities' => old('amenities', []),
        'nightly_rate' => old('nightly_rate', ''), 'check_in_time' => old('check_in_time', '14:00'),
        'check_out_time' => old('check_out_time', '11:00'), 'house_rules' => old('house_rules', ''),
        'legal_name' => old('legal_name', $user->name ?? ''), 'business_type' => old('business_type', 'individual'),
        'pan' => old('pan', ''), 'gstin' => old('gstin', ''),
        'payout_method' => old('payout_method', 'bank_account'), 'account_holder' => old('account_holder', ''),
        'bank_name' => old('bank_name', ''), 'ifsc' => old('ifsc', ''), 'vpa' => old('vpa', ''),
        'agree_accuracy' => (bool) old('agree_accuracy'), 'agree_rules' => (bool) old('agree_rules'),
        'agree_commission' => (bool) old('agree_commission'), 'signature' => old('signature', ''),
    ];
@endphp

@section('content')
<noscript>
    <div class="mx-auto max-w-2xl rounded-xl border border-line bg-shell px-4 py-3 text-sm">
        This application needs JavaScript. Please turn it on, or WhatsApp us at +91 98561 99162 and we will help you list.
    </div>
</noscript>
<div class="mx-auto max-w-2xl" x-data="hostOnboarding(@js($initial), @js($errors->getMessages()))" x-cloak>

    {{-- Heading --}}
    <header>
        <p class="text-xs font-semibold uppercase tracking-[0.14em] text-brand-deep">UrbanBnB for hosts</p>
        <h1 class="mt-1 font-display text-[2rem] font-extrabold leading-tight tracking-[-0.03em] text-ink">
            UrbanBNB Host Onboarding Application
        </h1>
        <p class="mt-2 max-w-[60ch] text-body">
            List your home, room, or homestay for free in minutes. Welcome verified guests who pay upfront, and receive
            payouts {{ $payoutHours }} hours after {{ $payoutAfter }} (only a {{ $commissionPercent }}% commission per completed booking).
        </p>
        <p class="mt-1 text-xs text-muted">A unit of Urban Haul Solutions Private Limited</p>
    </header>

    {{-- Progress --}}
    <nav class="mt-6" aria-label="Application progress">
        <div class="flex items-center justify-between text-xs font-semibold text-muted">
            <span>Step <span x-text="step"></span> of {{ count($steps) }}</span>
            <span x-text="stepNames[step - 1]" class="text-ink"></span>
        </div>
        <div class="mt-2 h-2 overflow-hidden rounded-full bg-shell" role="progressbar" aria-valuemin="1" aria-valuemax="{{ count($steps) }}" :aria-valuenow="step">
            <div class="h-full rounded-full bg-brand transition-all duration-300" :style="`width: ${(step / {{ count($steps) }}) * 100}%`"></div>
        </div>
        <ol class="mt-3 hidden gap-1 sm:grid sm:grid-cols-6">
            @foreach ($steps as $i => $name)
                <li>
                    <button type="button" @click="goTo({{ $i + 1 }})" :disabled="{{ $i + 1 }} > furthest"
                            class="w-full rounded-lg px-1 py-1 text-center text-[11px] font-semibold transition-colors disabled:cursor-default"
                            :class="step === {{ $i + 1 }} ? 'bg-brand-wash text-brand-deep' : ({{ $i + 1 }} <= furthest ? 'text-forest hover:bg-shell' : 'text-muted/60')">
                        {{ $name }}
                    </button>
                </li>
            @endforeach
        </ol>
    </nav>

    <form x-ref="form" method="POST" action="{{ route('host.apply') }}" enctype="multipart/form-data" novalidate
          @submit.prevent="submit" class="card mt-5 p-5 sm:p-7">
        @csrf

        <div x-show="formError" x-text="formError" role="alert"
             class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"></div>

        {{-- ── Step 1: You ─────────────────────────────────────────────── --}}
        <section x-show="step === 1" aria-labelledby="s1">
            <h2 id="s1" class="text-lg font-bold text-ink">Your details</h2>
            <p class="mt-1 text-sm text-muted">So guests and our team know who they are dealing with.</p>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <label>
                    <span class="label">First name <span class="text-red-600">*</span></span>
                    <input name="first_name" x-model.trim="f.first_name" autocomplete="given-name" class="field" :aria-invalid="!!err.first_name">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.first_name"></span>
                </label>
                <label>
                    <span class="label">Last name <span class="text-red-600">*</span></span>
                    <input name="last_name" x-model.trim="f.last_name" autocomplete="family-name" class="field" :aria-invalid="!!err.last_name">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.last_name"></span>
                </label>
                <label class="sm:col-span-2">
                    <span class="label">Phone / WhatsApp number <span class="text-red-600">*</span></span>
                    <div class="flex">
                        <span class="inline-flex items-center rounded-l-xl border border-r-0 border-line bg-shell px-3 text-sm font-semibold text-ink">+91</span>
                        <input name="phone" x-model.trim="f.phone" inputmode="numeric" autocomplete="tel-national" maxlength="14"
                               placeholder="98765 43210" class="field rounded-l-none" :aria-invalid="!!err.phone">
                    </div>
                    <span class="mt-1 block text-xs text-muted">Host support and booking alerts are sent on WhatsApp.</span>
                    <span class="block text-xs text-red-700" x-text="err.phone"></span>
                </label>
                <label class="sm:col-span-2">
                    <span class="label">Email address</span>
                    <input value="{{ $user->email }}" class="field bg-shell" readonly aria-readonly="true">
                    <span class="mt-1 block text-xs text-muted">Your sign-in email. Change it in your profile if needed.</span>
                </label>
                <div class="sm:col-span-2">
                    @include('host.partials.referral-code', ['field' => 'referral_code'])
                    <span class="mt-1 block text-xs text-red-700" x-text="err.referral_code"></span>
                </div>
                <label>
                    <span class="label">City you live in <span class="text-red-600">*</span></span>
                    <input name="residence_city" x-model.trim="f.residence_city" autocomplete="address-level2" class="field" :aria-invalid="!!err.residence_city">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.residence_city"></span>
                </label>
                <label>
                    <span class="label">State <span class="text-red-600">*</span></span>
                    <input name="residence_state" x-model.trim="f.residence_state" autocomplete="address-level1" class="field" :aria-invalid="!!err.residence_state">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.residence_state"></span>
                </label>
            </div>

            <fieldset class="mt-5">
                <legend class="label">Your relationship to the property <span class="text-red-600">*</span></legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-3">
                    @foreach ($relationships as $value => $label)
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-3 text-sm font-semibold transition-colors"
                               :class="f.host_relationship === '{{ $value }}' ? 'border-brand bg-brand-wash text-brand-deep' : 'hover:bg-shell'">
                            <input type="radio" name="host_relationship" value="{{ $value }}" x-model="f.host_relationship" class="accent-[#16C047]">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                <span class="mt-1 block text-xs text-red-700" x-text="err.host_relationship"></span>
            </fieldset>
        </section>

        {{-- ── Step 2: Property ────────────────────────────────────────── --}}
        <section x-show="step === 2" aria-labelledby="s2">
            <h2 id="s2" class="text-lg font-bold text-ink">Property details & location</h2>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <label class="sm:col-span-2">
                    <span class="label">Property name <span class="text-red-600">*</span></span>
                    <input name="property_name" x-model.trim="f.property_name" placeholder="e.g. Pine View Homestay" maxlength="160" class="field" :aria-invalid="!!err.property_name">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.property_name"></span>
                </label>
                <label>
                    <span class="label">Property type <span class="text-red-600">*</span></span>
                    <select name="property_type" x-model="f.property_type" class="field" :aria-invalid="!!err.property_type">
                        <option value="">Choose…</option>
                        @foreach ($propertyTypes as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    <span class="mt-1 block text-xs text-red-700" x-text="err.property_type"></span>
                </label>
                <label>
                    <span class="label">State <span class="text-red-600">*</span></span>
                    <select name="property_state" x-model="f.property_state" class="field" :aria-invalid="!!err.property_state">
                        <option value="">Choose…</option>
                        @foreach ($states as $state)
                            <option value="{{ $state }}">{{ $state }}</option>
                        @endforeach
                    </select>
                    <span class="mt-1 block text-xs text-red-700" x-text="err.property_state"></span>
                </label>
                <label class="sm:col-span-2" x-show="f.property_state === 'Other'">
                    <span class="label">Which state? <span class="text-red-600">*</span></span>
                    <input name="property_state_other" x-model.trim="f.property_state_other" class="field">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.property_state_other"></span>
                </label>
                {{-- Google address search: fills the fields below and drops a pin (only when a Maps key is set). --}}
                <div class="sm:col-span-2" x-show="maps.ready" x-cloak>
                    <span class="label">Find your property on Google Maps</span>
                    <div x-ref="placeSearch" class="mt-1"></div>
                    <span class="mt-1 block text-xs text-muted">Search for the property or its area, pick it, then drag the pin to the exact spot.</span>
                    <div x-ref="pinMap" class="mt-3 h-60 w-full overflow-hidden rounded-xl border border-line bg-shell" role="region" aria-label="Map to set your property's location"></div>
                    <span class="mt-1 block text-xs" :class="f.latitude ? 'text-brand-deep font-semibold' : 'text-muted'"
                          x-text="f.latitude ? 'Pin set ✓ — guests see the area until they book; the exact spot after.' : 'No pin yet.'"></span>
                </div>
                <label class="sm:col-span-2">
                    <span class="label">City / town / locality <span class="text-red-600">*</span></span>
                    <input name="locality" x-model.trim="f.locality" placeholder="e.g. Shillong, Guwahati, Cherrapunji, Kaziranga" class="field" :aria-invalid="!!err.locality">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.locality"></span>
                </label>
                <label class="sm:col-span-2">
                    <span class="label">Full property address <span class="text-red-600">*</span></span>
                    <textarea name="address" x-model.trim="f.address" rows="2" autocomplete="street-address" class="field" :aria-invalid="!!err.address"
                              placeholder="House name or number, road, area"></textarea>
                    <span class="mt-1 block text-xs text-muted">Shared with guests only after they book.</span>
                    <span class="block text-xs text-red-700" x-text="err.address"></span>
                </label>
                <label>
                    <span class="label">PIN code <span class="text-red-600">*</span></span>
                    <input name="pincode" x-model.trim="f.pincode" inputmode="numeric" maxlength="6" autocomplete="postal-code" class="field num" :aria-invalid="!!err.pincode">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.pincode"></span>
                </label>
                <div>
                    <span class="label">Exact location <span class="font-normal text-muted">(optional)</span></span>
                    <button type="button" @click="locate" class="btn btn-outline w-full text-sm" :disabled="locating">
                        <span x-text="locating ? 'Finding you…' : (f.latitude ? 'Location added ✓' : 'Use my current location')"></span>
                    </button>
                    <span class="mt-1 block text-xs text-muted" x-text="locateNote"></span>
                    <input type="hidden" name="latitude" :value="f.latitude">
                    <input type="hidden" name="longitude" :value="f.longitude">
                </div>
                <label class="sm:col-span-2">
                    <span class="label">Google Maps link <span class="font-normal text-muted">(optional)</span></span>
                    <input name="maps_url" x-model.trim="f.maps_url" type="url" inputmode="url" placeholder="https://maps.google.com/…" class="field" :aria-invalid="!!err.maps_url">
                    <span class="mt-1 block text-xs text-muted">Helps guests find you. Open Google Maps, tap your property, then Share → Copy link.</span>
                    <span class="block text-xs text-red-700" x-text="err.maps_url"></span>
                </label>
            </div>

            <h3 class="mt-6 text-sm font-bold text-ink">Capacity</h3>
            <div class="mt-2 grid grid-cols-3 gap-3">
                @foreach (['bedrooms' => ['Bedrooms', 0, 1], 'bathrooms' => ['Bathrooms', 0.5, 0.5], 'max_guests' => ['Max guests', 1, 1]] as $key => [$label, $min, $stepBy])
                    <label>
                        <span class="label">{{ $label }} <span class="text-red-600">*</span></span>
                        <input name="{{ $key }}" type="number" min="{{ $min }}" max="50" step="{{ $stepBy }}" x-model="f.{{ $key }}" inputmode="decimal" class="field num" :aria-invalid="!!err.{{ $key }}">
                        <span class="mt-1 block text-xs text-red-700" x-text="err.{{ $key }}"></span>
                    </label>
                @endforeach
            </div>
        </section>

        {{-- ── Step 3: Listing ─────────────────────────────────────────── --}}
        <section x-show="step === 3" aria-labelledby="s3">
            <h2 id="s3" class="text-lg font-bold text-ink">Listing, pricing & house rules</h2>

            <label class="mt-5 block">
                <span class="label">Property description <span class="text-red-600">*</span></span>
                <textarea name="description" x-model="f.description" rows="5" maxlength="5000" class="field" :aria-invalid="!!err.description"
                          placeholder="Describe what makes your space special for travelers in the Northeast"></textarea>
                <span class="mt-1 flex justify-between text-xs">
                    <span class="text-red-700" x-text="err.description"></span>
                    <span class="text-muted" x-text="`${f.description.trim().length} / 40 characters minimum`"></span>
                </span>
            </label>

            <fieldset class="mt-5">
                <legend class="label">Amenities available</legend>
                <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3">
                    @foreach ($amenities as $value => $label)
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2.5 text-sm transition-colors"
                               :class="f.amenities.includes('{{ $value }}') ? 'border-brand bg-brand-wash text-brand-deep font-semibold' : 'hover:bg-shell'">
                            <input type="checkbox" name="amenities[]" value="{{ $value }}" x-model="f.amenities" class="accent-[#16C047]">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="mt-5 grid gap-4 sm:grid-cols-3">
                <label class="sm:col-span-3">
                    <span class="label">Desired nightly rate <span class="text-red-600">*</span></span>
                    <div class="flex">
                        <span class="inline-flex items-center rounded-l-xl border border-r-0 border-line bg-shell px-3 text-sm font-semibold text-ink">₹</span>
                        <input name="nightly_rate" x-model="f.nightly_rate" type="number" min="100" step="50" inputmode="numeric" placeholder="2500" class="field num rounded-l-none" :aria-invalid="!!err.nightly_rate">
                    </div>
                    <span class="mt-1 block text-xs text-muted">
                        Most stays here are ₹500 – ₹15,000 a night. You keep {{ 100 - (float) $commissionPercent }}% of the booking value after UrbanBNB's {{ $commissionPercent }}% commission<span x-show="Number(f.nightly_rate) > 0" x-text="` — about ₹${keep()} a night`"></span>.
                    </span>
                    <span class="block text-xs text-red-700" x-text="err.nightly_rate"></span>
                </label>
                <label>
                    <span class="label">Check-in from <span class="text-red-600">*</span></span>
                    <input name="check_in_time" type="time" x-model="f.check_in_time" class="field num">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.check_in_time"></span>
                </label>
                <label>
                    <span class="label">Check-out by <span class="text-red-600">*</span></span>
                    <input name="check_out_time" type="time" x-model="f.check_out_time" class="field num">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.check_out_time"></span>
                </label>
            </div>

            <label class="mt-5 block">
                <span class="label">House rules</span>
                <textarea name="house_rules" x-model="f.house_rules" rows="3" maxlength="2000" class="field"
                          placeholder="e.g. No smoking indoors · Quiet hours 10 pm – 7 am · Guests must show a government ID at check-in"></textarea>
            </label>

            {{-- Photos --}}
            <div class="mt-5">
                <span class="label">Property photos <span class="text-red-600">*</span></span>
                <p class="text-xs text-muted">At least {{ $minPhotos }}: bedrooms, bathrooms and the outside. JPG, PNG or WEBP, up to 10.</p>
                <label class="mt-2 flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-line px-4 py-6 text-center hover:bg-shell"
                       :class="err.photos ? 'border-red-300' : ''">
                    <span class="text-sm font-semibold text-forest">Tap to add photos</span>
                    <span class="text-xs text-muted" x-text="photos.length ? `${photos.length} added` : 'From your gallery or camera'"></span>
                    <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple class="sr-only" @change="addPhotos($event)">
                </label>
                <span class="mt-1 block text-xs text-red-700" x-text="err.photos"></span>
                <ul class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5" x-show="photos.length">
                    <template x-for="(p, i) in photos" :key="p.url">
                        <li class="relative aspect-square overflow-hidden rounded-lg bg-shell">
                            <img :src="p.url" :alt="`Photo ${i + 1}`" class="h-full w-full object-cover">
                            <span x-show="i === 0" class="absolute left-1 top-1 rounded bg-white/90 px-1.5 text-[10px] font-bold text-ink">Cover</span>
                            <button type="button" @click="removePhoto(i)" class="absolute right-1 top-1 grid h-7 w-7 place-items-center rounded-full bg-white/90 text-ink shadow" :aria-label="`Remove photo ${i + 1}`">×</button>
                        </li>
                    </template>
                </ul>
            </div>
        </section>

        {{-- ── Step 4: KYC ─────────────────────────────────────────────── --}}
        <section x-show="step === 4" aria-labelledby="s4">
            <h2 id="s4" class="text-lg font-bold text-ink">Identity & property verification</h2>
            <p class="mt-1 rounded-xl bg-forest-wash px-4 py-3 text-sm text-forest">
                Required for UrbanBNB verification before your listing goes live. Files are stored privately and seen only by our verification team.
            </p>

            @foreach ([
                'id_document' => ['Government-issued photo ID', 'Aadhaar card, passport, voter ID or driving licence'],
                'ownership_document' => ['Ownership or authorisation proof', 'Electricity or water bill, property tax receipt, or NOC / lease agreement'],
            ] as $field => [$title, $hint])
                <div class="mt-5">
                    <span class="label">{{ $title }} <span class="text-red-600">*</span></span>
                    <p class="text-xs text-muted">{{ $hint }}. PDF, JPG or PNG, up to 10 MB.</p>
                    <label class="mt-2 flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-line px-4 py-3 hover:bg-shell"
                           :class="err.{{ $field }} ? 'border-red-300' : ''">
                        <span class="min-w-0 truncate text-sm" :class="docs.{{ $field }} ? 'font-semibold text-ink' : 'text-muted'"
                              x-text="docs.{{ $field }} ? docs.{{ $field }}.name : 'No file chosen'"></span>
                        <span class="btn btn-outline shrink-0 px-3 py-1.5 text-sm" x-text="docs.{{ $field }} ? 'Change' : 'Choose file'"></span>
                        <input type="file" name="{{ $field }}" accept="application/pdf,image/jpeg,image/png" class="sr-only" @change="setDoc('{{ $field }}', $event)">
                    </label>
                    <span class="mt-1 block text-xs text-red-700" x-text="err.{{ $field }}"></span>
                </div>
            @endforeach
        </section>

        {{-- ── Step 5: Payouts ─────────────────────────────────────────── --}}
        <section x-show="step === 5" aria-labelledby="s5">
            <h2 id="s5" class="text-lg font-bold text-ink">Automated payout details</h2>
            <p class="mt-1 rounded-xl bg-forest-wash px-4 py-3 text-sm text-forest">
                Payouts are released {{ $payoutHours }} hours after {{ $payoutAfter }}. {{ config('payments.payout_driver') === 'manual' ? 'Our team checks your bank details before your first payout.' : 'We verify the bank account with a ₹1 test credit.' }}
            </p>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <label class="sm:col-span-2">
                    <span class="label">Legal name (as on PAN) <span class="text-red-600">*</span></span>
                    <input name="legal_name" x-model.trim="f.legal_name" autocomplete="name" class="field" :aria-invalid="!!err.legal_name">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.legal_name"></span>
                </label>
                <label>
                    <span class="label">Business type <span class="text-red-600">*</span></span>
                    <select name="business_type" x-model="f.business_type" class="field">
                        <option value="individual">Individual</option>
                        <option value="proprietorship">Sole proprietorship</option>
                    </select>
                    <span class="mt-1 block text-xs text-red-700" x-text="err.business_type"></span>
                </label>
                <label>
                    <span class="label">PAN <span class="text-red-600">*</span></span>
                    <input name="pan" x-model.trim="f.pan" maxlength="10" placeholder="ABCDE1234F" autocomplete="off" class="field num uppercase" :aria-invalid="!!err.pan">
                    <span class="mt-1 block text-xs text-red-700" x-text="err.pan"></span>
                </label>
                <label class="sm:col-span-2">
                    <span class="label">GSTIN <span class="text-xs font-normal text-muted">(only if you are GST-registered)</span></span>
                    <input name="gstin" x-model.trim="f.gstin" maxlength="15" placeholder="17ABCDE1234F1Z5" autocomplete="off" class="field num uppercase" :aria-invalid="!!err.gstin">
                    <span class="mt-1 block text-xs text-muted">With a verified GSTIN you receive the room GST with your payout and file it yourself ({{ \App\Support\Settings::percent('gst_tcs_bps') }}% TCS is deducted). Without one, UrbanBnB pays the room GST for you.</span>
                    <span class="block text-xs text-red-700" x-text="err.gstin"></span>
                </label>
            </div>

            <fieldset class="mt-5" @if ($routeOnly) hidden @endif>
                <legend class="label">Preferred payout method <span class="text-red-600">*</span></legend>
                <div class="mt-2 grid gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-3 text-sm font-semibold"
                           :class="f.payout_method === 'bank_account' ? 'border-brand bg-brand-wash text-brand-deep' : 'hover:bg-shell'">
                        <input type="radio" name="payout_method" value="bank_account" x-model="f.payout_method" class="accent-[#16C047]">
                        Bank account (NEFT / IMPS)
                    </label>
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-3 text-sm font-semibold"
                           :class="f.payout_method === 'vpa' ? 'border-brand bg-brand-wash text-brand-deep' : 'hover:bg-shell'">
                        <input type="radio" name="payout_method" value="vpa" x-model="f.payout_method" class="accent-[#16C047]">
                        UPI ID
                    </label>
                </div>
            </fieldset>

            <div class="mt-5 grid gap-4 sm:grid-cols-2">
                <label class="sm:col-span-2">
                    <span class="label">Account holder name <span class="text-red-600">*</span></span>
                    <input name="account_holder" x-model.trim="f.account_holder" autocomplete="off" class="field" :aria-invalid="!!err.account_holder">
                    <span class="mt-1 block text-xs text-muted">Exactly as the bank or UPI app shows it.</span>
                    <span class="block text-xs text-red-700" x-text="err.account_holder"></span>
                </label>

                <template x-if="f.payout_method === 'bank_account'">
                    <div class="contents">
                        <label class="sm:col-span-2">
                            <span class="label">Bank name <span class="text-red-600">*</span></span>
                            <input name="bank_name" x-model.trim="f.bank_name" placeholder="e.g. State Bank of India" class="field">
                            <span class="mt-1 block text-xs text-red-700" x-text="err.bank_name"></span>
                        </label>
                        <label>
                            <span class="label">Account number <span class="text-red-600">*</span></span>
                            <input name="account_number" x-model.trim="f.account_number" inputmode="numeric" autocomplete="off" class="field num" :aria-invalid="!!err.account_number">
                            <span class="mt-1 block text-xs text-red-700" x-text="err.account_number"></span>
                        </label>
                        <label>
                            <span class="label">Confirm account number <span class="text-red-600">*</span></span>
                            <input name="account_number_confirmation" x-model.trim="f.account_number_confirmation" inputmode="numeric" autocomplete="off"
                                   class="field num" @paste.prevent :aria-invalid="!!err.account_number_confirmation">
                            <span class="mt-1 block text-xs text-red-700" x-text="err.account_number_confirmation"></span>
                        </label>
                        <label class="sm:col-span-2">
                            <span class="label">IFSC code <span class="text-red-600">*</span></span>
                            <input name="ifsc" x-model.trim="f.ifsc" maxlength="11" placeholder="SBIN0001234" autocomplete="off" class="field num uppercase" :aria-invalid="!!err.ifsc">
                            <span class="mt-1 block text-xs text-red-700" x-text="err.ifsc"></span>
                        </label>
                    </div>
                </template>

                <template x-if="f.payout_method === 'vpa'">
                    <label class="sm:col-span-2">
                        <span class="label">UPI ID <span class="text-red-600">*</span></span>
                        <input name="vpa" x-model.trim="f.vpa" placeholder="name@okicici" autocomplete="off" class="field" :aria-invalid="!!err.vpa">
                        <span class="mt-1 block text-xs text-red-700" x-text="err.vpa"></span>
                    </label>
                </template>
            </div>
        </section>

        {{-- ── Step 6: Agreement ───────────────────────────────────────── --}}
        <section x-show="step === 6" aria-labelledby="s6">
            <h2 id="s6" class="text-lg font-bold text-ink">Host agreement & submission</h2>

            <dl class="mt-4 grid gap-x-4 gap-y-2 rounded-xl bg-shell px-4 py-3 text-sm sm:grid-cols-2">
                <div><dt class="text-xs text-muted">Host</dt><dd class="font-semibold text-ink" x-text="`${f.first_name} ${f.last_name}`"></dd></div>
                <div><dt class="text-xs text-muted">Property</dt><dd class="font-semibold text-ink" x-text="f.property_name || '—'"></dd></div>
                <div><dt class="text-xs text-muted">Where</dt><dd x-text="[f.locality, f.property_state === 'Other' ? f.property_state_other : f.property_state].filter(Boolean).join(', ') || '—'"></dd></div>
                <div><dt class="text-xs text-muted">Price</dt><dd x-text="f.nightly_rate ? `₹${Number(f.nightly_rate).toLocaleString('en-IN')} a night` : '—'"></dd></div>
                <div><dt class="text-xs text-muted">Photos & documents</dt><dd x-text="`${photos.length} photos · ${Object.values(docs).filter(Boolean).length} of 2 documents`"></dd></div>
                <div><dt class="text-xs text-muted">Payouts to</dt><dd x-text="f.payout_method === 'vpa' ? (f.vpa || '—') : (f.account_number ? `${f.bank_name || 'Bank'} ••${f.account_number.slice(-4)}` : '—')"></dd></div>
            </dl>

            <div class="mt-5 space-y-3">
                @foreach ([
                    'agree_accuracy' => 'I confirm that all property details, photos, and KYC documents provided are accurate.',
                    'agree_rules' => 'I agree to keep my availability calendar updated, honor confirmed bookings, and follow local homestay and guest registration rules.',
                    'agree_commission' => "I understand that listing is free and a {$commissionPercent}% commission applies to completed bookings, with payouts processed {$payoutHours} hours after {$payoutAfter}.",
                ] as $field => $text)
                    <label class="flex cursor-pointer gap-3 rounded-xl border border-line px-4 py-3 text-sm"
                           :class="f.{{ $field }} ? 'border-brand bg-brand-wash' : (err.{{ $field }} ? 'border-red-300' : 'hover:bg-shell')">
                        <input type="checkbox" name="{{ $field }}" value="1" x-model="f.{{ $field }}" class="mt-0.5 h-5 w-5 shrink-0 accent-[#16C047]">
                        <span>{{ $text }} <span class="text-red-600">*</span>
                            <span class="mt-1 block text-xs text-red-700" x-text="err.{{ $field }}"></span></span>
                    </label>
                @endforeach
            </div>

            <label class="mt-5 block">
                <span class="label">Digital signature <span class="text-red-600">*</span></span>
                <input name="signature" x-model="f.signature" autocomplete="off" class="field font-[cursive] text-lg" :aria-invalid="!!err.signature"
                       :placeholder="`Type your full name: ${f.first_name} ${f.last_name}`.trim()">
                <span class="mt-1 block text-xs text-muted">Typing your full name signs this application. We record the date, time and your device's IP address.</span>
                <span class="block text-xs text-red-700" x-text="err.signature"></span>
            </label>
        </section>

        {{-- Navigation --}}
        <div class="mt-7 flex items-center gap-3 border-t border-line pt-5">
            <button type="button" x-show="step > 1" @click="back" class="btn btn-outline">Back</button>
            <span class="flex-1"></span>
            <button type="button" x-show="step < {{ count($steps) }}" @click="next" class="btn btn-primary">Continue</button>
            <button type="submit" x-show="step === {{ count($steps) }}" class="btn btn-primary" :disabled="sending">
                <span x-text="sending ? sendingText : 'Submit Host Application'"></span>
            </button>
        </div>
    </form>

    <p class="mt-4 text-center text-xs text-muted">
        Need help? WhatsApp <a href="https://wa.me/919856199162" class="font-semibold text-forest underline">+91 98561 99162</a>
        or email <a href="mailto:{{ \App\Support\Company::hostEmail() }}" class="font-semibold text-forest underline">{{ \App\Support\Company::hostEmail() }}</a>
    </p>
</div>
@endsection

@push('scripts')
<style>[x-cloak]{display:none!important}</style>
<script>
document.addEventListener('alpine:init', () => {
    // Which step each field lives on, so a server error can take the host straight there.
    const STEP_OF = {
        first_name: 1, last_name: 1, phone: 1, residence_city: 1, residence_state: 1, host_relationship: 1, referral_code: 1,
        property_name: 2, property_type: 2, property_state: 2, property_state_other: 2, locality: 2, address: 2,
        pincode: 2, maps_url: 2, latitude: 2, longitude: 2, bedrooms: 2, bathrooms: 2, max_guests: 2,
        description: 3, amenities: 3, nightly_rate: 3, check_in_time: 3, check_out_time: 3, house_rules: 3, photos: 3,
        id_document: 4, ownership_document: 4,
        legal_name: 5, business_type: 5, pan: 5, gstin: 5,
        payout_method: 5, account_holder: 5, bank_name: 5, account_number: 5, account_number_confirmation: 5, ifsc: 5, vpa: 5,
        agree_accuracy: 6, agree_rules: 6, agree_commission: 6, signature: 6,
    };
    const MIN_PHOTOS = {{ $minPhotos }};
    const COMMISSION = {{ (float) $commissionPercent }};
    const MAX_FILE = 10 * 1024 * 1024;
    const GOOGLE_KEY = @json(config('maps.google_key'));
    const STATES = @js($states);
    // Google objects live outside Alpine's reactive state (its proxies break them).
    let gmap = null, gmarker = null;

    Alpine.data('hostOnboarding', (initial, serverErrors) => ({
        maps: { ready: false, started: false },
        step: 1, furthest: 1,
        stepNames: @js($steps),
        f: { ...initial, account_number: '', account_number_confirmation: '' },
        err: {}, formError: '',
        photos: [], docs: { id_document: null, ownership_document: null },
        locating: false, locateNote: '', sending: false, sendingText: 'Sending…',

        init() {
            // The Google map loads only when the host reaches the property step.
            this.$watch('step', s => { if (s === 2) this.startMaps(); });

            // After a no-JavaScript submission came back with errors.
            const keys = Object.keys(serverErrors || {});
            if (keys.length) {
                this.showServerErrors(serverErrors);
                this.formError = 'Please check the highlighted fields. For your security, photos, documents and the account number need to be added again.';
            }
        },

        keep() {
            return Math.round(Number(this.f.nightly_rate) * (100 - COMMISSION) / 100).toLocaleString('en-IN');
        },

        phoneDigits() {
            let p = String(this.f.phone || '').replace(/[\s\-()]/g, '');
            if (p.startsWith('+91')) p = p.slice(3);
            return p.replace(/^0+/, '');
        },

        // ── Validation, step by step (the server checks everything again) ──
        check(step) {
            const e = {};
            const f = this.f;
            const need = (k, msg) => { if (!String(f[k] ?? '').trim()) e[k] = msg; };
            if (step === 1) {
                need('first_name', 'Enter your first name.');
                need('last_name', 'Enter your last name.');
                if (!/^[6-9]\d{9}$/.test(this.phoneDigits())) e.phone = 'Enter a 10-digit Indian mobile number.';
                need('residence_city', 'Enter the city you live in.');
                need('residence_state', 'Enter your state.');
                need('host_relationship', 'Choose one.');
            }
            if (step === 2) {
                if (String(f.property_name).trim().length < 10) e.property_name = 'Use at least 10 characters, e.g. "Pine View Homestay".';
                need('property_type', 'Choose the property type.');
                need('property_state', 'Choose the state.');
                if (f.property_state === 'Other') need('property_state_other', 'Enter the state.');
                need('locality', 'Enter the city, town or locality.');
                if (String(f.address).trim().length < 10) e.address = 'Enter the full address.';
                if (!/^[1-9]\d{5}$/.test(String(f.pincode).replace(/\D/g, ''))) e.pincode = 'Enter the 6-digit PIN code.';
                if (f.maps_url && !/^https?:\/\/\S+$/i.test(f.maps_url)) e.maps_url = 'Paste the full link, starting with https://';
                if (!(Number(f.bedrooms) >= 0)) e.bedrooms = 'Enter 0 or more.';
                if (!(Number(f.bathrooms) >= 0.5)) e.bathrooms = 'Enter at least 0.5.';
                if (!(Number(f.max_guests) >= 1)) e.max_guests = 'At least 1 guest.';
            }
            if (step === 3) {
                if (String(f.description).trim().length < 40) e.description = 'Write at least 40 characters.';
                if (!(Number(f.nightly_rate) >= 100)) e.nightly_rate = 'Enter a nightly rate of at least ₹100.';
                need('check_in_time', 'Choose a time.');
                need('check_out_time', 'Choose a time.');
                if (this.photos.length < MIN_PHOTOS) e.photos = `Add at least ${MIN_PHOTOS} photos: bedrooms, bathrooms and the outside.`;
            }
            if (step === 4) {
                if (!this.docs.id_document) e.id_document = 'Upload your photo ID.';
                if (!this.docs.ownership_document) e.ownership_document = 'Upload ownership or authorisation proof.';
            }
            if (step === 5) {
                if (String(f.legal_name).trim().length < 3) e.legal_name = 'Enter your legal name as on your PAN.';
                if (!/^[A-Za-z]{5}\d{4}[A-Za-z]$/.test(f.pan)) e.pan = 'A PAN looks like ABCDE1234F.';
                if (f.gstin && !/^\d{2}[A-Za-z]{5}\d{4}[A-Za-z][1-9A-Za-z][Zz][0-9A-Za-z]$/.test(f.gstin)) e.gstin = 'A GSTIN is 15 characters, like 17ABCDE1234F1Z5.';
                if (String(f.account_holder).trim().length < 3) e.account_holder = 'Enter the account holder name.';
                if (f.payout_method === 'bank_account') {
                    need('bank_name', 'Enter the bank name.');
                    if (!/^\d{9,18}$/.test(f.account_number)) e.account_number = 'Account numbers are 9 to 18 digits.';
                    if (f.account_number !== f.account_number_confirmation) e.account_number_confirmation = 'The two account numbers do not match.';
                    if (!/^[A-Za-z]{4}0[A-Za-z0-9]{6}$/.test(f.ifsc)) e.ifsc = 'An IFSC code looks like SBIN0001234.';
                } else if (!/^[\w.\-]{2,256}@[a-zA-Z]{2,64}$/.test(f.vpa)) {
                    e.vpa = 'A UPI ID looks like name@okicici.';
                }
            }
            if (step === 6) {
                if (!f.agree_accuracy) e.agree_accuracy = 'Please confirm.';
                if (!f.agree_rules) e.agree_rules = 'Please confirm.';
                if (!f.agree_commission) e.agree_commission = 'Please confirm.';
                const full = `${f.first_name} ${f.last_name}`.trim().toLowerCase();
                if (String(f.signature).trim().replace(/\s+/g, ' ').toLowerCase() !== full) e.signature = 'Type your full name exactly as in step 1.';
            }
            return e;
        },

        next() {
            const e = this.check(this.step);
            this.err = e;
            if (Object.keys(e).length) { this.focusFirstError(); return; }
            this.step++;
            this.furthest = Math.max(this.furthest, this.step);
            this.formError = '';
            this.scrollTop();
        },
        back() { this.step--; this.err = {}; this.scrollTop(); },
        goTo(s) { if (s <= this.furthest) { this.step = s; this.err = {}; this.scrollTop(); } },
        scrollTop() { this.$nextTick(() => this.$root.scrollIntoView({ behavior: 'smooth', block: 'start' })); },
        focusFirstError() {
            this.$nextTick(() => this.$refs.form.querySelector('[aria-invalid="true"], .text-red-700:not(:empty)')
                ?.closest('label, fieldset, div')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
        },

        // ── Files ──
        addPhotos(event) {
            for (const file of event.target.files) {
                if (this.photos.length >= 10) { this.err = { ...this.err, photos: 'Up to 10 photos.' }; break; }
                if (!/^image\/(jpeg|png|webp)$/.test(file.type)) { this.err = { ...this.err, photos: `${file.name} is not a JPG, PNG or WEBP photo.` }; continue; }
                if (file.size > 25 * 1024 * 1024) { this.err = { ...this.err, photos: `${file.name} is too large.` }; continue; }
                this.photos.push({ file, url: URL.createObjectURL(file) });
            }
            if (this.photos.length >= MIN_PHOTOS && this.err.photos && !this.err.photos.includes('not a') ) delete this.err.photos;
            event.target.value = '';
        },
        removePhoto(i) { URL.revokeObjectURL(this.photos[i].url); this.photos.splice(i, 1); },
        setDoc(field, event) {
            const file = event.target.files[0];
            if (!file) return;
            if (!/^(application\/pdf|image\/jpeg|image\/png)$/.test(file.type)) { this.err = { ...this.err, [field]: 'Use a PDF, JPG or PNG file.' }; return; }
            if (file.size > MAX_FILE) { this.err = { ...this.err, [field]: 'That file is over 10 MB. Take a photo of it instead, or reduce the PDF.' }; return; }
            this.docs[field] = file;
            const { [field]: _, ...rest } = this.err; this.err = rest;
        },

        // Phone photos are often 5–10 MB each; send a ~2000 px JPEG instead so
        // ten photos fit comfortably within the server's upload limit.
        async shrink(file) {
            try {
                const bitmap = await createImageBitmap(file);
                const scale = Math.min(1, 2000 / Math.max(bitmap.width, bitmap.height));
                if (scale === 1 && file.size < 1.5 * 1024 * 1024) return file;
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * scale);
                canvas.height = Math.round(bitmap.height * scale);
                canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
                const blob = await new Promise(r => canvas.toBlob(r, 'image/jpeg', 0.82));
                return blob ? new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : file;
            } catch { return file; }
        },

        // ── Google Maps: address search + draggable pin (skipped without a key) ──
        startMaps() {
            if (!GOOGLE_KEY || this.maps.started) return;
            this.maps.started = true;
            // Google calls this once the API is ready. The script's own load event fires
            // too early: importLibrary only exists after Google's follow-up files arrive.
            window.ubnbHostMapsReady = () => this.buildMap().catch(() => { this.maps.ready = false; });
            const s = document.createElement('script');
            s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(GOOGLE_KEY)
                + '&v=weekly&loading=async&region=IN&language=en-IN&callback=ubnbHostMapsReady';
            s.async = true;
            document.head.appendChild(s);   // on failure the plain fields and "Use my location" still work
        },

        async buildMap() {
            const { Map } = await google.maps.importLibrary('maps');
            const hasPin = this.f.latitude && this.f.longitude;
            const centre = hasPin ? { lat: Number(this.f.latitude), lng: Number(this.f.longitude) } : { lat: 25.5, lng: 91.9 };
            gmap = new Map(this.$refs.pinMap, {
                center: centre, zoom: hasPin ? 16 : 7, streetViewControl: false, mapTypeControl: true,
                mapTypeControlOptions: { mapTypeIds: ['roadmap', 'hybrid'] }, clickableIcons: false, gestureHandling: 'greedy',
            });
            gmarker = new google.maps.Marker({ map: hasPin ? gmap : null, position: centre, draggable: true, title: 'Your property' });
            gmarker.addListener('dragend', e => this.setPin(e.latLng.lat(), e.latLng.lng(), false));
            gmap.addListener('click', e => this.setPin(e.latLng.lat(), e.latLng.lng(), false));

            try {
                const { PlaceAutocompleteElement } = await google.maps.importLibrary('places');
                const search = new PlaceAutocompleteElement({ includedRegionCodes: ['in'] });
                search.style.width = '100%';
                this.$refs.placeSearch.appendChild(search);
                const pick = async place => {
                    await place.fetchFields({ fields: ['formattedAddress', 'location', 'addressComponents'] });
                    this.applyPlace(place);
                };
                // Newer and older versions of the widget name the event differently.
                search.addEventListener('gmp-select', e => e.placePrediction && pick(e.placePrediction.toPlace()));
                search.addEventListener('gmp-placeselect', e => e.place && pick(e.place));
            } catch (e) { /* the map and pin still work without search */ }

            this.maps.ready = true;
            this.$nextTick(() => google.maps.event.trigger(gmap, 'resize'));
        },

        setPin(lat, lng, zoom = true) {
            this.f.latitude = Number(lat).toFixed(6);
            this.f.longitude = Number(lng).toFixed(6);
            if (!gmap) return;
            gmarker.setPosition({ lat: Number(lat), lng: Number(lng) });
            gmarker.setMap(gmap);
            if (zoom) { gmap.panTo({ lat: Number(lat), lng: Number(lng) }); gmap.setZoom(17); }
        },

        // Fill the address fields from the place the host picked.
        applyPlace(place) {
            const part = type => (place.addressComponents || []).find(c => (c.types || []).includes(type))?.longText || '';
            const state = part('administrative_area_level_1');
            if (state) {
                if (STATES.includes(state)) { this.f.property_state = state; }
                else { this.f.property_state = 'Other'; this.f.property_state_other = state; }
            }
            const town = part('locality') || part('administrative_area_level_3') || part('sublocality_level_1') || part('administrative_area_level_2');
            if (town) this.f.locality = town;
            const pin = part('postal_code');
            if (pin) this.f.pincode = pin;
            if (place.formattedAddress) this.f.address = place.formattedAddress.replace(/,?\s*India$/, '');
            if (place.location) this.setPin(place.location.lat(), place.location.lng());
            ['property_state', 'locality', 'pincode', 'address'].forEach(k => delete this.err[k]);
        },

        locate() {
            if (!navigator.geolocation) { this.locateNote = 'Your browser cannot share location. Paste a Google Maps link instead.'; return; }
            this.locating = true;
            navigator.geolocation.getCurrentPosition(
                pos => { this.setPin(pos.coords.latitude, pos.coords.longitude);
                         this.locating = false; this.locateNote = 'Only use this while you are at the property.'; },
                () => { this.locating = false; this.locateNote = 'Location was not shared. Paste a Google Maps link instead.'; },
                { enableHighAccuracy: true, timeout: 15000 });
        },

        showServerErrors(errors) {
            const e = {};
            for (const [key, messages] of Object.entries(errors)) {
                const field = key.split('.')[0];
                e[field] ??= Array.isArray(messages) ? messages[0] : messages;
            }
            this.err = e;
            const steps = Object.keys(e).map(k => STEP_OF[k] || 6);
            this.step = Math.min(...steps);
            this.furthest = Math.max(this.furthest, this.step);
            this.focusFirstError();
        },

        async submit() {
            for (let s = 1; s <= 6; s++) {
                const e = this.check(s);
                if (Object.keys(e).length) { this.err = e; this.step = s; this.focusFirstError(); return; }
            }
            this.sending = true; this.formError = '';
            try {
                this.sendingText = 'Preparing photos…';
                const data = new FormData(this.$refs.form);
                data.delete('photos[]');
                for (const p of this.photos) data.append('photos[]', await this.shrink(p.file));
                data.set('id_document', this.docs.id_document);
                data.set('ownership_document', this.docs.ownership_document);
                data.set('phone', this.phoneDigits());

                this.sendingText = 'Sending application…';
                const res = await fetch(this.$refs.form.action, {
                    method: 'POST', body: data, credentials: 'same-origin',
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (res.status === 422) {
                    const body = await res.json();
                    this.showServerErrors(body.errors || {});
                    this.formError = 'A few things need fixing. We have taken you to the first one.';
                } else if (res.status === 413) {
                    this.formError = 'The files are too large to send. Remove a few photos or use smaller documents, then try again.';
                } else if (res.status === 419) {
                    this.formError = 'Your session expired. Copy anything long you typed, reload the page and sign in again.';
                } else if (res.status === 429) {
                    this.formError = 'Too many attempts. Please wait a few minutes and try again.';
                } else if (res.ok) {
                    const body = await res.json().catch(() => ({}));
                    window.location = body.redirect || '{{ route('host.onboarding.thanks') }}';
                    return;
                } else {
                    this.formError = 'Something went wrong on our side. Your details are still here — please try again, or WhatsApp us at +91 98561 99162.';
                }
            } catch (e) {
                this.formError = 'Could not reach UrbanBnB. Check your connection and try again; nothing you entered is lost.';
            }
            this.sending = false;
        },
    }));
});
</script>
@endpush
