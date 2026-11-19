<section class="card mt-6 p-6" id="rooms">
    <h2 class="text-lg font-bold text-ink">Rooms</h2>
    <p class="mt-1 text-sm text-muted">
        Rent rooms separately inside one property. Once you add a room, guests book a room, not the whole place,
        and each room has its own calendar. Leave this empty to rent the place as one.
    </p>

    @foreach ($listing->units as $unit)
        <form method="POST" action="{{ route('host.listings.units.update', [$listing, $unit]) }}"
              class="mt-4 grid gap-3 rounded-lg border border-line p-4 sm:grid-cols-6">
            @csrf @method('PUT')
            <input name="name" value="{{ $unit->name }}" required maxlength="120" class="field sm:col-span-2" aria-label="Room name">
            <input name="max_guests" type="number" min="1" value="{{ $unit->max_guests }}" class="field num" aria-label="Guests">
            <input name="bedrooms" type="number" min="0" value="{{ $unit->bedrooms }}" class="field num" aria-label="Bedrooms">
            <input name="beds" type="number" min="1" value="{{ $unit->beds }}" class="field num" aria-label="Beds">
            <input name="price" type="number" min="100" step="1" value="{{ $unit->nightly_price_minor ? $unit->nightly_price_minor / 100 : '' }}"
                   class="field num" placeholder="Place price" aria-label="Price per night">
            <input name="description" value="{{ $unit->description }}" maxlength="500" class="field sm:col-span-3" placeholder="Short description" aria-label="Description">
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked($unit->is_active) class="rounded border-line text-brand focus:ring-brand"> Bookable</label>
            <div class="flex gap-2 sm:col-span-2">
                <button class="btn btn-outline text-sm">Save</button>
                <button class="btn btn-danger text-sm" form="del-unit-{{ $unit->id }}" onclick="return confirm('Remove this room?')">Remove</button>
            </div>
        </form>
        <form id="del-unit-{{ $unit->id }}" method="POST" action="{{ route('host.listings.units.destroy', [$listing, $unit]) }}">@csrf @method('DELETE')</form>
    @endforeach

    <form method="POST" action="{{ route('host.listings.units.store', $listing) }}" class="mt-5 grid gap-3 sm:grid-cols-6">
        @csrf
        <input name="name" required maxlength="120" class="field sm:col-span-2" placeholder="Room name, e.g. Garden room">
        <input name="max_guests" type="number" min="1" value="2" class="field num" aria-label="Guests">
        <input name="bedrooms" type="number" min="0" value="1" class="field num" aria-label="Bedrooms">
        <input name="beds" type="number" min="1" value="1" class="field num" aria-label="Beds">
        <input name="price" type="number" min="100" step="1" class="field num" placeholder="₹ per night">
        <input name="description" maxlength="500" class="field sm:col-span-4" placeholder="Short description (optional)">
        <button class="btn btn-primary sm:col-span-2">Add room</button>
    </form>
</section>
