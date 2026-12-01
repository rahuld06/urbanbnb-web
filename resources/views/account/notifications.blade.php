@extends('layouts.app')
@section('title', 'Notifications')

@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="font-display text-[1.8rem] font-extrabold text-ink">Notifications</h1>
    <p class="mt-2 text-muted">Every booking, payment, check-in and check-out update, also sent to your email and WhatsApp.</p>

    <div class="mt-6 space-y-3">
        @forelse ($notifications as $n)
            @php $d = $n->data; @endphp
            <a href="{{ $d['url'] ?? (isset($d['thread']) ? route('messages.show', $d['thread']) : route('trips')) }}"
               class="card block p-4 {{ $n->read_at ? '' : 'ring-2 ring-brand/40' }}">
                <div class="flex items-start justify-between gap-4">
                    <p class="font-semibold text-ink">{{ $d['title'] ?? 'Update' }}</p>
                    <p class="num shrink-0 text-xs text-muted">{{ $n->created_at->timezone('Asia/Kolkata')->format('j M, g:i a') }}</p>
                </div>
                @if (! empty($d['body']))<p class="mt-1 text-sm">{{ $d['body'] }}</p>@endif
                @if (! empty($d['booking_reference'] ?? $d['reference'] ?? null))
                    <p class="num mt-1 text-xs text-muted">{{ $d['booking_reference'] ?? $d['reference'] }}</p>
                @endif
            </a>
        @empty
            <div class="card p-10 text-center text-muted">Nothing yet.</div>
        @endforelse
    </div>

    <div class="mt-6">{{ $notifications->links() }}</div>
</div>
@endsection
