<ul class="space-y-2 text-sm">
    @forelse ($files as $file)
        <li class="flex items-center justify-between gap-4 rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-700">
            <span class="truncate">{{ $file['name'] }}</span>
            @if ($file['url'])
                <a href="{{ $file['url'] }}" target="_blank" rel="noopener"
                   class="shrink-0 font-semibold text-primary-600 hover:underline">Open</a>
            @else
                <span class="shrink-0 text-gray-400">File missing</span>
            @endif
        </li>
    @empty
        <li class="text-gray-500">The guest uploaded no files.</li>
    @endforelse
</ul>
