@extends('layouts.app')
@section('title', 'Calendar sync')

@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="text-[26px] font-bold text-ink">Calendar sync</h1>
    <p class="mt-2 max-w-[62ch] text-[15px]">
        If you also list on Airbnb, Booking.com or anywhere else, connect those calendars here.
        We check them every hour and block the nights they have taken, so the same room cannot be
        sold twice.
    </p>

    @forelse ($listings as $listing)
        <section class="card mt-7 p-6">
            <div class="flex flex-wrap items-start gap-3">
                <div class="min-w-[14rem] flex-1">
                    <h2 class="font-bold text-ink">{{ $listing->title }}</h2>
                    <p class="num text-sm text-muted">
                        {{ $listing->nights->count() }} nights blocked from today
                    </p>
                </div>
                <span class="rounded-full bg-shell px-3 py-1 text-xs font-semibold">
                    {{ ucfirst(str_replace('_', ' ', $listing->status->value)) }}
                </span>
            </div>

            {{-- Our calendar, for the other platforms to read --}}
            <div class="mt-5 rounded-xl border border-line p-4">
                <p class="text-sm font-semibold text-ink">Your UrbanBNB calendar</p>
                <p class="mt-1 text-sm text-muted">
                    Paste this into Airbnb or Booking.com so they can see bookings made here.
                </p>
                <div class="mt-3 flex gap-2">
                    <input readonly value="{{ route('calendar.export', $listing->icalToken()) }}"
                           class="field num text-xs" onclick="this.select()">
                    <button type="button" class="btn btn-outline shrink-0 text-sm"
                            onclick="navigator.clipboard.writeText('{{ route('calendar.export', $listing->icalToken()) }}');
                                     this.textContent='Copied'">Copy</button>
                </div>
                <p class="mt-2 text-xs text-muted">
                    Anyone with this address can see which nights are taken, but nothing about who booked them.
                </p>
            </div>

            {{-- Calendars we read --}}
            <div class="mt-5">
                <p class="text-sm font-semibold text-ink">Calendars we are watching</p>

                @forelse ($listing->calendarFeeds as $feed)
                    <div class="mt-3 flex flex-wrap items-center gap-3 rounded-xl border border-line p-3">
                        <div class="min-w-[12rem] flex-1">
                            <p class="font-semibold text-ink">{{ $feed->name }}</p>
                            <p class="num text-xs {{ $feed->last_error ? 'text-[#B3261E]' : 'text-muted' }}">
                                @if ($feed->last_error)
                                    Failed {{ $feed->consecutive_failures }}×: {{ $feed->last_error }}
                                    @if ($feed->consecutive_failures > 1)
                                        <br>We are trying less often now. Fix the address and press Check now.
                                    @endif
                                @elseif ($feed->last_synced_at)
                                    {{ $feed->last_event_count }} events · checked {{ $feed->last_synced_at->diffForHumans() }}
                                    @if ($feed->nextDueAt())
                                        · next {{ $feed->nextDueAt()->diffForHumans() }}
                                    @endif
                                @else
                                    Not checked yet
                                @endif
                            </p>

                            <form method="POST" action="{{ route('host.calendar.interval', $feed) }}" class="mt-2">
                                @csrf
                                <label class="flex items-center gap-2 text-xs text-muted">
                                    Check every
                                    <select name="sync_interval_minutes" class="field w-auto py-1 text-xs" data-interval>
                                        @foreach ([15 => '15 minutes', 30 => '30 minutes', 60 => 'hour',
                                                   180 => '3 hours', 360 => '6 hours'] as $minutes => $label)
                                            <option value="{{ $minutes }}" @selected($feed->sync_interval_minutes === $minutes)>
                                                {{ $label }}
                                            </option>
                                        @endforeach
                                    </select>
                                </label>
                            </form>
                        </div>
                        <form method="POST" action="{{ route('host.calendar.sync', $feed) }}">@csrf
                            <button class="btn btn-outline px-3 py-2 text-sm">Check now</button>
                        </form>
                        <form method="POST" action="{{ route('host.calendar.destroy', $feed) }}"
                              onsubmit="return confirm('Remove this calendar? The nights it blocked go back on sale.')">
                            @csrf @method('DELETE')
                            <button class="btn btn-danger px-3 py-2 text-sm">Remove</button>
                        </form>
                    </div>
                @empty
                    <p class="mt-2 text-sm text-muted">None yet.</p>
                @endforelse

                <form method="POST" action="{{ route('host.calendar.store', $listing) }}"
                      class="mt-4 grid gap-3 sm:grid-cols-[10rem_1fr_auto]">
                    @csrf
                    <input name="name" required maxlength="80" placeholder="Airbnb" class="field">
                    <input name="url" required type="url" placeholder="https://www.airbnb.co.in/calendar/ical/....ics"
                           class="field num text-xs">
                    <input type="hidden" name="sync_interval_minutes" value="60">
                    <button class="btn btn-primary">Connect</button>
                </form>
                <p class="mt-2 text-xs text-muted">
                    On Airbnb: Calendar → Availability → Sync calendars → Export calendar.
                </p>
            </div>
        </section>
    @empty
        <p class="card mt-7 p-8 text-center text-muted">
            You have no places yet. <a href="{{ route('host.listings.create') }}" class="link-quiet">Add one</a>.
        </p>
    @endforelse
</div>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-interval]').forEach((select) => {
        let saved = select.value;
        select.addEventListener('change', async () => {
            const chosen = select.value;
            try {
                await instant.post(select.form.action, new FormData(select.form));
                saved = chosen;
            } catch (error) {
                if (select.value === chosen) select.value = saved;
                instant.notice(error.message);
            }
        });
    });
</script>
@endpush
