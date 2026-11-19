<div class="max-h-[60vh] space-y-3 overflow-y-auto text-sm">
    @forelse ($thread?->messages ?? [] as $message)
        <div @class([
            'rounded-lg p-3',
            'bg-gray-50 dark:bg-gray-800' => ! $message->isFlagged(),
            'bg-danger-50 ring-1 ring-danger-200 dark:bg-danger-500/10' => $message->isFlagged(),
            'ring-2 ring-primary-500' => $message->id === $highlight,
        ])>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                {{ $message->is_system ? 'UrbanBNB' : ($message->sender?->name ?? 'Deleted user') }}
                · {{ $message->created_at->format('j M Y, g:ia') }}
                @if ($message->isFlagged())
                    · <span class="font-semibold text-danger-600">
                        {{ collect($message->flags)->map(fn ($f) => str($f)->headline())->join(', ') }}
                    </span>
                @endif
            </p>
            <p class="mt-1 whitespace-pre-line">{{ $message->body }}</p>
        </div>
    @empty
        <p class="text-gray-500">This conversation is empty.</p>
    @endforelse
</div>
