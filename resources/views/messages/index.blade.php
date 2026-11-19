@extends('layouts.app')
@section('title', 'Messages')

@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="text-[26px] font-bold text-ink">Messages</h1>
    <p class="mt-2 text-[15px]">
        Conversations about your stays. Everything here is recorded, which is what lets us help if
        something goes wrong.
    </p>

    @forelse ($threads as $thread)
        @php
            $other = $thread->counterpart(auth()->user());
            $unread = $thread->unreadFor(auth()->user());
        @endphp
        <a href="{{ route('messages.show', $thread) }}"
           class="card mt-4 flex items-start gap-4 p-4 transition hover:shadow-lift">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-brand-wash font-bold text-brand-on">
                {{ Str::upper(Str::substr($other->name ?? '?', 0, 1)) }}
            </span>

            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    <p class="font-semibold text-ink">{{ $other->name ?? 'UrbanBNB' }}</p>
                    @if ($unread)
                        <span class="num grid h-5 min-w-5 place-items-center rounded-full bg-brand px-1.5 text-xs font-bold text-brand-on">
                            {{ $unread }}
                        </span>
                    @endif
                </div>
                <p class="truncate text-sm text-muted">{{ $thread->listing->title }}</p>
                <p class="num text-xs text-muted">
                    {{ $thread->booking->check_in_date->format('j M') }} –
                    {{ $thread->booking->check_out_date->format('j M Y') }}
                </p>
            </div>

            <span class="num shrink-0 text-xs text-muted">
                {{ $thread->last_message_at?->diffForHumans(short: true) }}
            </span>
        </a>
    @empty
        <div class="py-16 text-center">
            <svg viewBox="0 0 120 96" class="mx-auto h-28 w-36" fill="none" aria-hidden="true">
                <ellipse cx="60" cy="86" rx="30" ry="5" fill="#EBEBEB"/>
                <rect x="26" y="26" width="68" height="46" rx="8" fill="#F2F7F3" stroke="#C9D8CD" stroke-width="2"/>
                <path d="m26 34 34 22 34-22" stroke="#16C047" stroke-width="3" stroke-linejoin="round"/>
            </svg>
            <p class="mt-6 text-lg font-bold text-ink">No messages yet</p>
            <p class="mx-auto mt-1 max-w-[44ch] text-muted">
                Once you have a booking, you and your host can talk here. Until then, our team is on
                WhatsApp and email.
            </p>
            <a href="{{ route('support') }}" class="btn btn-outline mt-6">Talk to us</a>
        </div>
    @endforelse
</div>
@endsection
