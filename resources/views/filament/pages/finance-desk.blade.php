<x-filament-panels::page>
    @php
        $position = $this->getPosition();
        $checks = $this->getChecks();
        $tax = $this->getTaxSummary();
        $inr = fn (int $minor) => '₹'.number_format($minor / 100, 2);
    @endphp

    {{-- What we are holding --}}
    <div class="grid gap-4 sm:grid-cols-4">
        <div class="rounded-xl bg-warning-50 p-5 ring-1 ring-warning-200 dark:bg-warning-500/10 dark:ring-warning-500/30">
            <p class="text-xs font-semibold uppercase tracking-wide text-warning-700 dark:text-warning-300">
                Protection balance
            </p>
            <p class="mt-2 text-2xl font-bold text-warning-900 dark:text-warning-100">{{ $inr($position['gross']) }}</p>
            <p class="mt-1 text-xs text-warning-700 dark:text-warning-300">
                {{ $position['count'] }} transactions. Guest money, not ours.
            </p>
        </div>

        <div class="rounded-xl bg-white p-5 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Owed to hosts</p>
            <p class="mt-2 text-2xl font-bold">{{ $inr($position['owed_hosts']) }}</p>
            <p class="mt-1 text-xs text-gray-500">liability on the balance sheet</p>
        </div>

        <div class="rounded-xl bg-white p-5 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Fees not yet earned</p>
            <p class="mt-2 text-2xl font-bold">{{ $inr($position['unearned']) }}</p>
            <p class="mt-1 text-xs text-gray-500">ours once the stay completes</p>
        </div>

        <div class="rounded-xl bg-white p-5 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Bank account should hold</p>
            <p class="mt-2 text-2xl font-bold">{{ $inr($position['gross']) }}</p>
            <p class="mt-1 text-xs text-gray-500">at least this, or something is wrong</p>
        </div>
    </div>

    {{-- Reconciliation --}}
    <section class="mt-6 rounded-xl bg-white p-6 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
        <h2 class="text-base font-semibold">Reconciliation</h2>

        <ul class="mt-4 space-y-3">
            @foreach ($checks as $check)
                <li class="flex items-start gap-3">
                    <span @class([
                        'mt-0.5 grid h-5 w-5 shrink-0 place-items-center rounded-full text-xs font-bold text-white',
                        'bg-success-500' => $check['ok'],
                        'bg-danger-500' => ! $check['ok'],
                    ])>{{ $check['ok'] ? '✓' : '!' }}</span>
                    <div>
                        <p class="text-sm font-medium">{{ $check['label'] }}</p>
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $check['detail'] }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Tax --}}
    <section class="mt-6 rounded-xl bg-white p-6 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-semibold">Tax, {{ $tax['from']->format('F Y') }}</h2>

            <div class="flex items-center gap-2">
                <input type="month" wire:model.live="period"
                       class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-900">
                <x-filament::button wire:click="exportTax" size="sm" icon="heroicon-o-arrow-down-tray">
                    Export CSV
                </x-filament::button>
            </div>
        </div>

        <div class="mt-5 grid gap-4 sm:grid-cols-3 lg:grid-cols-5">
            <div>
                <p class="text-xs text-gray-500">Invoices issued</p>
                <p class="mt-1 text-xl font-bold">{{ number_format($tax['invoice_count']) }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-500">Platform fees (taxable)</p>
                <p class="mt-1 text-xl font-bold">{{ $inr($tax['taxable']) }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-500">GST collected @ {{ $tax['gst_rate'] }}%</p>
                <p class="mt-1 text-xl font-bold">{{ $inr($tax['gst']) }}</p>
            </div>
            <div>
                <p class="text-xs text-gray-500">Credit notes</p>
                <p class="mt-1 text-xl font-bold">−{{ $inr($tax['credit_gst']) }}</p>
                <p class="text-xs text-gray-500">{{ $tax['credit_count'] }} issued</p>
            </div>
            <div>
                <p class="text-xs text-gray-500">Net GST payable</p>
                <p class="mt-1 text-xl font-bold text-primary-600 dark:text-primary-400">{{ $inr($tax['net_gst']) }}</p>
            </div>
        </div>

        <div class="mt-5 rounded-lg bg-danger-50 p-4 dark:bg-danger-500/10">
            <p class="text-sm font-semibold text-danger-800 dark:text-danger-300">
                TCS under section 194-O: {{ $inr($tax['tcs_estimate']) }} — not implemented
            </p>
            <p class="mt-1 text-sm text-danger-700 dark:text-danger-300">
                1% of {{ $inr($tax['host_gross']) }} paid to hosts this month. This figure is an estimate shown
                for awareness only. Nothing is being withheld or filed. Confirm the treatment with a CA before
                the next payout run.
            </p>
        </div>
    </section>

    <p class="mt-4 text-xs text-gray-500">
        GST applies to the platform's own fee, not to the room rate, which is the host's supply.
        Figures come from issued invoices, which are immutable; corrections appear as credit notes.
    </p>
</x-filament-panels::page>
