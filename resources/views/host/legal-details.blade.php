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
                       placeholder="{{ $d['pan_last4'] ? 'Saved: ••••••'.$d['pan_last4'].' (leave empty to keep)' : 'ABCPE1234F' }}"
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
            <p class="-mt-2 text-sm text-muted">The ID you upload on the verification page. We keep only its last 4 characters, never a full Aadhaar number.</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="label">Type</span>
                    <select name="id_document_type" required class="field">
                        <option value="">Choose…</option>
                        @foreach ($d['id_types'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('id_document_type', $d['id_document_type']) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('id_document_type')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
                <label class="block">
                    <span class="label">Last 4 characters of the ID number</span>
                    <input name="id_number_last4" required maxlength="4" autocomplete="off" value="{{ old('id_number_last4', $d['id_number_last4']) }}" class="field num uppercase">
                    @error('id_number_last4')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
            </div>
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
</div>
@endsection
