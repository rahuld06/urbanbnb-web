<x-filament-panels::page>
    <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-3">
            @foreach ($record->messages as $message)
                <div @class([
                    'rounded-lg p-4',
                    'bg-white ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700' => ! $message->is_staff && ! $message->is_internal,
                    'bg-primary-50 ring-1 ring-primary-200 dark:bg-primary-500/10' => $message->is_staff && ! $message->is_internal,
                    'bg-warning-50 ring-1 ring-warning-300 dark:bg-warning-500/10' => $message->is_internal,
                ])>
                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        {{ $message->sender?->name ?? 'Deleted user' }}
                        · {{ $message->created_at->format('j M Y, g:ia') }}
                        @if ($message->is_internal)
                            · <span class="font-semibold text-warning-600">Internal note</span>
                        @endif
                    </p>
                    <p class="mt-2 whitespace-pre-line text-sm">{{ $message->body }}</p>

                    @if ($message->attachments->isNotEmpty())
                        <ul class="mt-3 space-y-1 border-t border-gray-200 pt-3 text-sm dark:border-gray-700">
                            @foreach ($message->attachments as $file)
                                <li>
                                    <a href="{{ route('tickets.attachment', $file) }}" target="_blank"
                                       class="text-primary-600 underline dark:text-primary-400">
                                        {{ $file->original_name }} ({{ $file->humanSize() }})
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        </div>

        <aside class="space-y-4 text-sm">
            <div class="rounded-lg bg-white p-4 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <p class="font-semibold">Ticket</p>
                <dl class="mt-3 space-y-2 text-gray-600 dark:text-gray-300">
                    <div><dt class="text-xs text-gray-500">Status</dt><dd>{{ $record->status->label() }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Priority</dt><dd>{{ ucfirst($record->priority) }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Category</dt><dd>{{ $record->category->label() }}</dd></div>
                    <div><dt class="text-xs text-gray-500">Assigned</dt><dd>{{ $record->assignee?->name ?? 'Nobody' }}</dd></div>
                    <div><dt class="text-xs text-gray-500">First reply</dt>
                        <dd>{{ $record->first_responded_at?->diffForHumans() ?? 'Not yet' }}</dd></div>
                </dl>
            </div>

            <div class="rounded-lg bg-white p-4 ring-1 ring-gray-200 dark:bg-gray-800 dark:ring-gray-700">
                <p class="font-semibold">Customer</p>
                <p class="mt-2 text-gray-600 dark:text-gray-300">{{ $record->user->name }}</p>
                <p class="text-gray-500">{{ $record->user->email }}</p>
                @if ($record->booking)
                    <p class="mt-3 text-xs text-gray-500">Booking</p>
                    <p class="text-gray-600 dark:text-gray-300">
                        {{ $record->booking->reference }} — {{ $record->booking->listing->title }}
                    </p>
                @endif
            </div>
        </aside>
    </div>
</x-filament-panels::page>
