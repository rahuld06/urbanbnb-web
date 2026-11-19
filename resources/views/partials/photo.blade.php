@php
    /**
     * Props:
     *   $listing  the listing (required)
     *   $photo    a specific photo; defaults to the cover
     *   $sizes    responsive hint for the browser
     *   $eager    true above the fold, so the hero is not lazy-loaded
     *
     * Falls back to a deterministic duotone when a listing has no photos, so a
     * card never shows a broken frame.
     */
    $photo = $photo ?? $listing->photos->first();
    $sizes = $sizes ?? '(min-width: 1280px) 25vw, (min-width: 640px) 50vw, 100vw';
    $eager = $eager ?? false;

    $tones = [['#CFE9D6', '#7FC69A'], ['#DCE6F2', '#8FB0D6'], ['#F3E2CE', '#D8B183'],
              ['#E6DDF2', '#AE9BD6'], ['#F0DEDA', '#D4A197'], ['#D9EAE6', '#84BDB2']];
    [$from, $to] = $tones[crc32($listing->slug) % count($tones)];
@endphp

@if ($photo)
    {{-- Shimmer sits behind the image and removes itself once the image paints --}}
    <div class="skeleton absolute inset-0" aria-hidden="true"></div>
    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($photo->path) }}"
         alt="{{ $photo->caption ? $photo->caption.' — '.$listing->title : $listing->title }}"
         sizes="{{ $sizes }}"
         loading="{{ $eager ? 'eager' : 'lazy' }}"
         decoding="async"
         @if ($eager) fetchpriority="high" @endif
         onload="this.previousElementSibling && this.previousElementSibling.remove()"
         class="relative h-full w-full object-cover">
@else
    <div class="relative h-full w-full" style="background:linear-gradient(140deg,{{ $from }},{{ $to }})">
        <div class="absolute inset-0 opacity-[0.18]"
             style="background-image:linear-gradient(#fff 1px,transparent 1px),linear-gradient(90deg,#fff 1px,transparent 1px);background-size:28px 28px"></div>
        <div class="absolute inset-0 grid place-items-center">
            <svg viewBox="0 0 24 24" class="h-8 w-8 text-white/70" fill="currentColor" aria-hidden="true">
                <path d="M12 3 2 10.5h3V21h5v-6h4v6h5V10.5h3L12 3Z"/>
            </svg>
        </div>
    </div>
@endif
