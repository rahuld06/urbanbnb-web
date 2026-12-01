@extends('layouts.app')
@section('title', 'Your ID')

@section('content')
<div class="mx-auto max-w-xl">
    <h1 class="font-display text-[1.8rem] font-extrabold text-ink">Your ID</h1>
    <p class="mt-2 text-muted">Hosts welcome guests whose identity we have seen. Add one ID once; you can book straight after.</p>

    @php
        $state = $kyc['state'];
        $stateText = ['approved' => 'Verified', 'pending' => 'Submitted, we are checking it', 'rejected' => 'Not accepted, please upload again', 'missing' => 'Not added yet'][$state];
    @endphp
    <p class="mt-4 rounded-xl px-4 py-3 text-sm {{ $state === 'approved' ? 'bg-brand-wash text-brand-on' : ($state === 'rejected' ? 'bg-[#FDF3F1] text-[#9F2C1E]' : 'bg-shell text-ink') }}">
        Status: <strong>{{ $stateText }}</strong>
    </p>

    @if ($errors->any())
        <p class="mt-4 rounded-xl bg-[#FDF3F1] px-4 py-3 text-sm text-[#9F2C1E]">{{ $errors->first() }}</p>
    @endif

    @if ($state !== 'approved')
    <form method="POST" action="{{ route('kyc.store') }}" enctype="multipart/form-data" class="card mt-6 space-y-5 p-5"
          x-data="{ type: '{{ old('type', 'aadhaar') }}' }">
        @csrf
        <fieldset>
            <legend class="label">ID type</legend>
            <div class="mt-2 grid gap-2 sm:grid-cols-3">
                @foreach ($kyc['types'] as $t)
                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-line px-3 py-2 text-sm font-semibold"
                           :class="type === '{{ $t['value'] }}' ? 'border-brand bg-brand-wash' : ''">
                        <input type="radio" name="type" value="{{ $t['value'] }}" x-model="type" class="accent-[#16C047]"> {{ $t['label'] }}
                    </label>
                @endforeach
            </div>
            @foreach ($kyc['types'] as $t)
                <p class="mt-2 text-xs text-muted" x-show="type === '{{ $t['value'] }}'">{{ $t['help'] }}</p>
            @endforeach
        </fieldset>

        <label class="block">
            <span class="label">Photo or PDF of the ID</span>
            <input type="file" name="document" required accept="image/*,application/pdf" class="field mt-1">
        </label>

        @if ($kyc['needs_email'])
            <label class="block">
                <span class="label">Email</span>
                <input type="email" name="email" required value="{{ old('email') }}" class="field mt-1" placeholder="you@example.com">
                <span class="mt-1 block text-xs text-muted">Invoices and booking details are emailed here.</span>
            </label>
        @endif

        <label class="block">
            <span class="label">WhatsApp number</span>
            <input name="phone" @if ($kyc['needs_phone']) required @endif value="{{ old('phone', $user->phone) }}" class="field num mt-1" placeholder="+919876543210">
        </label>
        <label class="flex items-start gap-3 text-sm">
            <input type="checkbox" name="whatsapp" value="1" class="mt-1 accent-[#16C047]" @checked(old('whatsapp', '1'))>
            <span>Send my booking updates, invoices and check-in details on WhatsApp too.</span>
        </label>

        <button class="btn btn-primary w-full">Submit ID</button>
        <p class="text-xs text-muted">Your ID is stored privately and seen only by our verification team.</p>
    </form>
    @endif
</div>
@endsection
