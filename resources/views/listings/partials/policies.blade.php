{{-- House rules, cancellation terms and room list, shown beside the price so nothing is a surprise at checkout. --}}
@php($tier = config("cancellation.policies.{$listing->cancellation_policy}") ?? config('cancellation.policies.platform'))
<div class="mt-6 space-y-4 rounded-lg border border-line p-4 text-sm">
    <div>
        <p class="font-semibold text-ink">House rules</p>
        <ul class="mt-1.5 space-y-1 text-muted">
            @foreach ($listing->houseRuleLines() as $line)
                <li>{{ $line }}</li>
            @endforeach
            @if ($listing->base_guests && $listing->extra_guest_fee_minor > 0)
                <li>Price covers {{ $listing->base_guests }} {{ \Illuminate\Support\Str::plural('guest', $listing->base_guests) }};
                    each extra guest adds ₹{{ number_format($listing->extra_guest_fee_minor / 100) }} a night</li>
            @endif
        </ul>
        @if ($listing->house_rules)
            <p class="mt-2 whitespace-pre-line text-muted">{{ $listing->house_rules }}</p>
        @endif
    </div>
    <div>
        <p class="font-semibold text-ink">Cancellation: {{ $tier['label'] }}</p>
        <p class="mt-1 text-muted">{{ $tier['summary'] }}</p>
        @if ($listing->security_deposit_minor > 0)
            <p class="mt-1 text-muted">Security deposit ₹{{ number_format($listing->security_deposit_minor / 100) }},
                returned after check-out unless damage is reported.</p>
        @endif
    </div>
</div>
