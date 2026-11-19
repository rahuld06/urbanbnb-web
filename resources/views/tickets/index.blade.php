@extends('layouts.app')
@section('title', 'Your support tickets')

@section('content')
<div class="mx-auto max-w-3xl">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-[26px] font-bold text-ink">Your tickets</h1>
        <a href="{{ route('tickets.create') }}" class="btn btn-primary">Open a ticket</a>
    </div>

    @forelse ($tickets as $ticket)
        <a href="{{ route('tickets.show', $ticket) }}" class="card mt-4 block p-5 transition hover:shadow-lift">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="font-semibold text-ink">{{ $ticket->subject }}</p>
                    <p class="num mt-0.5 text-sm text-muted">
                        {{ $ticket->reference }} · {{ $ticket->category->label() }}
                        @if ($ticket->booking) · {{ $ticket->booking->reference }} @endif
                    </p>
                </div>
                <span @class([
                    'rounded-full px-3 py-1 text-xs font-semibold',
                    'bg-brand-wash text-brand-on' => ! $ticket->status->isOpen(),
                    'bg-vault-wash text-vault' => $ticket->status->isOpen(),
                ])>{{ $ticket->status->label() }}</span>
            </div>
            <p class="num mt-2 text-xs text-muted">
                Opened {{ $ticket->created_at->diffForHumans() }}
                @if ($ticket->last_reply_at) · last reply {{ $ticket->last_reply_at->diffForHumans() }} @endif
            </p>
        </a>
    @empty
        <div class="card mt-6 p-10 text-center">
            <p class="text-lg font-bold text-ink">No tickets</p>
            <p class="mx-auto mt-1 max-w-[46ch] text-muted">
                If something goes wrong with a stay, open a ticket and it stays on the record. For quick
                questions, WhatsApp is usually faster.
            </p>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <a href="{{ route('tickets.create') }}" class="btn btn-primary">Open a ticket</a>
                <a href="{{ route('support') }}" class="btn btn-outline">Other ways to reach us</a>
            </div>
        </div>
    @endforelse
</div>
@endsection
