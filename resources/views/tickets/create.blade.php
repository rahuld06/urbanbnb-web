@extends('layouts.app')
@section('title', 'Open a support ticket')

@section('content')
<div class="mx-auto max-w-2xl">
    <h1 class="text-[26px] font-bold text-ink">Tell us what happened</h1>
    <p class="mt-2 text-[15px]">
        The more specific you are, the fewer times we have to ask. If it is about a stay, pick the
        booking so we can see the payment and the host from our side.
    </p>

    <form method="POST" action="{{ route('tickets.store') }}" enctype="multipart/form-data" class="card mt-7 space-y-5 p-6">
        @csrf

        <label class="block">
            <span class="label mb-1">What is it about?</span>
            <select name="category" required class="field">
                @foreach ($categories as $category)
                    <option value="{{ $category->value }}" @selected(old('category') === $category->value)>
                        {{ $category->label() }}
                    </option>
                @endforeach
            </select>
        </label>

        @if ($bookings->isNotEmpty())
            <label class="block">
                <span class="label mb-1">Which booking? (optional)</span>
                <select name="booking_id" class="field">
                    <option value="">Not about a booking</option>
                    @foreach ($bookings as $booking)
                        <option value="{{ $booking->id }}" @selected((string) old('booking_id', $selected) === (string) $booking->id)>
                            {{ $booking->reference }} — {{ $booking->listing->title }}
                            ({{ $booking->check_in_date->format('j M Y') }})
                        </option>
                    @endforeach
                </select>
            </label>
        @endif

        <label class="block">
            <span class="label mb-1">Subject</span>
            <input name="subject" required minlength="5" maxlength="160" class="field"
                   value="{{ old('subject') }}" placeholder="Hot water not working on the first night">
        </label>

        <label class="block">
            <span class="label mb-1">What happened?</span>
            <textarea name="body" rows="6" required minlength="20" maxlength="5000" class="field"
                      placeholder="What you expected, what you found, and when.">{{ old('body') }}</textarea>
        </label>

        <label class="block">
            <span class="label mb-1">Photos or documents (optional)</span>
            <input type="file" name="files[]" multiple accept="image/*,.pdf" class="field py-2 text-sm">
            <span class="mt-1 block text-xs text-muted">
                Up to 5 files, 10 MB each. Photos of the problem help most. Only our support team sees these.
            </span>
        </label>

        <div class="rounded-xl bg-vault-wash px-4 py-3 text-sm text-vault">
            <p class="font-semibold">If you are in danger, call the police on 112 first.</p>
            <p class="mt-0.5">Tell us afterwards. We can move you and hold the payment, but we cannot reach you quickly.</p>
        </div>

        <button class="btn btn-primary w-full justify-center">Open the ticket</button>
    </form>
</div>
@endsection
