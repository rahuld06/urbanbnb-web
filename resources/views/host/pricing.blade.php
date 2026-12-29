@extends('layouts.app')
@section('title', 'Pricing rules')

@section('content')
<div class="mx-auto max-w-3xl px-5 py-10">
    <a href="{{ route('host.listings.edit', $listing) }}" class="text-sm text-muted underline">← {{ $listing->title }}</a>
    <h1 class="mt-3 text-2xl font-bold text-ink">Pricing rules</h1>
    <p class="mt-1 text-sm text-muted">
        Your base price is ₹{{ number_format($listing->nightly_price_minor / 100) }} a night. Rules move it up or down
        for the stays they match. Prices never go below {{ max(10, \App\Support\Settings::get('pricing_min_percent_of_base')) }}% of your base or above the site limits, and a booking keeps
        the price it was quoted.
    </p>

    @unless (\App\Support\Settings::get('pricing_engine_enabled'))
        <p class="mt-4 rounded-lg bg-[#FFF7E6] px-4 py-3 text-sm text-[#8A5A00]">Dynamic pricing is switched off for the whole site right now, so these rules are saved but do not change prices yet. We will switch it on when it is ready.</p>
    @endunless

    @if (session('status'))<p class="mt-4 rounded-lg bg-vault-wash px-4 py-3 text-sm text-vault">{{ session('status') }}</p>@endif
    @if ($errors->any())<p class="mt-4 rounded-lg bg-[#FDF3F1] px-4 py-3 text-sm text-[#B3261E]">{{ $errors->first() }}</p>@endif

    <section class="card mt-6 divide-y divide-line">
        @forelse ($rules as $rule)
            <div class="flex items-center justify-between gap-4 p-4">
                <div class="min-w-0">
                    <p data-rule-name class="font-semibold text-ink {{ $rule->is_active ? '' : 'opacity-50' }}">{{ $rule->name }}</p>
                    <p class="text-sm text-muted">{{ $rule->describe() }}</p>
                </div>
                <div class="flex shrink-0 gap-2">
                    <form method="POST" action="{{ route('host.pricing.toggle', [$listing, $rule]) }}" data-rule="{{ $rule->is_active ? 'on' : 'off' }}">@csrf
                        <button class="btn btn-outline text-sm">{{ $rule->is_active ? 'Turn off' : 'Turn on' }}</button></form>
                    <form method="POST" action="{{ route('host.pricing.destroy', [$listing, $rule]) }}"
                          onsubmit="return confirm('Delete this rule?')">@csrf @method('DELETE')
                        <button class="btn btn-danger text-sm">Delete</button></form>
                </div>
            </div>
        @empty
            <p class="p-4 text-sm text-muted">No rules yet. Your base price applies to every night.</p>
        @endforelse
    </section>

    <section class="card mt-6 p-6" x-data="{ type: 'weekend' }">
        <h2 class="text-lg font-bold text-ink">Add a rule</h2>
        <form method="POST" action="{{ route('host.pricing.store', $listing) }}" class="mt-4 grid gap-4 sm:grid-cols-2">
            @csrf
            <label class="block sm:col-span-2"><span class="label mb-1">Name</span>
                <input name="name" required maxlength="120" class="field" placeholder="Durga Puja week" value="{{ old('name') }}"></label>
            <label class="block"><span class="label mb-1">When it applies</span>
                <select name="rule_type" x-model="type" class="field">
                    @foreach ($types as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select></label>
            <label class="block"><span class="label mb-1">Change the price by (%)</span>
                <input name="percent" type="number" step="0.5" min="-50" max="100" required class="field num" placeholder="+20 or -10" value="{{ old('percent') }}"></label>
            <label class="block" x-show="type === 'season'"><span class="label mb-1">From</span>
                <input name="effective_from" type="date" class="field num" value="{{ old('effective_from') }}"></label>
            <label class="block" x-show="type === 'season'"><span class="label mb-1">Until (last night included)</span>
                <input name="effective_until" type="date" class="field num" value="{{ old('effective_until') }}"></label>
            <label class="block" x-show="type === 'last_minute' || type === 'early_bird'"><span class="label mb-1">Days before arrival</span>
                <input name="days" type="number" min="1" max="365" class="field num" value="{{ old('days') }}"></label>
            <label class="block" x-show="type === 'length_of_stay'"><span class="label mb-1">Nights or more</span>
                <input name="nights" type="number" min="2" max="60" class="field num" value="{{ old('nights') }}"></label>
            <div class="sm:col-span-2"><button class="btn btn-primary">Add rule</button></div>
        </form>
    </section>
</div>
@endsection

@push('scripts')
<script>
    document.querySelectorAll('[data-rule]').forEach((form) => {
        const name = form.closest('.flex.items-center').querySelector('[data-rule-name]');
        const flip = instant.toggle(form.dataset.rule === 'on', (active) => {
            name.classList.toggle('opacity-50', !active);
            form.querySelector('button').textContent = active ? 'Turn off' : 'Turn on';
        }, async () => (await instant.post(form.action, new FormData(form))).active);

        form.addEventListener('submit', (event) => { event.preventDefault(); flip(); });
    });
</script>
@endpush
