@extends('layouts.app')
@section('title', 'Payout account')

@section('content')
<div class="mx-auto max-w-lg">
    <h1 class="font-display text-[2rem] font-extrabold tracking-[-0.03em] text-ink">Payout account</h1>
    <p class="mt-2">Where we send your money, {{ \App\Support\PayoutTiming::afterShort() }} of each stay.</p>

    @php
        $state = match (true) {
            $profile->bank_validated_at !== null => ['Verified', 'border-brand/40 bg-brand-wash text-brand-on',
                'Payouts go to '.$label.' by IMPS or NEFT.'],
            config('payments.payout_driver') === 'manual' && $profile->payout_method !== null => ['Saved. Our team is checking it',
                'border-[#F0D2CE] bg-[#FDF3F1] text-[#9F2C1E]',
                \App\Services\Payments\Payouts\ManualPayoutGateway::label($profile).'. We check the name matches before your first payout.'],
            $profile->bank_registered_name !== null => ['We are checking this', 'border-[#F0D2CE] bg-[#FDF3F1] text-[#9F2C1E]',
                'The name on the account differs from the one you entered, so someone here is reviewing it.'],
            $profile->bank_validation_id !== null => ['Verifying now', 'border-vault/30 bg-vault-wash text-vault',
                'We sent ₹1 to '.$label.' to confirm the account. This usually takes a few minutes.'],
            default => ['Not set up yet', 'border-line bg-white text-body',
                'Add a bank account or UPI ID so we can pay you.'],
        };
    @endphp

    <div class="mt-7 rounded-xl2 border p-5 {{ $state[1] }}">
        <p class="font-display font-bold">{{ $state[0] }}</p>
        <p class="mt-1 text-sm">{{ $state[2] }}</p>
        @if ($profile->payout_destination_changed_at?->copy()->addHours($cooldownHours)->isFuture())
            <p class="num mt-2 text-sm">
                Payouts pause until {{ $profile->payout_destination_changed_at->copy()->addHours($cooldownHours)->format('j M, H:i') }},
                so a stolen account cannot redirect your money.
            </p>
        @endif
    </div>

    <form method="POST" action="{{ route('host.payout-account.update') }}" class="card mt-6 space-y-4 p-6">
        @csrf
        <label>
            <span class="label">Pay me by</span>
            <select name="method" id="method" class="field">
                <option value="bank_account">Bank transfer</option>
                <option value="vpa">UPI</option>
            </select>
        </label>
        <label>
            <span class="label">Name on the account</span>
            <input name="account_holder" required value="{{ old('account_holder', $profile->bank_account_holder) }}" class="field">
        </label>

        <div id="bank-fields" class="space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <label>
                    <span class="label">Bank name</span>
                    <input name="bank_name" maxlength="100" value="{{ old('bank_name', $profile->bank_name) }}" placeholder="State Bank of India" class="field">
                    @error('bank_name')<span class="mt-1 block text-sm text-[#B3261E]">{{ $message }}</span>@enderror
                </label>
                <label>
                    <span class="label">Account type</span>
                    <select name="account_type" class="field">
                        <option value="savings" @selected(old('account_type', $profile->bank_account_type) !== 'current')>Savings</option>
                        <option value="current" @selected(old('account_type', $profile->bank_account_type) === 'current')>Current</option>
                    </select>
                </label>
            </div>
            <label>
                <span class="label">IFSC</span>
                <input name="ifsc" value="{{ old('ifsc', $profile->bank_ifsc) }}" placeholder="HDFC0001234" class="field num uppercase">
            </label>
            <label>
                <span class="label">Account number</span>
                <input name="account_number" type="password" inputmode="numeric" class="field num">
            </label>
            <label>
                <span class="label">Account number again</span>
                <input name="account_number_confirmation" inputmode="numeric" class="field num">
            </label>
        </div>

        <label id="vpa-field" class="hidden">
            <span class="label">UPI ID</span>
            <input name="vpa" placeholder="name@okhdfcbank" class="field">
        </label>


        <p class="text-sm text-muted">
            Also upload a cancelled cheque or your passbook's first page on the
            <a href="{{ route('host.verification') }}" class="font-semibold underline">verification page</a>, so we can match the account to you.
        </p>

        <button class="btn btn-primary w-full">Save payout account</button>
    </form>
    @include('partials.support-email', ['audience' => 'host'])
</div>
@endsection

@push('scripts')
<script>
  const method = document.getElementById('method');
  const bank = document.getElementById('bank-fields');
  const vpa = document.getElementById('vpa-field');
  method.addEventListener('change', () => {
    const isBank = method.value === 'bank_account';
    bank.classList.toggle('hidden', !isBank);
    vpa.classList.toggle('hidden', isBank);
  });
</script>
@endpush
