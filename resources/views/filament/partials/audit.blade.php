<div class="space-y-4 text-sm">
    <dl class="grid grid-cols-2 gap-3">
        <div><dt class="text-xs text-gray-500">When</dt>
            <dd>{{ $entry->created_at->format('j M Y, H:i:s') }}</dd></div>
        <div><dt class="text-xs text-gray-500">Who</dt>
            <dd>{{ $entry->actor?->name ?? 'System' }}
                @if ($entry->actor_role)
                    <span class="text-gray-500">({{ str($entry->actor_role)->headline() }})</span>
                @endif
            </dd></div>
        <div><dt class="text-xs text-gray-500">On</dt>
            <dd>{{ $entry->entity_label ?? '—' }}
                @if ($entry->entity_type)
                    <span class="text-gray-500">{{ class_basename($entry->entity_type) }} #{{ $entry->entity_id }}</span>
                @endif
            </dd></div>
        <div><dt class="text-xs text-gray-500">From</dt>
            <dd>{{ $entry->ip ?? '—' }}</dd></div>
    </dl>

    @if ($entry->reason)
        <div>
            <p class="text-xs text-gray-500">Reason given</p>
            <p class="mt-1 whitespace-pre-line">{{ $entry->reason }}</p>
        </div>
    @endif

    @if ($entry->old_value || $entry->new_value)
        <div class="grid grid-cols-2 gap-3">
            <div>
                <p class="text-xs text-gray-500">Before</p>
                <pre class="mt-1 overflow-x-auto rounded bg-gray-50 p-2 text-xs dark:bg-gray-800">{{ json_encode($entry->old_value, JSON_PRETTY_PRINT) ?: '—' }}</pre>
            </div>
            <div>
                <p class="text-xs text-gray-500">After</p>
                <pre class="mt-1 overflow-x-auto rounded bg-gray-50 p-2 text-xs dark:bg-gray-800">{{ json_encode($entry->new_value, JSON_PRETTY_PRINT) ?: '—' }}</pre>
            </div>
        </div>
    @endif

    <p class="text-xs text-gray-500">
        Audit entries cannot be edited or deleted. {{ $entry->user_agent ?: '' }}
    </p>
</div>
