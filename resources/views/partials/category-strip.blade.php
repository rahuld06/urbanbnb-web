@php
    $current = \App\Enums\ListingCategory::fromLegacy(request('category'))?->value;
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
        @php $active = $current === $category->value; @endphp
        <a href="{{ route('home', array_merge(request()->query(), ['category' => $category->value])) }}"
           class="flex shrink-0 flex-col items-center gap-2 border-b-[3px] pb-3 pt-1 text-xs font-semibold transition-colors
                  {{ $active
                       ? 'border-brand text-brand-deep'
                       : 'border-transparent text-forest/55 hover:border-brand/50 hover:text-forest' }}"
           @if ($active) aria-current="page" @endif>
            <svg viewBox="0 0 24 24" class="h-6 w-6" fill="currentColor" aria-hidden="true">
                <path d="{{ $category->icon() }}"/>
            </svg>
            {{ $category->label() }}
        </a>
    @endforeach
</nav>
