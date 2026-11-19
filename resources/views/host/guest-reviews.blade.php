@extends('layouts.app')
@section('title', 'Review your guests')

@section('content')
<div class="mx-auto max-w-3xl px-5 py-10">
    <h1 class="text-2xl font-bold text-ink">Review your guests</h1>
    <p class="mt-1 text-sm text-muted">
        Honest, specific reviews help other hosts decide on future requests. You can review a guest for
        {{ $windowDays }} days after they check out.
    </p>

    @if (session('status'))<p class="mt-4 rounded-lg bg-vault-wash px-4 py-3 text-sm text-vault">{{ session('status') }}</p>@endif
    @if (session('error'))<p class="mt-4 rounded-lg bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]">{{ session('error') }}</p>@endif
    @if ($errors->any())<p class="mt-4 rounded-lg bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]">{{ $errors->first() }}</p>@endif

    <h2 class="mt-8 text-lg font-bold text-ink">Waiting for your review</h2>
    @forelse ($pending as $booking)
        <article class="card mt-4 p-5">
            <p class="font-display font-bold text-ink">{{ $booking->customer->name }}</p>
            <p class="num text-sm text-muted">{{ $booking->listing->title }} · left {{ $booking->check_out_date->format('j M Y') }}</p>
            <details class="mt-3">
                <summary class="cursor-pointer text-sm font-semibold text-brand-on underline">Write a review</summary>
                <form method="POST" action="{{ route('host.guest-reviews.store', $booking) }}" class="mt-3 grid gap-3 sm:grid-cols-4">
                    @csrf
                    @foreach (['rating' => 'Overall', 'cleanliness' => 'Left it tidy', 'communication' => 'Communication', 'house_rules' => 'House rules'] as $field => $label)
                        <label class="block text-sm"><span class="label mb-1">{{ $label }}{{ $field === 'rating' ? ' *' : '' }}</span>
                            <select name="{{ $field }}" class="field" @required($field === 'rating')>
                                <option value="">{{ $field === 'rating' ? 'Choose' : 'Skip' }}</option>
                                @foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}">{{ $n }} ★</option>@endforeach
                            </select></label>
                    @endforeach
                    <label class="flex items-center gap-2 text-sm sm:col-span-4">
                        <input type="hidden" name="would_host_again" value="0">
                        <input type="checkbox" name="would_host_again" value="1" checked class="rounded border-line text-brand focus:ring-brand">
                        I would host this guest again</label>
                    <textarea name="comment" required minlength="20" maxlength="1500" rows="3" class="field sm:col-span-4"
                              placeholder="How was the stay? Arrival, respect for the place and neighbours, communication."></textarea>
                    <textarea name="private_feedback" maxlength="2000" rows="2" class="field sm:col-span-4"
                              placeholder="Only for our team (optional): anything that should not be public"></textarea>
                    <button class="btn btn-primary sm:col-span-4">Save review</button>
                </form>
            </details>
        </article>
    @empty
        <p class="mt-3 text-sm text-muted">Nothing waiting. Stays you can review appear here after check-out.</p>
    @endforelse

    @if ($given->isNotEmpty())
        <h2 class="mt-10 text-lg font-bold text-ink">Reviews you wrote</h2>
        @foreach ($given as $review)
            <article class="card mt-4 p-5">
                <p class="font-semibold text-ink">{{ $review->guest->name }} · <span class="num">★ {{ $review->rating }}</span></p>
                <p class="mt-1 text-sm text-muted">{{ $review->booking->listing->title }}</p>
                <p class="mt-2 text-sm">{{ $review->comment }}</p>
            </article>
        @endforeach
    @endif
</div>
@endsection
