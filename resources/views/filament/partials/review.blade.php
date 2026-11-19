<div class="space-y-4 text-sm">
    <div class="flex flex-wrap gap-6">
        <div>
            <p class="text-gray-500 dark:text-gray-400">Overall</p>
            <p class="text-lg font-bold text-amber-500">{{ str_repeat('★', $review->rating) }}</p>
        </div>
        @foreach (['cleanliness' => 'Cleanliness', 'accuracy' => 'Accuracy', 'location' => 'Location', 'value' => 'Value'] as $field => $label)
            @if ($review->{$field})
                <div>
                    <p class="text-gray-500 dark:text-gray-400">{{ $label }}</p>
                    <p class="font-semibold">{{ $review->{$field} }} / 5</p>
                </div>
            @endif
        @endforeach
    </div>

    <div>
        <p class="text-gray-500 dark:text-gray-400">
            {{ $review->author?->name }} · {{ $review->created_at->format('j M Y') }}
            · booking {{ $review->booking?->reference }}
        </p>
        <p class="mt-2 whitespace-pre-line">{{ $review->comment }}</p>
    </div>

    @if ($review->host_reply)
        <div class="border-l-2 border-gray-200 pl-3 dark:border-gray-700">
            <p class="text-gray-500 dark:text-gray-400">Host reply</p>
            <p class="mt-1 whitespace-pre-line">{{ $review->host_reply }}</p>
        </div>
    @endif

    @unless ($review->is_published)
        <p class="rounded-lg bg-danger-50 px-3 py-2 text-danger-700 dark:bg-danger-500/10 dark:text-danger-300">
            Hidden: {{ $review->hidden_reason }}
        </p>
    @endunless
</div>
