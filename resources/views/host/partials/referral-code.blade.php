{{-- Optional referral code, checked while they type. $field: input name. --}}
<div x-data="{
        code: @js(old($field, $referralCode ?? '')), note: '', ok: null,
        async check() {
            const asked = this.code.trim();
            this.note = ''; this.ok = null;
            if (!asked) return;
            try {
                const res = await fetch(@js(url('/referrals/validate')) + '/' + encodeURIComponent(asked), { headers: { Accept: 'application/json' } });
                const body = await res.json();
                // An older answer must not overwrite the one for what is typed now.
                if (asked === this.code.trim() && 'valid' in body) { this.ok = body.valid; this.note = body.message; }
            } catch (e) { /* checked again when the form is sent */ }
        },
     }" x-init="check()">
    <label>
        <span class="label {{ ($onDark ?? false) ? '!text-white' : '' }}">Referral code (optional)</span>
        <div class="mt-1 flex gap-2">
            <input name="{{ $field }}" x-model="code" @input.debounce.500ms="check()" maxlength="16" autocomplete="off"
                   placeholder="UBNB8X4K or PART9K2A" class="field num uppercase">
            @if ($field === 'ref')<button class="btn btn-primary">Apply</button>@endif
        </div>
    </label>
    <p x-show="note" x-text="note" role="status" class="mt-1 text-xs font-semibold"
       :class="ok ? '{{ ($onDark ?? false) ? 'text-white' : 'text-brand-deep' }}' : '{{ ($onDark ?? false) ? 'text-[#FFC9C2]' : 'text-red-700' }}'"></p>
</div>
