<x-filament-widgets::widget>
    @php($testing = $this->isTesting())

    <div @class([
        'rounded-xl border p-5',
        'border-amber-300 bg-amber-50 dark:border-amber-500/40 dark:bg-amber-500/10' => $testing,
        'border-success-300 bg-success-50 dark:border-success-500/40 dark:bg-success-500/10' => ! $testing,
    ])>
        <div class="flex flex-wrap items-start gap-4">
            <div class="min-w-[18rem] flex-1">
                <p @class([
                    'text-base font-bold',
                    'text-amber-900 dark:text-amber-200' => $testing,
                    'text-success-900 dark:text-success-200' => ! $testing,
                ])>
                    {{ $testing ? 'Testing mode' : 'Live' }}
                </p>

                <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                    @if ($testing)
                        Every page on the public site carries a banner saying this is a test and that
                        bookings and payments are not real.
                    @else
                        No banner is shown. Visitors will treat this as a real service, so bookings,
                        payments and payouts should all be working.
                    @endif
                </p>

                @if (! $testing && $this->onTestKeys())
                    <p class="mt-3 rounded-lg bg-danger-50 px-3 py-2 text-sm font-medium text-danger-700 dark:bg-danger-500/10 dark:text-danger-300">
                        The site says live but Razorpay is still on test keys. Guests would see a real
                        checkout while no money actually moves. Switch back to testing, or put live keys in .env.
                    </p>
                @endif
            </div>

            <div class="flex items-center gap-2">
                <x-filament::button
                    wire:click="setMode('testing')"
                    :color="$testing ? 'warning' : 'gray'"
                    :outlined="! $testing"
                    icon="heroicon-o-beaker">
                    Testing
                </x-filament::button>

                <x-filament::button
                    wire:click="setMode('live')"
                    wire:confirm="Going live removes the testing banner from every page. Visitors will treat this as a real service. Continue?"
                    :color="$testing ? 'gray' : 'success'"
                    :outlined="$testing"
                    icon="heroicon-o-globe-alt">
                    Live
                </x-filament::button>
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
