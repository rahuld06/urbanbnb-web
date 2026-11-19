@php
    $icons = [
        'modern_loft' => 'M4 20V9l8-5 8 5v11h-6v-6H10v6H4Z',
        'private_villa' => 'M3 20v-8l9-6 9 6v8h-7v-5h-4v5H3Z',
        'urban_penthouse' => 'M5 21V8h6V3h8v18H5Zm3-3h3v-3H8v3Zm6 0h3v-3h-3v3Zm0-6h3V9h-3v3Z',
        'ryokan_heritage' => 'M3 10 12 4l9 6v2H3v-2Zm2 4h14v6H5v-6Zm-2 8h18v-1H3v1Z',
        'cabin' => 'M12 3 3 10v11h18V10L12 3Zm0 6 5 4v6H7v-6l5-4Z',
        'beachfront' => 'M3 19h18v2H3v-2Zm9-16c3.9 0 7 3.1 7 7H5c0-3.9 3.1-7 7-7Zm-1 8h2v8h-2v-8Z',
        'workation_ready' => 'M4 5h16v10H4V5Zm-2 12h20v2H2v-2Zm6-8h8v2H8V9Z',
    ];
    $labels = [
        'modern_loft' => 'Lofts', 'private_villa' => 'Villas', 'urban_penthouse' => 'Penthouses',
        'ryokan_heritage' => 'Heritage', 'cabin' => 'Cabins', 'beachfront' => 'Beachfront',
        'workation_ready' => 'Work friendly',
    ];
    $current = request('category');
@endphp

<nav class="row-scroll -mx-4 sm:-mx-6 flex gap-8 overflow-x-auto border-b border-line px-6 lg:-mx-10 lg:px-10"
     aria-label="Filter by style of place">
    <a href="{{ route('home', array_diff_key(request()->query(), ['category' => ''])) }}"
       class="flex shrink-0 flex-col items-center gap-2 border-b-[3px] pb-3 pt-1 text-xs font-semibold transition-colors
              {{ $current
                   ? 'border-transparent text-forest/55 hover:border-brand/50 hover:text-forest'
                   : 'border-brand text-brand-deep' }}">
        <svg viewBox="0 0 24 24" class="h-6 w-6" fill="currentColor" aria-hidden="true">
            <path d="M4 10h16v10H4V10Zm8-7 9 6H3l9-6Z"/>
        </svg>
        All stays
    </a>
    @foreach ($categories as $category)
        @php($active = $current === $category->value)
        <a href="{{ route('home', array_merge(request()->query(), ['category' => $category->value])) }}"
           class="flex shrink-0 flex-col items-center gap-2 border-b-[3px] pb-3 pt-1 text-xs font-semibold transition-colors
                  {{ $active
                       ? 'border-brand text-brand-deep'
                       : 'border-transparent text-forest/55 hover:border-brand/50 hover:text-forest' }}"
           @if ($active) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" class="h-6 w-6" fill="currentColor" aria-hidden="true">
                <path d="{{ $icons[$category->value] ?? $icons['modern_loft'] }}"/>
            </svg>
            {{ $labels[$category->value] ?? ucwords(str_replace('_', ' ', $category->value)) }}
        </a>
    @endforeach
</nav>
