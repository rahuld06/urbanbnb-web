@extends('layouts.app')
@section('title', 'Calendar — '.$listing->title)

@section('content')
<div class="mx-auto max-w-5xl">
    <a href="{{ route('host.listings') }}" class="link-quiet text-sm">← Your places</a>

    <div class="mt-3 flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[26px] font-bold text-ink">{{ $listing->title }}</h1>
            <p class="mt-1 text-sm text-muted">
                Click a date to block or open it. Nights with a paid booking cannot be blocked here.
            </p>
        </div>
        <a href="{{ route('host.calendar.all') }}" class="btn btn-outline text-sm">All properties</a>
        <a href="{{ route('host.calendar') }}" class="btn btn-outline text-sm">Calendar sync</a>
    </div>

    {{-- Bulk range --}}
    <div class="card mt-6 p-5">
        <p class="font-semibold text-ink">Block or open a range</p>
        <div class="mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_auto_auto]">
            <label class="block">
                <span class="label mb-1">From</span>
                <input form="block-form" type="date" name="from" required class="field num"
                       min="{{ now()->toDateString() }}">
            </label>
            <label class="block">
                <span class="label mb-1">To</span>
                <input form="block-form" type="date" name="to" required class="field num"
                       min="{{ now()->toDateString() }}">
            </label>
            <div class="flex items-end">
                <button form="block-form" class="btn btn-primary w-full">Block</button>
            </div>
            <div class="flex items-end">
                <button form="unblock-form" class="btn btn-outline w-full">Open</button>
            </div>
        </div>

        <form id="block-form" method="POST" action="{{ route('host.calendar.block', $listing) }}">@csrf</form>
        <form id="unblock-form" method="POST" action="{{ route('host.calendar.unblock', $listing) }}">
            @csrf
            <input type="hidden" name="from" id="unblock-from">
            <input type="hidden" name="to" id="unblock-to">
        </form>
    </div>

    {{-- A reservation taken outside UrbanBNB --}}
    <div class="card mt-4 p-5">
        <p class="font-semibold text-ink">Add your own reservation</p>
        <p class="mt-1 text-sm text-muted">
            For a guest who booked you directly. This holds the dates with a name on them. No money moves
            through UrbanBNB and no payout is owed, because the booking did not happen here.
        </p>

        <form method="POST" action="{{ route('host.calendar.reserve', $listing) }}"
              class="mt-4 grid gap-3 sm:grid-cols-[1fr_1fr_1.2fr_1fr_auto]">
            @csrf
            <label class="block">
                <span class="label mb-1">Arrives</span>
                <input type="date" name="from" required class="field num" min="{{ now()->toDateString() }}">
            </label>
            <label class="block">
                <span class="label mb-1">Leaves</span>
                <input type="date" name="to" required class="field num" min="{{ now()->addDay()->toDateString() }}">
            </label>
            <label class="block">
                <span class="label mb-1">Guest name</span>
                <input name="guest_name" required maxlength="120" class="field" placeholder="Ritu Sharma">
            </label>
            <label class="block">
                <span class="label mb-1">Note (optional)</span>
                <input name="note" maxlength="120" class="field" placeholder="Paid cash">
            </label>
            <div class="flex items-end">
                <button class="btn btn-outline w-full">Reserve</button>
            </div>
        </form>
    </div>

    {{-- Six months --}}
    @php
        $blockedNight = 'bg-shell font-semibold text-muted line-through hover:bg-line';
        $freeNight = 'border border-line hover:border-ink hover:bg-brand-wash';
    @endphp
    <div class="mt-7 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($months as $month)
            @php
                $first = $month->startOfMonth();
                $lead = ($first->dayOfWeek + 6) % 7;   // Monday first
            @endphp
            <div>
                <p class="font-semibold text-ink">{{ $month->format('F Y') }}</p>

                <div class="mt-3 grid grid-cols-7 gap-1 text-center text-[11px] text-muted">
                    @foreach (['M', 'T', 'W', 'T', 'F', 'S', 'S'] as $label)
                        <span>{{ $label }}</span>
                    @endforeach
                </div>

                <div class="mt-1 grid grid-cols-7 gap-1">
                    @for ($i = 0; $i < $lead; $i++)
                        <span></span>
                    @endfor

                    @for ($day = 1; $day <= $month->daysInMonth; $day++)
                        @php
                            $date = $first->addDays($day - 1);
                            $key = $date->toDateString();
                            $night = $nights[$key] ?? null;
                            $isPast = $date->isBefore(\Carbon\CarbonImmutable::today());
                            $source = $night?->source;
                        @endphp

                        @if ($isPast)
                            <span class="num grid h-9 place-items-center rounded-md text-xs text-muted/40">{{ $day }}</span>
                        @elseif ($source === 'booking')
                            <span class="num grid h-9 place-items-center rounded-md bg-brand text-xs font-bold text-brand-on"
                                  title="Booked: {{ $night->booking?->reference }}">{{ $day }}</span>
                        @elseif ($source === 'ical')
                            <span class="num grid h-9 place-items-center rounded-md bg-gov-wash text-xs font-semibold text-gov"
                                  title="Blocked by an imported calendar">{{ $day }}</span>
                        @elseif ($source === 'manual')
                            <form method="POST" action="{{ route('host.calendar.toggle', $listing) }}">
                                @csrf
                                <input type="hidden" name="night" value="{{ $key }}">
                                <button class="num grid h-9 w-full place-items-center rounded-md bg-clay text-xs font-bold text-white"
                                        title="Your reservation: {{ $night->guest_name }}{{ $night->label ? ' — '.$night->label : '' }}. Click to release.">
                                    {{ $day }}
                                </button>
                            </form>
                        @elseif ($source === 'preparation')
                            <span class="num grid h-9 place-items-center rounded-md bg-line text-xs text-muted"
                                  title="Turnaround night after a checkout">{{ $day }}</span>
                        @else
                            <form method="POST" action="{{ route('host.calendar.toggle', $listing) }}"
                                  data-night="{{ $source === 'host_block' ? 'blocked' : 'free' }}">
                                @csrf
                                <input type="hidden" name="night" value="{{ $key }}">
                                <button class="num grid h-9 w-full place-items-center rounded-md text-xs transition {{ $source === 'host_block' ? $blockedNight : $freeNight }}"
                                        title="{{ $source === 'host_block' ? 'Blocked by you — click to open' : 'Free — click to block' }}">
                                    {{ $day }}
                                </button>
                            </form>
                        @endif
                    @endfor
                </div>
            </div>
        @endforeach
    </div>

    <div class="mt-8 flex flex-wrap items-center gap-5 text-xs text-muted">
        <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded border border-line"></span> Free</span>
        <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded bg-brand"></span> Booked</span>
        <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded bg-shell"></span> Blocked by you</span>
        <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded bg-clay"></span> Your own reservation</span>
        <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded bg-line"></span> Turnaround</span>
        <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded bg-gov-wash"></span> From a synced calendar</span>
    </div>
