@extends('layouts.app')
@section('title', $listing->exists ? 'Edit '.$listing->title : 'Add a place')

@section('content')
@php
    $isNew = ! $listing->exists;
    $photoCount = $isNew ? 0 : $listing->photos->count();
    $status = $isNew ? 'draft' : $listing->status->value;
    $selected = old('amenities', $listing->amenities ?? []);
    $ready = ! $isNew && $photoCount >= $minPhotos && $payoutReady;
@endphp

<div class="mx-auto max-w-4xl">
    <div class="flex flex-wrap items-center gap-3">
        <h1 class="text-[26px] font-bold text-ink">{{ $isNew ? 'Add a place' : $listing->title }}</h1>
        @unless ($isNew)
            <span class="rounded-full px-3 py-1 text-xs font-semibold
                {{ $status === 'approved' ? 'bg-brand-wash text-brand-on'
                   : ($status === 'rejected' ? 'bg-[#FDF3F1] text-[#B3261E]' : 'bg-vault-wash text-vault') }}">
                {{ ['draft' => 'Draft', 'pending_approval' => 'In review', 'approved' => 'Live',
                    'rejected' => 'Changes needed', 'archived' => 'Archived'][$status] ?? $status }}
            </span>
        @endunless
        <a href="{{ route('host.listings') }}" class="ml-auto text-sm font-semibold underline">All your places</a>
    </div>

    @if (! $isNew && $listing->rejection_reason)
        <p class="mt-4 rounded-lg border border-[#F0D2CE] bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]">
            Our review team wrote: {{ $listing->rejection_reason }}
        </p>
    @endif

    {{-- Step 1: the details --}}
    <form method="POST" action="{{ $isNew ? route('host.listings.store') : route('host.listings.update', $listing) }}"
          class="mt-6 space-y-6">
        <input type="hidden" name="_form" value="1">
        @csrf
        @unless ($isNew) @method('PUT') @endunless

        <section class="card p-6">
            <h2 class="text-lg font-bold text-ink">About the place</h2>
            <div class="mt-4 space-y-4">
                <label class="block">
                    <span class="label mb-1">Name guests will see</span>
                    <input name="title" required maxlength="160" value="{{ old('title', $listing->title) }}"
                           placeholder="Sunlit two-bedroom loft near Indiranagar metro" class="field">
                </label>
                <label class="block">
                    <span class="label mb-1">Description</span>
                    <textarea name="description" required rows="5" class="field"
                              placeholder="What is the place like, what is nearby, and who does it suit?">{{ old('description', $listing->description) }}</textarea>
                </label>
                <label class="block sm:w-1/2">
                    <span class="label mb-1">Style of place</span>
                    <select name="category" class="field">
                        @foreach ($categories as $category)
                            <option value="{{ $category->value }}"
                                @selected(old('category', $listing->category?->value) === $category->value)>
                                {{ $category->label() }}
                            </option>
                        @endforeach
                    </select>
                </label>
            </div>
        </section>

        <section class="card p-6">
            <h2 class="text-lg font-bold text-ink">Where it is</h2>
            <p class="mt-1 text-sm text-muted">Guests see only the area until their booking is confirmed.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <label class="block sm:col-span-2">
                    <span class="label mb-1">Street address</span>
                    <input name="address_line1" required value="{{ old('address_line1', $listing->address_line1) }}" class="field">
                </label>
                <label class="block">
                    <span class="label mb-1">Flat, floor or building (optional)</span>
                    <input name="address_line2" value="{{ old('address_line2', $listing->address_line2) }}" class="field">
                </label>
                <label class="block">
                    <span class="label mb-1">Area or neighbourhood</span>
                    <input name="locality" value="{{ old('locality', $listing->locality) }}" placeholder="Indiranagar" class="field">
                </label>
                <label class="block">
                    <span class="label mb-1">City</span>
                    <input name="city" required value="{{ old('city', $listing->city) }}" class="field">
                </label>
                <label class="block">
                    <span class="label mb-1">State</span>
                    <input name="state" value="{{ old('state', $listing->state) }}" class="field">
                </label>
                <label class="block">
                    <span class="label mb-1">PIN code</span>
                    <input name="postal_code" value="{{ old('postal_code', $listing->postal_code) }}" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Country code</span>
                    <input name="country_code" maxlength="2" value="{{ old('country_code', $listing->country_code ?? 'IN') }}" class="field uppercase">
                </label>
                <label class="block">
                    <span class="label mb-1">Latitude</span>
                    <input name="latitude" required type="number" step="0.0000001"
                           value="{{ old('latitude', $listing->latitude ?? 12.9784) }}" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Longitude</span>
                    <input name="longitude" required type="number" step="0.0000001"
                           value="{{ old('longitude', $listing->longitude ?? 77.6408) }}" class="field num">
                </label>
                <p class="text-xs text-muted sm:col-span-2">
                    To find the numbers: open Google Maps, right-click the exact spot, and click the latitude and
                    longitude at the top of the menu to copy them.
                </p>
            </div>
        </section>

        <section class="card p-6">
            <h2 class="text-lg font-bold text-ink">Space and amenities</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-4">
                <label class="block">
                    <span class="label mb-1">Guests</span>
                    <input name="max_guests" type="number" min="1" required
                           value="{{ old('max_guests', $listing->max_guests ?? 2) }}" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Bedrooms</span>
                    <input name="bedrooms" type="number" min="0" value="{{ old('bedrooms', $listing->bedrooms ?? 1) }}" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Beds</span>
                    <input name="beds" type="number" min="1" value="{{ old('beds', $listing->beds ?? 1) }}" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Bathrooms</span>
                    <input name="bathrooms" type="number" step="0.5" min="0.5"
                           value="{{ old('bathrooms', (float) ($listing->bathrooms ?? 1)) }}" class="field num">
                </label>
            </div>

            <p class="label mb-2 mt-6">What guests get</p>
            <div class="grid gap-2 sm:grid-cols-3">
                @foreach ($amenities as $value => $label)
                    <label class="flex items-center gap-2.5 rounded-lg border border-line px-3 py-2.5 text-sm hover:bg-shell">
                        <input type="checkbox" name="amenities[]" value="{{ $value }}"
                               @checked(in_array($value, $selected, true))
                               class="rounded border-line text-brand focus:ring-brand">
                        {{ $label }}
                    </label>
                @endforeach

            {{-- Custom / Other amenities --}}
            <p class="label mb-2 mt-6">Others / Custom</p>
            @include('partials.custom-amenities')

            {{-- Pets --}}
            <div class="mt-4">
                <label class="flex items-center gap-3 cursor-pointer">
                    <input type="hidden" name="pets_allowed" value="0">
                    <input type="checkbox" name="pets_allowed" value="1"
                           @checked(old('pets_allowed', $listing->pets_allowed ?? false))
                           class="rounded border-line text-brand focus:ring-brand">
                    <span class="text-sm text-ink font-medium">Pets allowed</span>
                </label>
            </div>
            </div>
        </section>

        <section class="card p-6">
            <h2 class="text-lg font-bold text-ink">Price and rules</h2>
            <p class="mt-1 text-sm text-muted">Enter amounts in rupees. We add a guest fee on top and take {{ \App\Support\Settings::percent('commission_rate_bps') }}% of your payout.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <label class="block">
                    <span class="label mb-1">Price per night (₹)</span>
                    <input name="nightly_price" type="number" min="100" step="1" required
                           value="{{ old('nightly_price', $listing->nightly_price_minor ? $listing->nightly_price_minor / 100 : '') }}"
                           class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Cleaning fee (₹)</span>
                    <input name="cleaning_fee" type="number" min="0" step="1"
                           value="{{ old('cleaning_fee', ($listing->cleaning_fee_minor ?? 0) / 100) }}" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Security deposit (₹)</span>
                    <input name="security_deposit" type="number" min="0" step="1"
                           value="{{ old('security_deposit', ($listing->security_deposit_minor ?? 0) / 100) }}" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Check-in time</span>
                    <input name="check_in_time" type="time"
                           value="{{ old('check_in_time', substr((string) ($listing->check_in_time ?? '14:00'), 0, 5)) }}" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Check-out time</span>
                    <input name="check_out_time" type="time"
                           value="{{ old('check_out_time', substr((string) ($listing->check_out_time ?? '11:00'), 0, 5)) }}" class="field num">
                </label>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="label mb-1">Min nights</span>
                        <input name="min_nights" type="number" min="1" value="{{ old('min_nights', $listing->min_nights ?? 1) }}" class="field num">
                    </label>
                    <label class="block">
                        <span class="label mb-1">Max nights</span>
                        <input name="max_nights" type="number" min="1" value="{{ old('max_nights', $listing->max_nights ?? 30) }}" class="field num">
                    </label>
                </div>
            </div>

            <label class="mt-5 flex items-start gap-3 rounded-lg border border-line p-4">
                <input type="hidden" name="instant_book" value="0">
                <input type="checkbox" name="instant_book" value="1" @checked(old('instant_book', $listing->instant_book))
                       class="mt-0.5 rounded border-line text-brand focus:ring-brand">
                <span class="text-sm">
                    <span class="font-semibold text-ink">Let guests book instantly</span><br>
                    Without this, you have {{ \App\Support\Settings::get('host_response_window_hours') }} hours to accept each request before it expires and the guest is refunded.
                </span>
            </label>
        </section>

        <section class="card p-6">
            <h2 class="text-lg font-bold text-ink">House rules and extra guests</h2>
            <p class="mt-1 text-sm text-muted">Guests see these before they pay. The security deposit above is charged with the booking and returned after check-out unless you report damage.</p>
            <div class="mt-4 grid gap-4 sm:grid-cols-3">
                <label class="block">
                    <span class="label mb-1">Guests the price covers</span>
                    <input name="base_guests" type="number" min="1" value="{{ old('base_guests', $listing->base_guests) }}" class="field num" placeholder="Leave empty for none">
                </label>
                <label class="block">
                    <span class="label mb-1">Each extra guest, per night (₹)</span>
                    <input name="extra_guest_fee" type="number" min="0" step="1"
                           value="{{ old('extra_guest_fee', ($listing->extra_guest_fee_minor ?? 0) / 100) }}" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Cancellation policy</span>
                    <select name="cancellation_policy" class="field">
                        @foreach (\App\Services\Cancellation\CancellationTiers::all() as $key => $policy)
                            <option value="{{ $key }}" @selected(old('cancellation_policy', $listing->cancellation_policy ?? 'platform') === $key)>{{ $policy['label'] }}: {{ $policy['summary'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="label mb-1">Quiet hours from</span>
                    <input name="quiet_hours_start" type="time" value="{{ old('quiet_hours_start', substr((string) $listing->quiet_hours_start, 0, 5)) }}" class="field num">
                </label>
                <label class="block">
                    <span class="label mb-1">Quiet hours until</span>
                    <input name="quiet_hours_end" type="time" value="{{ old('quiet_hours_end', substr((string) $listing->quiet_hours_end, 0, 5)) }}" class="field num">
                </label>
            </div>
            <div class="mt-4 flex flex-wrap gap-6 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" name="smoking_allowed" value="1" @checked(old('smoking_allowed', $listing->smoking_allowed)) class="rounded border-line text-brand focus:ring-brand"> Smoking allowed</label>
                <label class="flex items-center gap-2"><input type="checkbox" name="parties_allowed" value="1" @checked(old('parties_allowed', $listing->parties_allowed)) class="rounded border-line text-brand focus:ring-brand"> Parties and events allowed</label>
            </div>
            <label class="mt-4 block">
                <span class="label mb-1">Anything else guests should know</span>
                <textarea name="house_rules" rows="4" maxlength="2000" class="field" placeholder="Shoes off inside, gate closes at 10 pm, bonfire only in the marked spot">{{ old('house_rules', $listing->house_rules) }}</textarea>
            </label>
        </section>

        <div class="flex flex-wrap gap-3">
            <button class="btn btn-primary">{{ $isNew ? 'Save and continue to photos' : 'Save changes' }}</button>
            @unless ($isNew)
                <a href="{{ route('stays.show', $listing) }}" class="btn btn-outline">Preview</a>
            @endunless
        </div>
    </form>

    {{-- Private, so it stays editable while the place is live --}}
    @unless ($isNew)
        <form method="POST" action="{{ route('host.listings.guidebook', $listing) }}" class="card mt-6 p-6">
            @csrf @method('PUT')
            <h2 class="text-lg font-bold text-ink">Guidebook</h2>
            <p class="mt-1 text-sm text-muted">Never shown on your listing. We send it to the guest, with your house rules and address, once a booking is confirmed.</p>
            <textarea name="guidebook" rows="6" maxlength="3000" class="field mt-4" aria-label="Guidebook"
                      placeholder="Wi-Fi name and password, how to get in, parking, hot water, where the switches are">{{ old('guidebook', $listing->guidebook) }}</textarea>
            <button class="btn btn-primary mt-4">Save guidebook</button>
        </form>
    @endunless

    @unless ($isNew)
        @include('host.partials.units', ['listing' => $listing])
        <p class="mt-4 text-sm"><a class="font-semibold text-brand-on underline" href="{{ route('host.pricing', $listing) }}">Set seasonal and weekend prices for this place</a></p>
    @endunless

    @unless ($isNew)
        {{-- Step 2: photos --}}
        <section class="card mt-6 p-6">
            <div class="flex flex-wrap items-center gap-3">
                <h2 class="text-lg font-bold text-ink">Photos</h2>
                <span class="num text-sm {{ $photoCount >= $minPhotos ? 'text-brand-deep' : 'text-vault' }}">
                    {{ $photoCount }} of {{ $minPhotos }} needed
                </span>
            </div>

            @if ($photoCount)
                <div class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach ($listing->photos as $photo)
                        <div class="relative">
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->path) }}"
                                 alt="" class="aspect-square w-full rounded-lg border border-line object-cover">
                            <form method="POST" action="{{ route('host.listings.photos.destroy', [$listing, $photo]) }}"
                                  class="absolute right-2 top-2">
                                @csrf @method('DELETE')
                                <button class="rounded-full bg-white/95 px-2.5 py-1 text-xs font-semibold shadow-pill hover:bg-white"
                                        aria-label="Remove photo">Remove</button>
                            </form>
                            @if ($loop->first)
                                <span class="absolute bottom-2 left-2 rounded-full bg-white/95 px-2.5 py-1 text-xs font-semibold shadow-pill">
                                    Cover photo
                                </span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('host.listings.photos', $listing) }}" enctype="multipart/form-data"
                  class="mt-5 flex flex-wrap items-center gap-3">
                @csrf
                <input type="file" name="photos[]" accept="image/*" multiple required class="text-sm">
                <button class="btn btn-outline">Upload photos</button>
                <span class="text-xs text-muted">JPG, PNG or WebP, up to 10 MB each. The first one becomes the cover.</span>
            </form>
        </section>

        {{-- Step 3: send for review --}}
        <section class="card mt-6 p-6">
            <h2 class="text-lg font-bold text-ink">Send for review</h2>
            <p class="mt-1 text-sm text-muted">
                Our team checks every new place before it goes live, usually within a day.
            </p>

            <ul class="mt-4 space-y-2.5 text-sm">
                @foreach ([
                    ['Details filled in', true, null],
                    [$photoCount.' of '.$minPhotos.' photos added', $photoCount >= $minPhotos, route('host.listings.edit', $listing).'#photos'],
                    ['Payout account verified', $payoutReady, route('host.payout-account')],
                ] as [$labelText, $done, $fixUrl])
                    <li class="flex items-center gap-3">
                        <span class="grid h-5 w-5 shrink-0 place-items-center rounded-full text-[11px] font-bold
                            {{ $done ? 'bg-brand text-brand-on' : 'border border-line text-muted' }}">
                            {{ $done ? '✓' : '' }}
                        </span>
                        <span class="{{ $done ? 'text-ink' : 'text-muted' }}">{{ $labelText }}</span>
                        @if (! $done && $fixUrl)
                            <a href="{{ $fixUrl }}" class="font-semibold underline">Fix this</a>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($status === 'pending_approval')
                <p class="mt-5 rounded-lg bg-vault-wash px-4 py-3 text-sm text-vault">
                    This place is with our review team. You can keep editing, and we will email you when it is decided.
                </p>
            @elseif ($status === 'approved')
                <p class="mt-5 rounded-lg bg-brand-wash px-4 py-3 text-sm text-brand-on">
                    This place is live and can be booked.
                </p>
            @else
                <form method="POST" action="{{ route('host.listings.submit', $listing) }}" class="mt-5">
                    @csrf
                    <button class="btn btn-primary" @disabled(! $ready)>Send for review</button>
                    @unless ($ready)
                        <span class="ml-3 text-sm text-muted">Finish the steps above first.</span>
                    @endunless
                </form>
            @endif
        </section>

        {{-- Map check --}}
        <section class="card mt-6 p-6">
            <h2 class="text-lg font-bold text-ink">Map pin</h2>
            <p class="mt-1 text-sm text-muted">This is where guests are sent. If it is wrong, fix the latitude and longitude above.</p>
            <div class="mt-4">
                @include('partials.map', ['listing' => $listing, 'exact' => true])
            </div>
        </section>
    @endunless
</div>
@endsection
