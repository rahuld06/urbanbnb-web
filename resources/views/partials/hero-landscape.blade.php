@php
    /**
     * Flat-vector landscape band. Pure SVG, about 3 KB, sharp at any size.
     *
     * Composition follows the brief: hills stacked bottom-left for depth,
     * clouds upper-left, and the right third left deliberately empty so
     * headings and buttons have somewhere clean to sit.
     *
     * Props: $heading, $subheading (optional), $slot content renders on the right.
     */
@endphp

<section class="landscape-band relative -mx-4 sm:-mx-6 -mt-8 mb-8 overflow-hidden rounded-b-3xl lg:-mx-10">
    <svg viewBox="0 0 1200 420" preserveAspectRatio="xMidYMax slice"
         class="absolute inset-0 h-full w-full" aria-hidden="true" focusable="false">
        {{-- Sky: crisp off-white, not pure white, so the cards read against it --}}
        <rect width="1200" height="420" fill="#FBFCFA"/>

        {{-- Clouds: simple stacked capsules, upper left, well clear of the text side --}}
        <g fill="#BEE3F8" opacity=".85">
            <g transform="translate(90 64)">
                <rect width="96" height="26" rx="13"/>
                <rect x="26" y="-16" width="58" height="26" rx="13"/>
            </g>
            <g transform="translate(300 40)" opacity=".7">
                <rect width="70" height="20" rx="10"/>
                <rect x="20" y="-12" width="42" height="20" rx="10"/>
            </g>
            <g transform="translate(176 150)" opacity=".5">
                <rect width="54" height="16" rx="8"/>
            </g>
        </g>

        {{-- Sun, kept small and low-contrast --}}
        <circle cx="520" cy="86" r="30" fill="#DFF3E6"/>
        <circle cx="520" cy="86" r="18" fill="#C8EBD5"/>

        {{-- Hills: four overlapping layers, each darker and nearer than the last. Each slopes down to the
             bottom edge on the right, so none of them stops in a straight cut. --}}
        <path fill="#CFEBD8" d="M-40 300c120-70 230-58 330-10s180 54 280 14 230-40 290 2c60 42 160 112 290 112H-40Z"/>
        <path fill="#9ADCB2" d="M-40 336c110-58 206-42 300 2s176 50 266 12 212-30 274 10c60 40 120 60 210 60H-40Z"/>
        <path fill="#44B86C" d="M-40 372c96-46 190-32 276 8s166 44 248 10 196-22 256 14c26 14 60 16 110 16H-40Z"/>
        <path fill="#0E7D2E" d="M-40 404c92-30 182-18 262 12s160 28 236 4 186-8 244 20c16 8 38 22 38 22H-40Z"/>

        {{-- A couple of trees for scale, on the dark hill --}}
        <g fill="#0B5F23">
            <path d="M150 392c0-16 10-30 22-30s22 14 22 30Z"/>
            <rect x="169" y="390" width="6" height="16" rx="2"/>
            <path d="M242 398c0-12 8-23 17-23s17 11 17 23Z"/>
            <rect x="256" y="396" width="5" height="12" rx="2"/>
        </g>
    </svg>

    {{-- Content sits on the right third, which the composition keeps clear --}}
    <div class="relative px-6 py-14 lg:px-10 lg:py-20">
        <div class="ml-auto max-w-xl lg:w-[46%]">
            <h1 class="text-[30px] font-extrabold leading-[1.1] tracking-[-0.02em] text-forest sm:text-[38px]">
                {{ $heading }}
            </h1>
            @isset($subheading)
                <p class="mt-3 text-[15px] leading-relaxed text-forest/75">{{ $subheading }}</p>
            @endisset
            {{ $slot ?? '' }}
        </div>
    </div>
</section>
