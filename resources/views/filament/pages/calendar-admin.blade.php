<x-filament-panels::page>
    {{-- Feeds that are failing, across every listing --}}
    @if ($this->failingFeeds->isNotEmpty())
        <section class="rounded-xl bg-danger-50 p-5 ring-1 ring-danger-200 dark:bg-danger-500/10 dark:ring-danger-500/30">
            <h2 class="text-sm font-semibold text-danger-800 dark:text-danger-300">
                {{ $this->failingFeeds->count() }} calendar
                {{ Str::plural('feed', $this->failingFeeds->count()) }} need attention
            </h2>
            <p class="mt-1 text-sm text-danger-700 dark:text-danger-400">
                A feed that stops syncing is a double booking waiting to happen.
            </p>

            <ul class="mt-3 space-y-2">
                @foreach ($this->failingFeeds as $feed)
                    <li class="flex flex-wrap items-center gap-3 rounded-lg bg-white p-3 text-sm dark:bg-gray-800">
                        <div class="min-w-[14rem] flex-1">
                            <p class="font-medium">{{ $feed->listing?->title ?? 'Listing removed' }} — {{ $feed->name }}</p>
                            <p class="text-xs text-gray-500">
                                @if ($feed->last_error)
                                    {{ Str::limit($feed->last_error, 90) }}
                                @elseif ($feed->last_synced_at)
                                    Last synced {{ $feed->last_synced_at->diffForHumans() }}
                                @else
                                    Never synced
                                @endif
                            </p>
                        </div>
                        <x-filament::button size="sm" color="gray" wire:click="syncFeed({{ $feed->id }})">
                            Sync now
                        </x-filament::button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Pick a listing --}}
    <div class="rounded-xl bg-white p-5 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
        <label class="block">
            <span class="text-xs font-semibold uppercase tracking-wide text-gray-500">Property</span>
            <select wire:model.live="listingId"
                    class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-900">
                @foreach ($this->listings as $option)
                    <option value="{{ $option->id }}">{{ $option->city }} — {{ $option->title }}</option>
                @endforeach
            </select>
        </label>
    </div>

    @if ($this->listing)
        {{-- Feeds on this listing --}}
        @if ($this->listing->calendarFeeds->isNotEmpty())
            <section class="rounded-xl bg-white p-5 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <h2 class="text-sm font-semibold">Imported calendars</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    @foreach ($this->listing->calendarFeeds as $feed)
                        <li class="flex flex-wrap items-center gap-3">
                            <span class="min-w-[10rem] flex-1">
                                <span class="font-medium">{{ $feed->name }}</span>
                                <span class="text-gray-500">
                                    @if ($feed->last_error)
                                        — failing
                                    @elseif ($feed->last_synced_at)
                                        — {{ $feed->last_event_count }} events,
                                        checked {{ $feed->last_synced_at->diffForHumans() }}
                                    @else
                                        — not checked yet
                                    @endif
                                </span>
                            </span>
                            <x-filament::button size="sm" color="gray" wire:click="syncFeed({{ $feed->id }})">
                                Sync
                            </x-filament::button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- Force block --}}
        <section class="rounded-xl bg-white p-5 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
            <h2 class="text-sm font-semibold">Force block a range</h2>
            <p class="mt-1 text-sm text-gray-500">
                Takes nights off sale. Nights already sold are skipped, not overwritten.
            </p>

            <div class="mt-4 grid gap-3 sm:grid-cols-[1fr_1fr_2fr_auto]">
                <input type="date" wire:model="from"
                       class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-900">
                <input type="date" wire:model="to"
                       class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-900">
                <input type="text" wire:model="reason" placeholder="Why? This goes in the audit log"
                       class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-900">
                <x-filament::button wire:click="blockRange">Block</x-filament::button>
            </div>
            @error('reason') <p class="mt-2 text-sm text-danger-600">{{ $message }}</p> @enderror
            @error('to') <p class="mt-2 text-sm text-danger-600">{{ $message }}</p> @enderror
        </section>

        {{-- Six months --}}
        <section class="rounded-xl bg-white p-5 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
            <h2 class="text-sm font-semibold">{{ $this->listing->title }}</h2>

            <div class="mt-5 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (range(0, 5) as $offset)
                    @php
                        $month = \Carbon\CarbonImmutable::today()->startOfMonth()->addMonths($offset);
                        $lead = ($month->dayOfWeek + 6) % 7;
                    @endphp
                    <div>
                        <p class="text-sm font-medium">{{ $month->format('F Y') }}</p>

                        <div class="mt-2 grid grid-cols-7 gap-1 text-center text-[10px] text-gray-400">
                            @foreach (['M','T','W','T','F','S','S'] as $day)<span>{{ $day }}</span>@endforeach
                        </div>

                        <div class="mt-1 grid grid-cols-7 gap-1">
                            @for ($i = 0; $i < $lead; $i++)<span></span>@endfor

                            @for ($day = 1; $day <= $month->daysInMonth; $day++)
                                @php
                                    $date = $month->addDays($day - 1);
                                    $key = $date->toDateString();
                                    $night = $this->nights[$key] ?? null;
                                    $past = $date->isBefore(\Carbon\CarbonImmutable::today());
                                @endphp

                                @if ($past)
                                    <span class="grid h-8 place-items-center rounded text-xs text-gray-300">{{ $day }}</span>
                                @elseif ($night?->source === 'booking')
                                    <span class="grid h-8 cursor-help place-items-center rounded bg-success-500 text-xs font-semibold text-white"
                                          title="Sold — {{ $night->booking?->reference }}">{{ $day }}</span>
                                @elseif ($night)
                                    <button wire:click="release('{{ $key }}')"
                                            class="grid h-8 w-full place-items-center rounded text-xs
                                                {{ $night->source === 'ical'
                                                    ? 'bg-info-100 text-info-700 dark:bg-info-500/20 dark:text-info-300'
                                                    : 'bg-gray-200 text-gray-600 line-through dark:bg-gray-700 dark:text-gray-300' }}"
                                            title="{{ $night->source === 'ical'
                                                ? 'From '.($night->calendarFeed?->name ?? 'an imported calendar').' — click to release'
                                                : 'Blocked — click to open' }}">{{ $day }}</button>
                                @else
                                    <span class="grid h-8 place-items-center rounded ring-1 ring-gray-200 text-xs dark:ring-gray-700">{{ $day }}</span>
                                @endif
                            @endfor
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-5 flex flex-wrap gap-4 text-xs text-gray-500">
                <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded ring-1 ring-gray-300"></span> Free</span>
                <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-success-500"></span> Sold</span>
                <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-gray-300"></span> Blocked</span>
                <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded bg-info-200"></span> Imported</span>
            </div>

            <p class="mt-4 text-xs text-gray-500">
                A sold night cannot be freed here. Cancel the booking instead, so the guest is refunded and
                told why rather than finding out on arrival.
            </p>
        </section>
    @endif
</x-filament-panels::page>
