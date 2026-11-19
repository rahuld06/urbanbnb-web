@extends('layouts.app')
@section('title', 'Messages with '.($other->name ?? 'your host'))

@section('content')
<div class="mx-auto max-w-2xl">
    <a href="{{ route('messages') }}" class="link-quiet text-sm">← All messages</a>

    {{-- Who and which stay --}}
    <div class="card mt-4 flex flex-wrap items-center gap-4 p-4">
        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-brand-wash font-bold text-brand-on">
            {{ Str::upper(Str::substr($other->name ?? '?', 0, 1)) }}
        </span>
        <div class="min-w-[12rem] flex-1">
            <p class="font-bold text-ink">{{ $other->name ?? 'UrbanBNB' }}</p>
            <p class="text-sm text-muted">{{ $isHost ? 'Your guest' : 'Your host' }}</p>
        </div>
        <div class="text-right">
            <a href="{{ route('stays.show', $thread->listing) }}" class="text-sm font-semibold text-ink hover:underline">
                {{ $thread->listing->title }}
            </a>
            <p class="num text-xs text-muted">
                {{ $thread->booking->reference }} ·
                {{ $thread->booking->check_in_date->format('j M') }} –
                {{ $thread->booking->check_out_date->format('j M Y') }}
            </p>
        </div>
    </div>

    {{-- The conversation --}}
    <div class="mt-5 space-y-3">
        @foreach ($thread->messages as $message)
            @if ($message->is_system)
                <p class="mx-auto max-w-[36ch] rounded-full bg-shell px-4 py-2 text-center text-xs text-muted">
                    {{ $message->body }}
                </p>
            @else
                @php($mine = $message->sender_id === auth()->id())
                <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                    <div class="max-w-[80%]">
                        <div class="rounded-2xl px-4 py-3 text-[15px] leading-relaxed
                                    {{ $mine ? 'bg-brand text-brand-on' : 'bg-white shadow-pill' }}">
                            {{ $message->body }}
                        </div>
                        <p class="num mt-1 px-1 text-[11px] text-muted {{ $mine ? 'text-right' : '' }}">
                            {{ $message->created_at->format('j M, g:ia') }}
                            @if ($mine && $message->read_at) · read @endif
                        </p>
                    </div>
                </div>
            @endif
        @endforeach
    </div>

    {{-- Write --}}
    @if ($thread->is_closed)
        <p class="card mt-5 p-4 text-center text-sm text-muted">
            This conversation is closed. Contact us if you still need help with this stay.
        </p>
    @else
        <form method="POST" action="{{ route('messages.store', $thread) }}" class="card mt-5 p-4">
            @csrf
            <label class="block">
                <span class="sr-only">Your message</span>
                <textarea name="body" rows="3" required maxlength="2000" class="field"
                          placeholder="Ask about arrival times, directions, anything about the stay…"></textarea>
            </label>
            <div class="mt-3 flex items-center justify-between gap-3">
                <p class="text-xs text-muted">
                    Keep it here. Payments or plans agreed elsewhere are not covered.
                </p>
                <button class="btn btn-primary">Send</button>
            </div>
        </form>
    @endif

    <p class="mt-4 text-center text-xs text-muted">
        Need us instead? <a href="{{ route('support') }}" class="link-quiet">Contact UrbanBNB</a>
    </p>
</div>
@endsection
