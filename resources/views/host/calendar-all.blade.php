@extends('layouts.app')
@section('title', 'All your calendars')

@section('content')
<div class="mx-auto max-w-[1280px]">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-[26px] font-bold text-ink">All your places</h1>
            <p class="mt-1 text-sm text-muted">The next 60 nights. Scroll sideways for later dates.</p>
        </div>
        <a href="{{ route('host.calendar') }}" class="btn btn-outline text-sm">Calendar sync</a>
    </div>

    @if ($listings->isEmpty())
        <p class="card mt-7 p-10 text-center text-muted">You have no places yet.</p>
    @else
        <div class="card mt-6 overflow-x-auto">
            <table class="w-full border-collapse text-xs">
                <thead>
                    <tr>
                        <th class="sticky left-0 z-10 min-w-[12rem] bg-white p-3 text-left font-semibold text-ink">
                            Property
                        </th>
                        @foreach ($days as $day)
                            <th @class([
                                'num w-7 p-1 text-center font-normal',
                                'text-muted' => ! $day->isWeekend(),
                                'bg-shell text-ink' => $day->isWeekend(),
                            ])>
                                <span class="block text-[9px]">{{ $day->format('D')[0] }}</span>
                                {{ $day->day }}
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($listings as $listing)
                        <tr class="border-t border-line">
                            <td class="sticky left-0 z-10 bg-white p-3">
                                <a href="{{ route('host.listings.calendar', $listing) }}"
                                   class="font-semibold text-ink hover:underline">
                                    {{ Str::limit($listing->title, 24) }}
                                </a>
                                <span class="block text-[11px] text-muted">{{ $listing->city }}</span>
                            </td>

                            @foreach ($days as $day)
                                @php
                                    $night = $nights[$listing->id][$day->toDateString()] ?? null;
                                    $source = $night?->source;
                                @endphp
                                <td class="p-0.5">
                                    <span @class([
                                        'block h-7 rounded',
                                        'bg-brand' => $source === 'booking',
                                        'bg-clay' => $source === 'manual',
                                        'bg-shell' => $source === 'host_block',
                                        'bg-gov-wash' => $source === 'ical',
                                        'bg-line' => $source === 'preparation',
                                        'border border-line' => $night === null,
                                    ]) title="{{ $day->format('D j M') }} — {{ match ($source) {
                                        'booking' => 'Booked',
                                        'manual' => 'Reserved: '.($night->guest_name ?? ''),
                                        'host_block' => 'Blocked by you',
                                        'ical' => 'From a synced calendar',
                                        'preparation' => 'Turnaround night',
                                        default => 'Free',
                                    } }}"></span>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-5 flex flex-wrap items-center gap-5 text-xs text-muted">
            <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded border border-line"></span> Free</span>
            <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded bg-brand"></span> Booked</span>
            <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded bg-clay"></span> Your own reservation</span>
            <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded bg-shell"></span> Blocked</span>
            <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded bg-gov-wash"></span> Synced</span>
            <span class="flex items-center gap-2"><span class="h-3.5 w-3.5 rounded bg-line"></span> Turnaround</span>
        </div>
    @endif
</div>
@endsection