</div>

@push('scripts')
<script>
    // The two range forms share one pair of date inputs.
    document.getElementById('unblock-form').addEventListener('submit', (event) => {
        const block = document.getElementById('block-form');
        document.getElementById('unblock-from').value = block.querySelector('[name=from]').value;
        document.getElementById('unblock-to').value = block.querySelector('[name=to]').value;

        if (!document.getElementById('unblock-from').value) {
            event.preventDefault();
            alert('Pick a from and to date first.');
        }
    });
</script>
@endpush
@endsection

@push('scripts')
<script>
    // Blocking and opening a night. Releasing your own reservation still reloads the page.
    document.querySelectorAll('[data-night]').forEach((form) => {
        const button = form.querySelector('button');
        const blockedClasses = @js($blockedNight).split(' ');
        const freeClasses = @js($freeNight).split(' ');

        const flip = instant.toggle(form.dataset.night === 'blocked', (blocked) => {
            button.classList.remove(...(blocked ? freeClasses : blockedClasses));
            button.classList.add(...(blocked ? blockedClasses : freeClasses));
            button.title = blocked ? 'Blocked by you — click to open' : 'Free — click to block';
        }, async () => (await instant.post(form.action, new FormData(form))).blocked);

        form.addEventListener('submit', (event) => { event.preventDefault(); flip(); });
    });
</script>
@endpush
