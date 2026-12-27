@php
    $isSaved = in_array($listing->id, $saved ?? [], true);
@endphp

@auth
    <button type="button"
            class="wishlist absolute right-3 top-3 grid h-9 w-9 place-items-center rounded-full bg-white/90 shadow-pill transition hover:scale-110"
            data-url="{{ route('wishlist.toggle', $listing) }}"
            data-saved="{{ $isSaved ? '1' : '0' }}"
            aria-label="{{ $isSaved ? 'Remove from your list' : 'Save to your list' }}"
            aria-pressed="{{ $isSaved ? 'true' : 'false' }}">
        <svg viewBox="0 0 24 24" class="h-5 w-5 {{ $isSaved ? 'text-[#E11D48]' : 'text-ink' }}"
             fill="{{ $isSaved ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2">
            <path d="M12 20.3 4.6 13a4.8 4.8 0 0 1 6.8-6.8l.6.6.6-.6A4.8 4.8 0 0 1 19.4 13L12 20.3Z"/>
        </svg>
    </button>

    @once
        @push('scripts')
        <script>
            document.querySelectorAll('.wishlist').forEach((button) => {
                const icon = button.querySelector('svg');
                const flip = instant.toggle(button.dataset.saved === '1', (saved) => {
                    icon.setAttribute('fill', saved ? 'currentColor' : 'none');
                    icon.classList.toggle('text-[#E11D48]', saved);
                    icon.classList.toggle('text-ink', !saved);
                    button.setAttribute('aria-pressed', saved ? 'true' : 'false');
                    button.setAttribute('aria-label', saved ? 'Remove from your list' : 'Save to your list');
                }, async () => (await instant.post(button.dataset.url)).saved);

                button.addEventListener('click', (event) => {
                    event.preventDefault();   // the heart sits inside the card's link
                    event.stopPropagation();
                    flip();
                });
            });
        </script>
        @endpush
    @endonce
@endauth
