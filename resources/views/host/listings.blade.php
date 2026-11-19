@extends('layouts.app')
@section('title', 'Your places')

@section('content')
<header class="flex flex-wrap items-end gap-4">
    <div>
        <h1 class="font-display text-[2rem] font-extrabold tracking-[-0.03em] text-ink">Your places</h1>
        <p class="mt-2">Add photos and details, then send a place to us for review.</p>
    </div>
    <a href="{{ route('host.listings.create') }}" class="btn btn-primary ml-auto">Add a place</a>
</header>

<div class="mt-8 grid gap-x-6 gap-y-9 sm:grid-cols-2 lg:grid-cols-3">
    @forelse ($listings as $listing)
        @php($status = $listing->status->value)
        <article>
            <div class="aspect-[4/3] overflow-hidden rounded-xl2 border border-line bg-white">@include('partials.photo')</div>
            <div class="mt-3.5">
                <h2 class="font-display text-[1.0625rem] font-bold text-ink">{{ $listing->title }}</h2>
                <p class="num mt-1 text-sm text-muted">
                    {{ $listing->city }}, ₹{{ number_format($listing->nightly_price_minor / 100) }} a night
                </p>
                <p class="mt-3 flex flex-wrap items-center gap-2">
                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold
                        {{ $status === 'approved' ? 'bg-brand-wash text-brand-on'
                           : ($status === 'rejected' ? 'bg-[#FDF3F1] text-[#9F2C1E]' : 'bg-vault-wash text-vault') }}">
                        {{ ['draft' => 'Draft', 'pending_approval' => 'In review', 'approved' => 'Live',
                            'rejected' => 'Changes needed', 'archived' => 'Archived'][$status] ?? $status }}
                    </span>
                    <span class="num text-xs text-muted">{{ $listing->photos->count() }} of {{ $minPhotos }} photos</span>
                </p>
                @if ($listing->rejection_reason)
                    <p class="mt-2 text-sm text-[#9F2C1E]">{{ $listing->rejection_reason }}</p>
                @endif
                <div class="mt-4 flex flex-wrap gap-2">
                    <a href="{{ route('host.listings.calendar', $listing) }}"
                       class="btn btn-outline px-3 py-2 text-sm">Calendar</a>
                    <a href="{{ route('host.listings.edit', $listing) }}" class="btn btn-outline">Edit</a>
                    @if (in_array($status, ['draft', 'rejected'], true))
                        <a href="{{ route('host.listings.edit', $listing) }}" class="btn btn-primary">Finish and send for review</a>
                    @elseif ($status === 'approved')
                        <a href="{{ route('stays.show', $listing) }}" class="btn btn-outline">View live page</a>
                    @endif
                </div>
            </div>
        </article>
    @empty
        <div class="card col-span-full p-12 text-center">
            <p class="font-display text-lg font-bold text-ink">No places yet</p>
            <p class="mt-1 text-muted">Add your first place, upload photos, then send it to us for review.</p>
            <a href="{{ route('host.listings.create') }}" class="btn btn-primary mt-5">Add a place</a>
        </div>
    @endforelse
</div>
@endsection
