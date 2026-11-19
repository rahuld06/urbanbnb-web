<div x-data="guestPicker()" class="relative w-full" @click.outside="open = false">
    <button type="button" @click="toggle()"
        class="flex w-full items-center justify-between bg-transparent p-0 text-sm text-ink focus:outline-none"
        x-ref="trigger">
        <span x-text="summary()" class="truncate"></span>
        <svg class="w-3.5 h-3.5 text-ink/40 ml-1 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <template x-teleport="body">
        <div x-show="open" x-transition
            class="fixed z-[9999] bg-white rounded-xl border border-line p-4 space-y-4"
            style="display:none;box-shadow:0 8px 30px rgba(0,0,0,0.15);width:min(18rem, calc(100vw - 2rem))"
            x-bind:style="pos">

            <template x-for="row in rows" :key="row.key">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-ink" x-text="row.label"></p>
                        <p class="text-xs text-ink/50" x-text="row.sub"></p>
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="button" @click="dec(row)"
                            class="w-7 h-7 rounded-full border border-line flex items-center justify-center text-sm text-ink/60 hover:border-brand hover:text-brand"
                            :disabled="counts[row.key] <= row.min">−</button>
                        <span class="w-5 text-center text-sm font-medium text-ink" x-text="counts[row.key]"></span>
                        <button type="button" @click="inc(row)"
                            class="w-7 h-7 rounded-full border border-line flex items-center justify-center text-sm text-ink/60 hover:border-brand hover:text-brand">+</button>
                    </div>
                </div>
            </template>

            <div class="pt-2 border-t border-line flex justify-end">
                <button type="button" @click="open = false"
                    class="btn btn-primary text-sm px-4 py-1.5">Done</button>
            </div>
        </div>
    </template>

    <input type="hidden" name="adults"   :value="counts.adults">
    <input type="hidden" name="children" :value="counts.children">
    <input type="hidden" name="infants"  :value="counts.infants">
    <input type="hidden" name="pets"     :value="counts.pets">
</div>

<script>
function guestPicker() {
    return {
        open: false,
        pos: '',
        counts: {
            adults:   {{ request()->integer('adults', 1) }},
            children: {{ request()->integer('children', 0) }},
            infants:  {{ request()->integer('infants', 0) }},
            pets:     {{ request()->integer('pets', 0) }},
        },
        rows: [
            { key: 'adults',   label: 'Adults',   sub: 'Age 13+',      min: 1 },
            { key: 'children', label: 'Children', sub: 'Ages 2–12',    min: 0 },
            { key: 'infants',  label: 'Infants',  sub: 'Under 2',      min: 0 },
            { key: 'pets',     label: 'Pets',     sub: 'Bring a pet?', min: 0 },
        ],
        toggle() {
            const r = this.$refs.trigger.getBoundingClientRect();
            const dropW = Math.min(288, window.innerWidth - 16);
            // keep it within viewport horizontally
            let left = r.left;
            if (left + dropW > window.innerWidth - 8) {
                left = window.innerWidth - dropW - 8;
            }
            if (left < 8) left = 8;
            this.pos = `top:${r.bottom + 6}px;left:${left}px`;
            this.open = !this.open;
        },
        inc(row) { this.counts[row.key]++; },
        dec(row) { if (this.counts[row.key] > row.min) this.counts[row.key]--; },
        summary() {
            const g = this.counts.adults + this.counts.children;
            let s = g + ' guest' + (g !== 1 ? 's' : '');
            if (this.counts.infants) s += ', ' + this.counts.infants + ' infant' + (this.counts.infants !== 1 ? 's' : '');
            if (this.counts.pets)    s += ', ' + this.counts.pets + ' pet' + (this.counts.pets !== 1 ? 's' : '');
            return s;
        }
    }
}
</script>
