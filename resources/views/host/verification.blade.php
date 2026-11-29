@extends('layouts.app')
@section('title', 'Verification')

@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="text-[26px] font-bold text-ink">Verification</h1>
    <p class="mt-2 max-w-[62ch]">
        Guests are paying before they arrive, so we check who you are and that the place is yours before
        your first listing goes live. Files are private and only our review team can open them.
    </p>

    @php
        $requiredDone = collect($items)->where('required', true)->where('satisfied', true)->count();
        $requiredTotal = collect($items)->where('required', true)->count();
    @endphp

    <div class="mt-6 rounded-xl border p-5 {{ $complete ? 'border-brand/40 bg-brand-wash' : 'border-vault/30 bg-vault-wash' }}">
        <p class="font-bold {{ $complete ? 'text-brand-on' : 'text-vault' }}">
            {{ $complete ? 'All required documents verified' : "{$requiredDone} of {$requiredTotal} required documents verified" }}
        </p>
        <p class="mt-1 text-sm {{ $complete ? 'text-brand-on' : 'text-vault' }}">
            @if ($complete)
                @if ($profile?->status->value === 'approved')
                    Your account is approved. You can publish listings and receive payouts.
                @else
                    Nothing more to send. Our team makes the final decision on your account.
                @endif
            @else
                Send the ones marked required. We check them within a day.
            @endif
        </p>
    </div>

    <div class="mt-6 space-y-4">
        @foreach ($items as $item)
            @php $doc = $item['document']; @endphp
            @php $status = $item['status']?->value; @endphp
            <section class="card p-5">
                <div class="flex flex-wrap items-start gap-3">
                    <div class="min-w-[16rem] flex-1">
                        <h2 class="font-bold text-ink">
                            {{ $item['type']->label() }}
                            @if ($item['required'])
                                <span class="ml-1 text-sm font-semibold text-vault">Required</span>
                            @else
                                <span class="ml-1 text-sm font-normal text-muted">Optional</span>
                            @endif
                        </h2>
                        <p class="mt-1 text-sm text-muted">{{ $item['type']->help() }}</p>
                    </div>

                    <span class="rounded-full px-3 py-1 text-xs font-semibold
                        {{ $status === 'approved' ? 'bg-brand-wash text-brand-on'
                           : ($status === 'rejected' ? 'bg-[#FDF3F1] text-[#B3261E]'
                           : ($status === 'pending' ? 'bg-vault-wash text-vault' : 'bg-shell text-muted')) }}">
                        {{ $item['status']?->label() ?? 'Not sent' }}
                    </span>
                </div>

                @if ($doc)
                    <p class="mt-3 text-sm">
                        <span class="font-medium text-ink">{{ $doc->original_name }}</span>
                        <span class="num text-muted">· {{ number_format($doc->size_bytes / 1024) }} KB · sent {{ $doc->created_at->diffForHumans() }}</span>
                    </p>
                    @if ($status === 'rejected' && $doc->rejection_reason)
                        <p class="mt-2 rounded-lg bg-[#FDF3F1] px-3 py-2 text-sm text-[#B3261E]">
                            {{ $doc->rejection_reason }}
                        </p>
                    @endif
                    @if ($status === 'pending')
                        <form method="POST" action="{{ route('host.verification.destroy', $doc) }}" class="mt-3">
                            @csrf @method('DELETE')
                            <button class="text-sm font-semibold text-[#B3261E] underline">Remove and send a different file</button>
                        </form>
                    @endif
                @endif

                @if ($status !== 'approved' && $status !== 'pending')
                    <form method="POST" action="{{ route('host.verification.store') }}" enctype="multipart/form-data"
                          class="mt-4 flex flex-wrap items-center gap-3">
                        @csrf
                        <input type="hidden" name="type" value="{{ $item['type']->value }}">
                        <input type="file" name="document" accept=".jpg,.jpeg,.png,.webp,.pdf" required class="text-sm">
                        <button class="btn btn-outline">{{ $status === 'rejected' ? 'Send a new file' : 'Send file' }}</button>
                    </form>
                @endif
            </section>
        @endforeach
    </div>

    <p class="mt-6 text-sm text-muted">
        Do not send your full Aadhaar number. Mask the first eight digits, or send a different photo ID.
    </p>
</div>
@endsection
