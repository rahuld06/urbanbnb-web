@extends('layouts.app')
@section('title', $ticket->reference)

@section('content')
<div class="mx-auto max-w-2xl">
    <a href="{{ route('tickets') }}" class="link-quiet text-sm">← All tickets</a>

    <div class="card mt-4 p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold text-ink">{{ $ticket->subject }}</h1>
                <p class="num mt-1 text-sm text-muted">
                    {{ $ticket->reference }} · {{ $ticket->category->label() }}
                    @if ($ticket->booking)
                        · <a href="{{ route('trips') }}" class="link-quiet">{{ $ticket->booking->reference }}</a>
                    @endif
                </p>
            </div>
            <span @class([
                'rounded-full px-3 py-1 text-xs font-semibold',
                'bg-brand-wash text-brand-on' => ! $ticket->status->isOpen(),
                'bg-vault-wash text-vault' => $ticket->status->isOpen(),
            ])>{{ $ticket->status->label() }}</span>
        </div>
    </div>

    <div class="mt-5 space-y-3">
        @foreach ($ticket->publicMessages as $message)
            @php($mine = ! $message->is_staff)
            <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                <div class="max-w-[85%]">
                    <div class="rounded-2xl px-4 py-3 text-[15px] leading-relaxed
                                {{ $mine ? 'bg-brand text-brand-on' : 'bg-white shadow-pill' }}">
                        <p class="whitespace-pre-line">{{ $message->body }}</p>

                        @if ($message->attachments->isNotEmpty())
                            <ul class="mt-3 space-y-1.5 border-t {{ $mine ? 'border-brand-on/20' : 'border-line' }} pt-3">
                                @foreach ($message->attachments as $file)
                                    <li>
                                        <a href="{{ route('tickets.attachment', $file) }}" target="_blank"
                                           class="inline-flex items-center gap-2 text-sm underline">
                                            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true">
                                                <path d="M16.5 6v9.5a4.5 4.5 0 1 1-9 0V5a3 3 0 1 1 6 0v9.5a1.5 1.5 0 1 1-3 0V6H9v8.5a3 3 0 1 0 6 0V5a4.5 4.5 0 1 0-9 0v10.5a6 6 0 1 0 12 0V6h-1.5Z"/>
                                            </svg>
                                            {{ $file->original_name }}
                                            <span class="num opacity-70">{{ $file->humanSize() }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    <p class="num mt-1 px-1 text-[11px] text-muted {{ $mine ? 'text-right' : '' }}">
                        {{ $message->is_staff ? 'UrbanBNB support' : 'You' }} ·
                        {{ $message->created_at->format('j M, g:ia') }}
                    </p>
                </div>
            </div>
        @endforeach
    </div>

    <form method="POST" action="{{ route('tickets.reply', $ticket) }}" enctype="multipart/form-data" class="card mt-5 p-5">
        @csrf
        <textarea name="body" rows="3" required maxlength="5000" class="field" placeholder="Add to this ticket…"></textarea>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <input type="file" name="files[]" multiple accept="image/*,.pdf" class="text-xs">
            <button class="btn btn-primary">Reply</button>
        </div>
    </form>
</div>
@endsection
