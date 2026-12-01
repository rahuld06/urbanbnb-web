<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        {{-- The story --}}
        <div>
            <h2 class="text-base font-semibold">Timeline</h2>

            <ol class="mt-4 space-y-0">
                @forelse ($events as $event)
                    <li class="relative flex gap-4 pb-6 last:pb-0">
                        <span class="absolute left-[7px] top-5 h-full w-px bg-gray-200 last:hidden dark:bg-gray-700"></span>
                        <span @class([
                            'relative mt-1.5 h-3.5 w-3.5 shrink-0 rounded-full ring-4 ring-white dark:ring-gray-900',
                            'bg-primary-500' => $event['kind'] === 'booking',
                            'bg-success-500' => $event['kind'] === 'money',
                            'bg-gray-400' => $event['kind'] === 'message',
                            'bg-danger-500' => $event['kind'] === 'risk',
                            'bg-warning-500' => $event['kind'] === 'staff',
                            'bg-info-500' => $event['kind'] === 'review',
                        ])></span>
                        <div class="min-w-0 flex-1">
                            <p class="text-sm font-medium">{{ $event['title'] }}</p>
                            @if ($event['detail'])
                                <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">{{ $event['detail'] }}</p>
                            @endif
                            <p class="mt-0.5 text-xs text-gray-400">
                                {{ $event['at']->format('j M Y, H:i') }} · {{ $event['at']->diffForHumans() }}
                            </p>
                        </div>
                    </li>
                @empty
                    <p class="text-sm text-gray-500">Nothing recorded yet.</p>
                @endforelse
            </ol>
        </div>

        {{-- The facts --}}
        <aside class="space-y-4 text-sm">
            <div class="rounded-lg bg-white p-4 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <p class="font-semibold">{{ $record->listing->title }}</p>
                <p class="text-gray-500">{{ $record->listing->city }}</p>
                <dl class="mt-3 space-y-2 text-gray-600 dark:text-gray-300">
                    <div><dt class="text-xs text-gray-500">Stay</dt>
                        <dd>{{ $record->check_in_date->format('j M') }} –
                            {{ $record->check_out_date->format('j M Y') }}
                            ({{ $record->nights }} nights)</dd></div>
                    <div><dt class="text-xs text-gray-500">Guests</dt><dd>{{ $record->guests_count }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Status</dt>
                        <dd>{{ str($record->status->value)->replace('_', ' ')->headline() }}</dd></div>
                </dl>
            </div>

            <div class="rounded-lg bg-white p-4 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <p class="font-semibold">People</p>
                <p class="mt-2 text-gray-600 dark:text-gray-300">Guest: {{ $record->customer?->name }}</p>
                <p class="text-xs text-gray-500">{{ $record->customer?->email }}</p>
                <p class="mt-2 text-gray-600 dark:text-gray-300">Host: {{ $record->host?->name }}</p>
                <p class="text-xs text-gray-500">{{ $record->host?->email }}</p>
            </div>

            @if ($escrow = $record->escrowTransaction)
                <div class="rounded-lg bg-white p-4 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                    <p class="font-semibold">Money</p>
                    <dl class="mt-2 space-y-1 text-gray-600 dark:text-gray-300">
                        <div class="flex justify-between"><dt>Payment</dt>
                            <dd>{{ $record->paymentStatusLabel() }}</dd></div>
                        <div class="flex justify-between"><dt>{{ $record->isPaid() ? 'Guest paid' : 'Booking total' }}</dt>
                            <dd>₹{{ number_format($escrow->gross_amount_minor / 100, 2) }}</dd></div>
                        <div class="flex justify-between"><dt>Commission</dt>
                            <dd>₹{{ number_format($escrow->platform_commission_minor / 100, 2) }}</dd></div>
                        <div class="flex justify-between"><dt>Host payout</dt>
                            <dd>₹{{ number_format($escrow->host_payout_minor / 100, 2) }}</dd></div>
                        <div class="flex justify-between border-t border-gray-200 pt-1 dark:border-gray-700">
                            <dt>State</dt>
                            <dd>{{ str($escrow->status->value)->replace('_', ' ')->headline() }}</dd></div>
                    </dl>
                    <a href="{{ \App\Filament\Resources\EscrowTransactionResource::getUrl() }}?tableSearch={{ $escrow->reference }}"
                       class="mt-3 inline-block text-xs text-primary-600 underline dark:text-primary-400">
                        Open in the ledger
                    </a>
                </div>
            @endif

            {{-- What the guest agreed to, and what cancelling would pay back now --}}
            <div class="rounded-lg bg-white p-4 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <p class="font-semibold">Terms of this booking</p>
                <dl class="mt-2 space-y-2 text-gray-600 dark:text-gray-300">
                    <div><dt class="text-xs text-gray-500">Booked</dt><dd>{{ $terms['room'] ?? 'Whole place' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Cancellation policy</dt><dd>{{ $terms['policy'] ?? '—' }}</dd></div>
                    @if (! empty($terms['refund_now']))
                        <div><dt class="text-xs text-gray-500">If the guest cancelled now</dt>
                            <dd class="font-medium">{{ $terms['refund_now'] }} back</dd></div>
                    @endif
                    @if (! empty($terms['refunded']))
                        <div><dt class="text-xs text-gray-500">Cancellation</dt><dd>{{ $terms['refunded'] }}</dd></div>
                    @endif
                    @if (! empty($terms['extra_guests']))
                        <div><dt class="text-xs text-gray-500">Extra guests</dt><dd>{{ $terms['extra_guests'] }}</dd></div>
                    @endif
                    @if (! empty($terms['deposit']))
                        <div><dt class="text-xs text-gray-500">Security deposit</dt><dd>{{ $terms['deposit'] }}</dd>
                            <a href="{{ \App\Filament\Resources\SecurityDepositResource::getUrl() }}?tableSearch={{ $record->escrowTransaction?->reference }}"
                               class="text-xs text-primary-600 underline dark:text-primary-400">Open in deposits</a></div>
                    @endif
                </dl>
            </div>
        </aside>
    </div>
    {{-- What the guest found at check-in and the host found at check-out. --}}
    @foreach ($record->inspections()->with('user')->get() as $inspection)
        <div class="mt-6 rounded-lg bg-white p-4 text-sm ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
            <p class="font-semibold">{{ $inspection->kind === 'check_in' ? 'Check-in (room check by guest)' : 'Check-out (inspection by host)' }}
                · {{ $inspection->user?->name }} · {{ $inspection->created_at?->timezone('Asia/Kolkata')->format('j M Y, g:i a') }}
                · <span class="{{ $inspection->all_ok ? 'text-success-600' : 'text-danger-600' }}">{{ $inspection->all_ok ? 'All in order' : 'Problems reported' }}</span></p>
            <ul class="mt-2 space-y-1">
                @foreach ($inspection->checklist as $item)
                    <li>{{ $item['ok'] ? '✓' : '✗' }} {{ $item['label'] }}</li>
                @endforeach
            </ul>
            @if ($inspection->notes) <p class="mt-2 text-gray-600 dark:text-gray-300">Note: {{ $inspection->notes }}</p> @endif
            @if ($urls = $inspection->photoUrls())
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($urls as $url)
                        <a href="{{ $url }}" target="_blank" rel="noopener"><img src="{{ $url }}" alt="Inspection photo" class="h-20 w-28 rounded object-cover"></a>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
</x-filament-panels::page>
