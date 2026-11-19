@php
    use Carbon\CarbonImmutable;

    $start = CarbonImmutable::today()->startOfMonth();
    $end = $start->addMonths(3)->endOfMonth();

    $taken = \App\Models\ListingNight::query()
        ->where('listing_id', $listing->id)
        ->whereBetween('night', [$start, $end])
        ->pluck('night')
        ->map(fn ($night) => CarbonImmutable::parse($night)->toDateString())
        ->flip();

    $months = collect(range(0, 2))->map(fn ($i) => $start->addMonths($i));
@endphp

<div class="border-t border-line py-8" id="availability">
    <div class="flex flex-wrap items-baseline justify-between gap-3">
        <h2 class="text-xl font-bold text-ink">When it is free</h2>
        <p class="text-sm text-muted" id="calendar-hint">Tap a date to start your stay</p>
    </div>

    <div class="mt-6 grid gap-8 sm:grid-cols-2 lg:grid-cols-3">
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

                <div class="mt-1 grid grid-cols-7 gap-1 text-center">
                    @for ($i = 0; $i < $lead; $i++)
                        <span></span>
                    @endfor

                    @for ($day = 1; $day <= $month->daysInMonth; $day++)
                        @php
                            $date = $first->addDays($day - 1);
                            $key = $date->toDateString();
                            $isPast = $date->isBefore(CarbonImmutable::today());
                            $isTaken = $taken->has($key);
                        @endphp

                        @if ($isPast || $isTaken)
                            <span @class([
                                'num grid h-9 place-items-center rounded-md text-xs',
                                'text-muted/40' => $isPast,
                                'text-muted line-through' => $isTaken && ! $isPast,
                            ])>{{ $day }}</span>
                        @else
                            <button type="button" data-date="{{ $key }}"
                                    class="cal-day num grid h-9 w-full place-items-center rounded-md border border-transparent
                                           bg-brand-wash text-xs font-semibold text-brand-on transition
                                           hover:border-brand hover:bg-brand hover:text-brand-on">
                                {{ $day }}
                            </button>
                        @endif
                    @endfor
                </div>
            </div>
        @endforeach
    </div>

    <p class="mt-5 flex flex-wrap items-center gap-4 text-xs text-muted">
        <span class="flex items-center gap-2"><span class="h-3 w-3 rounded bg-brand-wash"></span> Free</span>
        <span class="flex items-center gap-2"><span class="h-3 w-3 rounded bg-shell"></span> Taken</span>
        <span>Minimum stay {{ $listing->min_nights }} {{ Str::plural('night', $listing->min_nights) }}.</span>
    </p>
</div>

@push('scripts')
<script>
    (() => {
        const checkIn = document.getElementById('check-in');
        const checkOut = document.getElementById('check-out');
        const hint = document.getElementById('calendar-hint');
        const days = [...document.querySelectorAll('.cal-day')];
        if (!checkIn || !checkOut || days.length === 0) return;

        // Nights already taken, so a range cannot be dragged across a booking.
        const unavailable = new Set(
            @json($taken->keys()->values()->all())
        );
        const minNights = {{ max(1, (int) $listing->min_nights) }};
        let start = null;

        const paint = () => {
            const from = start ?? checkIn.value;
            const to = start ? null : checkOut.value;

            days.forEach((day) => {
                const date = day.dataset.date;
                const chosen = date === from || date === to;
                const between = from && to && date > from && date < to;

                day.classList.toggle('bg-brand', chosen || between);
                day.classList.toggle('text-brand-on', true);
                day.classList.toggle('bg-brand-wash', !chosen && !between);
                day.classList.toggle('ring-2', chosen);
                day.classList.toggle('ring-brand-deep', chosen);
            });
        };

        // A range is only valid if every night inside it is free.
        const rangeIsFree = (from, to) => {
            const cursor = new Date(from);
            const end = new Date(to);
            while (cursor < end) {
                if (unavailable.has(cursor.toISOString().slice(0, 10))) return false;
                cursor.setDate(cursor.getDate() + 1);
            }
            return true;
        };

        const nightsBetween = (from, to) =>
            Math.round((new Date(to) - new Date(from)) / 86400000);

        days.forEach((day) => {
            day.addEventListener('click', () => {
                const date = day.dataset.date;

                if (start === null || date <= start) {
                    start = date;
                    checkIn.value = date;
                    checkOut.value = '';
                    hint.textContent = 'Now pick your check-out date';
                    paint();
                    return;
                }

                if (!rangeIsFree(start, date)) {
                    hint.textContent = 'Something in that range is already booked. Pick a shorter stay.';
                    return;
                }

                if (nightsBetween(start, date) < minNights) {
                    hint.textContent = `This place has a ${minNights}-night minimum.`;
                    return;
                }

                checkIn.value = start;
                checkOut.value = date;
                start = null;
                hint.textContent = `${nightsBetween(checkIn.value, date)} nights selected`;
                paint();

                /*
                 * This is the GET quote form, not the booking form: submitting
                 * re-prices the stay and scrolls to the total. Nothing is
                 * reserved until the guest presses Reserve.
                 */
                const quoteForm = checkIn.closest('form');
                if (quoteForm && quoteForm.method.toLowerCase() === 'get') {
                    quoteForm.requestSubmit();
                }
            });
        });

        paint();
    })();
</script>
@endpush
