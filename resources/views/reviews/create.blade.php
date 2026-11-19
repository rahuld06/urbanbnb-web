@extends('layouts.app')
@section('title', 'Review your stay')

@section('content')
<div class="mx-auto max-w-xl">
    <h1 class="text-[26px] font-bold text-ink">How was {{ $booking->listing->title }}?</h1>
    <p class="mt-2 text-[15px]">
        You stayed {{ $booking->check_in_date->format('j M') }} to
        {{ $booking->check_out_date->format('j M Y') }}. Your review helps the next guest decide,
        so please be specific and fair.
    </p>

    <form method="POST" action="{{ route('reviews.store', $booking) }}" class="glass mt-7 space-y-6 rounded-xl p-6">
        @csrf

        <fieldset>
            <legend class="label mb-2">Overall</legend>
            <div class="flex gap-2" role="radiogroup">
                @for ($i = 1; $i <= 5; $i++)
                    <label class="cursor-pointer">
                        <input type="radio" name="rating" value="{{ $i }}" class="peer sr-only"
                               @checked(old('rating') == $i) required>
                        <span class="grid h-12 w-12 place-items-center rounded-xl border border-line text-lg font-bold
                                     peer-checked:border-brand peer-checked:bg-brand peer-checked:text-brand-on
                                     hover:border-ink">{{ $i }}</span>
                    </label>
                @endfor
            </div>
            <p class="mt-2 text-xs text-muted">1 is poor, 5 is excellent.</p>
        </fieldset>

        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ([
                'cleanliness' => 'Cleanliness',
                'accuracy' => 'Matched the listing',
                'check_in' => 'Check-in',
                'communication' => 'Communication',
                'location' => 'Location',
                'value' => 'Value for money',
            ] as $field => $label)
                <label class="block">
                    <span class="label mb-1">{{ $label }}</span>
                    <select name="{{ $field }}" class="field">
                        <option value="">Skip</option>
                        @for ($i = 5; $i >= 1; $i--)
                            <option value="{{ $i }}" @selected(old($field) == $i)>{{ $i }}</option>
                        @endfor
                    </select>
                </label>
            @endforeach
        </div>

        <label class="block">
            <span class="label mb-1">Your review</span>
            <textarea name="comment" rows="6" required minlength="20" maxlength="2000"
                      class="field" placeholder="What was the place like? What would the next guest want to know?">{{ old('comment') }}</textarea>
            <span class="mt-1 block text-xs text-muted">
                At least a couple of sentences. This appears publicly with your first name.
            </span>
        </label>

        <label class="block">
            <span class="label mb-1">Private note to the host (optional)</span>
            <textarea name="private_feedback" rows="3" maxlength="2000" class="field"
                      placeholder="Anything you would rather say quietly than in public.">{{ old('private_feedback') }}</textarea>
            <span class="mt-1 block text-xs text-muted">
                Only the host and our support team see this. It is never published.
            </span>
        </label>

        <div class="flex items-center gap-3">
            <button class="btn btn-primary">Publish review</button>
            <a href="{{ route('trips') }}" class="text-sm font-semibold underline">Not now</a>
        </div>
    </form>
</div>
@endsection
