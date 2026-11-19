@extends('layouts.app')
@section('title', 'Your reviews')

@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="text-[26px] font-bold text-ink">Your reviews</h1>
    <p class="mt-2 text-[15px]">
        Guests can only review a stay they paid for and completed, so every one of these is real.
    </p>

    @forelse ($reviews as $review)
        <article class="card mt-5 p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="font-bold text-ink">{{ $review->listing->title }}</p>
                    <p class="num text-sm text-muted">
                        {{ $review->authorLabel() }} ·
                        {{ $review->created_at->format('j M Y') }} ·
                        {{ $review->booking?->reference }}
                    </p>
                </div>
                <p class="num text-lg font-bold text-gold">{{ str_repeat('★', $review->rating) }}</p>
            </div>

            <p class="mt-4 text-[15px] leading-relaxed">{{ $review->comment }}</p>

            @if ($review->private_feedback)
                <div class="mt-4 rounded-xl bg-vault-wash p-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-vault">Private note, only you can see this</p>
                    <p class="mt-1.5 text-sm text-vault">{{ $review->private_feedback }}</p>
                </div>
            @endif

            @if ($review->host_reply)
                <div class="mt-4 border-l-2 border-line pl-4">
                    <p class="text-xs font-semibold text-ink">Your reply</p>
                    <p class="mt-1 text-sm">{{ $review->host_reply }}</p>
                </div>
            @else
                <form method="POST" action="{{ route('host.reviews.reply', $review) }}" class="mt-4">
                    @csrf
                    <label class="block">
                        <span class="label mb-1">Reply publicly</span>
                        <textarea name="host_reply" rows="2" required minlength="10" maxlength="1500" class="field"
                                  placeholder="Thanks for staying. About the hot water…"></textarea>
                    </label>
                    <button class="btn btn-outline mt-3 text-sm">Post reply</button>
                </form>
            @endif
        </article>
    @empty
        <p class="card mt-6 p-10 text-center text-muted">
            No reviews yet. They appear once a guest has checked out and written one.
        </p>
    @endforelse
</div>
@endsection
