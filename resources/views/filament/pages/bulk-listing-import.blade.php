<x-filament-panels::page>
    <form wire:submit="import" class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap items-center gap-3">
            <x-filament::button type="submit">Import listings</x-filament::button>
            <x-filament::button type="button" color="gray" wire:click="downloadTemplate">
                Download CSV template
            </x-filament::button>
            <span class="text-sm text-gray-500 dark:text-gray-400">
                Photos are optional: add a ZIP and list each listing's file names in the photos column. Without them, hosts add photos before a listing can go live.
            </span>
        </div>
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Category is one of:
            @foreach (\App\Enums\ListingCategory::cases() as $c)
                <code>{{ $c->value }}</code> ({{ $c->label() }}){{ $loop->last ? '.' : ',' }}
            @endforeach
            The names in brackets work too.
        </p>
    </form>

    @if ($summary)
        <div class="rounded-xl border border-gray-200 bg-white p-4 text-sm dark:border-gray-700 dark:bg-gray-900">
            <p class="font-semibold text-gray-950 dark:text-white">{{ $summary }}</p>

            @if ($errors)
                <p class="mt-3 font-medium text-danger-600">Skipped rows</p>
                <ul class="mt-1 space-y-1 text-gray-600 dark:text-gray-300">
                    @foreach ($errors as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
</x-filament-panels::page>
