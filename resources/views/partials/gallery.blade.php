@php
    /** Listing-page gallery. Shows up to five distinct photos, then opens a lightbox. */
    $photos = $listing->photos;
    $count = $photos->count();
@endphp

<div class="relative mt-5">
    @if ($count === 0)
        <div class="card-img relative h-64 md:h-[420px]">@include('partials.photo', ['eager' => true])</div>

    @elseif ($count === 1)
        <button type="button" data-lightbox="0"
                class="card-img relative block h-64 w-full md:h-[420px]">
            @include('partials.photo', ['photo' => $photos[0], 'eager' => true, 'sizes' => '100vw'])
        </button>

    @else
        {{-- One large frame with a supporting grid, each a distinct photo --}}
        <div class="grid gap-2 overflow-hidden rounded-xl md:h-[420px] md:grid-cols-[2fr_1fr] md:grid-rows-2">
            <button type="button" data-lightbox="0"
                    class="card-img relative h-64 md:row-span-2 md:h-full">
                @include('partials.photo', ['photo' => $photos[0], 'eager' => true, 'sizes' => '(min-width: 768px) 60vw, 100vw'])
            </button>

            @foreach ($photos->slice(1, 2) as $index => $photo)
                <button type="button" data-lightbox="{{ $index + 1 }}"
                        class="card-img relative hidden md:block">
                    @include('partials.photo', ['photo' => $photo, 'sizes' => '30vw'])
                </button>
            @endforeach

            {{-- Keep the grid square when a listing has only two photos --}}
            @if ($count === 2)
                <div class="card-img relative hidden md:block">
                    @include('partials.photo', ['photo' => $photos[0], 'sizes' => '30vw'])
                </div>
            @endif
        </div>

        <button type="button" data-lightbox="0"
                class="absolute bottom-4 right-4 flex items-center gap-2 rounded-lg border border-ink bg-white px-3.5 py-2 text-sm font-semibold text-ink shadow-pill hover:bg-shell">
            <svg viewBox="0 0 24 24" class="h-4 w-4" fill="currentColor" aria-hidden="true">
                <path d="M3 3h8v8H3V3Zm10 0h8v8h-8V3ZM3 13h8v8H3v-8Zm10 0h8v8h-8v-8Z"/>
            </svg>
            Show all {{ $count }} photos
        </button>
    @endif
</div>

@if ($count > 0)
    {{-- Lightbox: a native dialog, so Escape and focus trapping come free --}}
    <dialog id="gallery" class="w-full max-w-5xl rounded-xl bg-white p-0 backdrop:bg-black/70">
        <div class="flex items-center justify-between border-b border-line px-4 py-3">
            <p class="num text-sm font-semibold text-ink">
                <span id="gallery-index">1</span> of {{ $count }}
            </p>
            <button type="button" id="gallery-close"
                    class="rounded-full p-2 hover:bg-shell" aria-label="Close gallery">
                <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor" aria-hidden="true">
                    <path d="M19 6.4 17.6 5 12 10.6 6.4 5 5 6.4 10.6 12 5 17.6 6.4 19 12 13.4 17.6 19 19 17.6 13.4 12 19 6.4Z"/>
                </svg>
            </button>
        </div>

        <div class="relative bg-black">
            @foreach ($photos as $index => $photo)
                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->path) }}"
                     alt="{{ $photo->caption ?: $listing->title }}"
                     data-slide="{{ $index }}"
                     loading="lazy"
                     class="mx-auto max-h-[72vh] w-auto object-contain {{ $index === 0 ? '' : 'hidden' }}">
            @endforeach

            @if ($count > 1)
                <button type="button" id="gallery-prev" aria-label="Previous photo"
                        class="absolute left-3 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-2.5 hover:bg-white">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor" aria-hidden="true">
                        <path d="M15.4 7.4 14 6l-6 6 6 6 1.4-1.4L10.8 12l4.6-4.6Z"/>
                    </svg>
                </button>
                <button type="button" id="gallery-next" aria-label="Next photo"
                        class="absolute right-3 top-1/2 -translate-y-1/2 rounded-full bg-white/90 p-2.5 hover:bg-white">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor" aria-hidden="true">
                        <path d="M8.6 7.4 10 6l6 6-6 6-1.4-1.4 4.6-4.6-4.6-4.6Z"/>
                    </svg>
                </button>
            @endif
        </div>
    </dialog>

    @push('scripts')
    <script>
        (() => {
            const dialog = document.getElementById('gallery');
            if (!dialog) return;

            const slides = [...dialog.querySelectorAll('[data-slide]')];
            const label = document.getElementById('gallery-index');
            let current = 0;

            const show = (index) => {
                current = (index + slides.length) % slides.length;
                slides.forEach((slide, i) => slide.classList.toggle('hidden', i !== current));
                label.textContent = current + 1;
            };

            document.querySelectorAll('[data-lightbox]').forEach((trigger) => {
                trigger.addEventListener('click', () => {
                    show(Number(trigger.dataset.lightbox));
                    dialog.showModal();
                });
            });

            document.getElementById('gallery-close').addEventListener('click', () => dialog.close());
            document.getElementById('gallery-prev')?.addEventListener('click', () => show(current - 1));
            document.getElementById('gallery-next')?.addEventListener('click', () => show(current + 1));

            // Arrow keys, and clicking the backdrop to dismiss
            dialog.addEventListener('keydown', (event) => {
                if (event.key === 'ArrowRight') show(current + 1);
                if (event.key === 'ArrowLeft') show(current - 1);
            });
            dialog.addEventListener('click', (event) => {
                if (event.target === dialog) dialog.close();
            });
        })();
    </script>
    @endpush
@endif
