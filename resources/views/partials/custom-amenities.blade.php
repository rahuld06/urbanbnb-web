{{--
  Custom Amenities picker — include in host listing form
  after the standard amenities section.
  Reads existing custom_amenities from $listing->custom_amenities ?? []
--}}
<div x-data="customAmenities({{ json_encode($listing->custom_amenities ?? []) }})" class="space-y-3">
    <p class="label">Others / Custom</p>

    {{-- Chips --}}
    <div class="flex flex-wrap gap-2 min-h-[2rem]">
        <template x-for="(item, i) in items" :key="i">
            <span class="inline-flex items-center gap-1 bg-shell border border-line rounded-full px-3 py-1 text-sm">
                <span x-show="editIdx !== i" x-text="item" @dblclick="startEdit(i)" class="cursor-pointer"></span>
                <input x-show="editIdx === i" x-ref="editInput"
                    :value="item"
                    @keydown.enter.prevent="commitEdit(i, $el.value)"
                    @keydown.escape="editIdx = -1"
                    @blur="commitEdit(i, $el.value)"
                    class="border-0 outline-none bg-transparent text-sm w-24 focus:ring-0 p-0">
                <button type="button" @click="remove(i)"
                    class="text-ink/40 hover:text-red-500 ml-0.5 leading-none">×</button>
            </span>
        </template>
    </div>

    {{-- Add new --}}
    <div class="flex gap-2">
        <div class="relative flex-1">
            <input type="text" x-model="newItem" @input="fetchSuggestions()"
                @keydown.enter.prevent="add()"
                @keydown.escape="suggestions = []"
                placeholder="Type a custom amenity…"
                class="field w-full" autocomplete="off">
            <ul x-show="suggestions.length"
                class="absolute z-20 bg-white border border-line rounded-xl shadow-pill mt-1 w-full max-h-40 overflow-y-auto">
                <template x-for="s in suggestions" :key="s">
                    <li @click="newItem = s; suggestions = []; add()"
                        class="px-3 py-2 text-sm cursor-pointer hover:bg-shell" x-text="s"></li>
                </template>
            </ul>
        </div>
        <button type="button" @click="add()" class="btn btn-quiet px-4">Add</button>
    </div>

    {{-- Hidden inputs --}}
    <template x-for="(item, i) in items" :key="'h'+i">
        <input type="hidden" :name="'custom_amenities['+i+']'" :value="item">
    </template>
</div>

<script>
function customAmenities(existing) {
    return {
        items: existing || [],
        newItem: '',
        suggestions: [],
        editIdx: -1,
        add() {
            const v = this.newItem.trim();
            if (v && !this.items.includes(v)) this.items.push(v);
            this.newItem = '';
            this.suggestions = [];
        },
        remove(i) { this.items.splice(i, 1); },
        startEdit(i) {
            this.editIdx = i;
            this.$nextTick(() => this.$refs.editInput?.focus());
        },
        commitEdit(i, val) {
            const v = val.trim();
            if (v) this.items[i] = v;
            this.editIdx = -1;
        },
        async fetchSuggestions() {
            if (this.newItem.length < 2) { this.suggestions = []; return; }
            try {
                const r = await fetch('/api/v1/amenity-suggestions?q=' + encodeURIComponent(this.newItem));
                this.suggestions = await r.json();
            } catch { this.suggestions = []; }
        }
    }
}
</script>
