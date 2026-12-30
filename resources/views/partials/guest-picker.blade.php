<div x-data="guestPicker()" class="relative w-full" @click.outside="if (!$refs.panel.contains($event.target)) open = false">
    <button type="button" @click="toggle()" aria-haspopup="dialog" :aria-expanded="open"
        class="flex w-full items-center justify-between rounded bg-transparent p-0 text-sm text-ink"
        x-ref="trigger">
        <span x-text="summary()" class="truncate"></span>
        <svg class="w-3.5 h-3.5 text-muted ml-1 shrink-0" aria-hidden="true" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
        </svg>
    </button>

    <template x-teleport="body">
        <div x-show="open" x-transition x-ref="panel" role="dialog" aria-label="Guests"
            @keydown.escape="close()" @keydown.tab="leave($event)"
            class="fixed z-[9999] bg-white rounded-xl border border-line p-4 space-y-4"
            style="display:none;box-shadow:0 8px 30px rgba(0,0,0,0.15);width:min(18rem, calc(100vw - 2rem))"
            x-bind:style="pos">

            <template x-for="row in rows" :key="row.key">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-medium text-ink" x-text="row.label"></p>
                        <p class="text-xs text-muted" x-text="row.sub"></p>
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="button" @click="dec(row)" :aria-label="'Remove ' + row.one"
                            class="w-7 h-7 rounded-full border border-line flex items-center justify-center text-sm text-ink hover:border-brand aria-disabled:opacity-40"
                            :aria-disabled="counts[row.key] <= row.min">−</button>
                        <span aria-live="polite" class="w-5 text-center text-sm font-medium text-ink" x-text="counts[row.key]"></span>
                        <button type="button" @click="inc(row)" :aria-label="'Add ' + row.one"
                            class="w-7 h-7 rounded-full border border-line flex items-center justify-center text-sm text-ink hover:border-brand">+</button>
                    </div>
                </div>
            </template>

            <div class="pt-2 border-t border-line flex justify-end">
                <button type="button" @click="close()"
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
            { key: 'adults',   label: 'Adults',   sub: 'Age 13+',      min: 1, one: 'an adult' },
            { key: 'children', label: 'Children', sub: 'Ages 2–12',    min: 0, one: 'a child' },
            { key: 'infants',  label: 'Infants',  sub: 'Under 2',      min: 0, one: 'an infant' },
            { key: 'pets',     label: 'Pets',     sub: 'Bring a pet?', min: 0, one: 'a pet' },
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
            // The panel sits at the end of the page, so keyboard focus is taken there and back.
            if (this.open) setTimeout(() => this.$refs.panel.querySelector('button').focus(), 50);
        },
        close() {
            this.open = false;
            this.$refs.trigger.focus();
        },
        leave(event) {
            const buttons = this.$refs.panel.querySelectorAll('button');
            const edge = event.shiftKey ? buttons[0] : buttons[buttons.length - 1];
            if (document.activeElement === edge) this.close();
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
