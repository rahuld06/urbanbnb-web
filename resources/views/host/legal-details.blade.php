@extends('layouts.app')
@section('title', 'Tax and legal details')

@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="text-[26px] font-bold text-ink">Tax and legal details</h1>
    <p class="mt-2 max-w-[62ch]">
        We need these to pay you and to file tax correctly. With your PAN, tax deducted from payouts is 1%;
        without it, the law makes it 5%. Your details are encrypted and only our finance team sees them.
    </p>

    @if ($errors->any())
        <div class="mt-5 rounded-xl border border-[#F0D2CE] bg-[#FDF3F1] px-4 py-3 text-sm text-[#9F2C1E]">
            Please fix the fields marked below.
        </div>
    @endif

    @include('host.partials.verify-contacts', ['user' => auth()->user()])

    @if (! auth()->user()->contactsMissing())
    <form method="POST" action="{{ route('host.legal-details.update') }}" class="mt-6 space-y-6">
        @csrf

        <section class="card space-y-4 p-6">
            <h2 class="font-bold text-ink">You</h2>
            <label class="block">
                <span class="label">Legal name, exactly as on your PAN card</span>
                <input name="legal_name" required value="{{ old('legal_name', $d['legal_name']) }}" class="field">
                @error('legal_name')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
            </label>
            <label class="block">
                <span class="label">Date of birth</span>
                <input type="date" name="date_of_birth" required value="{{ old('date_of_birth', $d['date_of_birth']) }}" class="field num">
                @error('date_of_birth')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
            </label>
            <label class="block">
                <span class="label">Your role</span>
                <select name="host_relationship" required class="field">
                    <option value="">Choose…</option>
                    @foreach ($d['relationships'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('host_relationship', $d['host_relationship']) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('host_relationship')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
            </label>
            <label class="block">
                <span class="label">Hosting as</span>
                <select name="business_type" class="field">
                    <option value="individual" @selected(old('business_type', $d['business_type']) === 'individual')>An individual</option>
                    <option value="proprietorship" @selected(old('business_type', $d['business_type']) === 'proprietorship')>A sole proprietorship</option>
                </select>
            </label>
        </section>

        <section class="card space-y-4 p-6">
            <h2 class="font-bold text-ink">Tax</h2>
            <label class="block">
                <span class="label">PAN</span>
                <input name="pan" maxlength="10" autocomplete="off" value="{{ old('pan') }}" class="field num uppercase"
                       placeholder="{{ $d['pan_last4'] ? 'Saved: ••••••'.$d['pan_last4'].' (leave empty to keep)' : 'ABCDE1234F' }}"
                       @required(! $d['pan_last4'])>
                @error('pan')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
            </label>
            <label class="block">
                <span class="label">GSTIN (only if your homestay is GST-registered)</span>
                <input name="gstin" maxlength="15" value="{{ old('gstin', $d['gstin']) }}" class="field num uppercase">
                @error('gstin')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
            </label>
        </section>

        <section class="card space-y-4 p-6">
            <h2 class="font-bold text-ink">Home address</h2>
            <p class="-mt-2 text-sm text-muted">Where you live, as on your ID. It goes on invoices and tax statements.</p>
            <label class="block">
                <span class="label">Address</span>
                <input name="residence_address" required value="{{ old('residence_address', $d['residence_address']) }}" class="field">
                @error('residence_address')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
            </label>
            <div class="grid gap-4 sm:grid-cols-3">
                <label class="block">
                    <span class="label">City</span>
                    <input name="residence_city" required value="{{ old('residence_city', $d['residence_city']) }}" class="field">
                </label>
                <label class="block">
                    <span class="label">State</span>
                    <input name="residence_state" required value="{{ old('residence_state', $d['residence_state']) }}" class="field">
                </label>
                <label class="block">
                    <span class="label">PIN code</span>
                    <input name="residence_pincode" required inputmode="numeric" maxlength="6" value="{{ old('residence_pincode', $d['residence_pincode']) }}" class="field num">
                    @error('residence_pincode')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
            </div>
        </section>

        <section class="card space-y-4 p-6">
            <h2 class="font-bold text-ink">Photo ID</h2>
            <p class="-mt-2 text-sm text-muted">The ID you upload (front and back) on the verification page. The number is stored encrypted. For Aadhaar we keep only the last 4 digits, as UIDAI rules require.</p>
            <div class="grid gap-4 sm:grid-cols-2" x-data="{ idType: @js(old('id_document_type', $d['id_document_type'])) }">
                <label class="block">
                    <span class="label">Type</span>
                    <select name="id_document_type" required class="field" x-model="idType">
                        <option value="">Choose…</option>
                        @foreach ($d['id_types'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('id_document_type', $d['id_document_type']) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('id_document_type')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
                <label class="block">
                    <span class="label" x-text="idType === 'aadhaar' ? 'Last 4 digits of your Aadhaar number' : 'ID number, as printed'">ID number</span>
                    <input name="id_number" autocomplete="off" value="{{ old('id_number') }}" class="field num uppercase"
                           :maxlength="idType === 'aadhaar' ? 4 : 20"
                           placeholder="{{ $d['id_number_saved'] ? 'Saved: ••••'.$d['id_number_last4'].' (leave empty to keep)' : '' }}"
                           @required(! $d['id_number_saved'])>
                    @error('id_number')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
            </div>
        </section>

        <section class="card space-y-4 p-6" x-data="propertyLocation(@js([
            'lat' => old('property_latitude', $d['property_latitude']),
            'lng' => old('property_longitude', $d['property_longitude']),
            'accuracy' => old('property_location_accuracy', $d['property_location_accuracy_m']),
            'source' => old('property_location_source', $d['property_location_source']),
        ]))" x-init="init()">
            <h2 class="font-bold text-ink">Property address and location</h2>
            <p class="-mt-2 text-sm text-muted">The homestay you are listing. Your rooms and prices stay in your listing as before.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="label">House or building number and name</span>
                    <input name="property_address_line1" required value="{{ old('property_address_line1', $d['property_address_line1']) }}" class="field">
                    @error('property_address_line1')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
                <label class="block">
                    <span class="label">Street or locality</span>
                    <input name="property_locality" required value="{{ old('property_locality', $d['property_locality']) }}" class="field">
                    @error('property_locality')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <label class="block">
                    <span class="label">City or town</span>
                    <input name="property_city" required value="{{ old('property_city', $d['property_city']) }}" class="field">
                    @error('property_city')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
                <label class="block">
                    <span class="label">State</span>
                    <input name="property_state" required value="{{ old('property_state', $d['property_state']) }}" class="field">
                    @error('property_state')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
                <label class="block">
                    <span class="label">PIN code</span>
                    <input name="property_pincode" required inputmode="numeric" maxlength="6" value="{{ old('property_pincode', $d['property_pincode']) }}" class="field num">
                    @error('property_pincode')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
            </div>
            <label class="block">
                <span class="label">Landmark guests can find</span>
                <input name="property_landmark" required placeholder="e.g. Opposite Don Bosco Museum" value="{{ old('property_landmark', $d['property_landmark']) }}" class="field">
                @error('property_landmark')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
            </label>

            <input type="hidden" name="property_latitude" :value="lat">
            <input type="hidden" name="property_longitude" :value="lng">
            <input type="hidden" name="property_location_accuracy" :value="accuracy">
            <input type="hidden" name="property_location_source" :value="source">
            <div class="flex flex-wrap items-center gap-3">
                <button type="button" class="btn btn-primary" @click="fetchGps()" :disabled="busy">
                    <span x-text="busy ? 'Getting location…' : 'Use my current location'"></span>
                </button>
                <a x-show="lat" :href="'https://www.google.com/maps?q=' + lat + ',' + lng" target="_blank" rel="noopener"
                   class="text-sm font-semibold underline">Check on Google Maps</a>
            </div>
            <p class="text-sm" :class="error ? 'text-[#B3261E]' : 'text-muted'" x-text="message"></p>
            @if (config('maps.google_key'))
                <div x-ref="map" class="h-64 w-full rounded-xl border border-line bg-shell" x-show="mapShown"></div>
                <button type="button" class="text-sm font-semibold underline" x-show="!mapShown" @click="showMap()">
                    Not at the property? Place the pin on a map instead
                </button>
            @endif
            @error('property_latitude')<span class="block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
            @error('property_location_source')<span class="block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
        </section>

        <section class="card space-y-4 p-6">
            <h2 class="font-bold text-ink">Host agreement</h2>
            @if ($d['agreement_accepted_at'])
                <p class="text-sm">Accepted on {{ \Illuminate\Support\Carbon::parse($d['agreement_accepted_at'])->format('j M Y') }} (version {{ $d['agreement_version'] }}).</p>
            @else
                <label class="flex items-start gap-3">
                    <input type="checkbox" name="agree" value="1" @checked(old('agree')) class="mt-1">
                    <span class="text-sm">
                        I confirm my details and documents are true and mine. I will honour confirmed bookings, keep my
                        calendar up to date, follow local homestay and guest registration rules, and I accept UrbanBnB's
                        <a href="{{ url('/terms') }}" target="_blank" class="underline">terms</a>, commission and payout schedule.
                    </span>
                </label>
                @error('agree')<span class="block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                <label class="block">
                    <span class="label">Sign by typing your legal name</span>
                    <input name="signature" value="{{ old('signature') }}" class="field">
                    @error('signature')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
            @endif
        </section>

        <button class="btn btn-primary w-full">Save details</button>
    </form>
    @endif
</div>
@endsection

@push('scripts')
<script>
function propertyLocation(start) {
    let map = null, marker = null;
    return {
        lat: start.lat ?? '', lng: start.lng ?? '', accuracy: start.accuracy ?? '', source: start.source ?? '',
        busy: false, error: false, message: '', mapShown: false,
        init() {
            this.message = this.lat ? (this.source === 'pin' ? 'Location set with the map pin.' : 'Location saved from GPS.')
                : 'Stand at the property and tap the button, or place the pin on the map.';
        },
        set(lat, lng, accuracy, source) {
            this.lat = Number(lat).toFixed(7); this.lng = Number(lng).toFixed(7);
            this.accuracy = accuracy === null ? '' : Math.round(accuracy); this.source = source; this.error = false;
            this.message = source === 'gps' ? 'Location captured (accurate to about ' + this.accuracy + ' m). Drag the pin if it is off.'
                : 'Pin placed. Save to keep it.';
            if (marker) { marker.setPosition({ lat: Number(this.lat), lng: Number(this.lng) }); marker.setMap(map); map.panTo(marker.getPosition()); }
        },
        fetchGps() {
            if (!navigator.geolocation) { this.error = true; this.message = 'This browser cannot share location. Place the pin on the map.'; return this.showMap(); }
            this.busy = true;
            navigator.geolocation.getCurrentPosition((p) => {
                this.busy = false;
                this.set(p.coords.latitude, p.coords.longitude, p.coords.accuracy, 'gps');
            }, () => {
                this.busy = false; this.error = true;
                this.message = 'Location is blocked or unavailable. Allow location for this site, or place the pin on the map.';
                this.showMap();
            }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
        },
        showMap() {
            const key = @json(config('maps.google_key'));
            if (!key || this.mapShown) return;
            this.mapShown = true;
            window.ubnbPinMapReady = async () => {
                const { Map } = await google.maps.importLibrary('maps');
                const has = this.lat && this.lng;
                const centre = has ? { lat: Number(this.lat), lng: Number(this.lng) } : { lat: 25.5, lng: 91.9 };
                map = new Map(this.$refs.map, { center: centre, zoom: has ? 17 : 7, streetViewControl: false, clickableIcons: false,
                    mapTypeControl: true, mapTypeControlOptions: { mapTypeIds: ['roadmap', 'hybrid'] }, gestureHandling: 'greedy' });
                marker = new google.maps.Marker({ map: has ? map : null, position: centre, draggable: true, title: 'Your property' });
                marker.addListener('dragend', (e) => this.set(e.latLng.lat(), e.latLng.lng(), null, 'pin'));
                map.addListener('click', (e) => this.set(e.latLng.lat(), e.latLng.lng(), null, 'pin'));
            };
            const s = document.createElement('script');
            s.src = 'https://maps.googleapis.com/maps/api/js?key=' + encodeURIComponent(key)
                + '&v=weekly&loading=async&region=IN&language=en-IN&callback=ubnbPinMapReady';
            s.async = true;
            document.head.appendChild(s);
        },
    };
}
</script>
@endpush
