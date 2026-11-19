@php
    $reviews = $listing->reviews()->with('author')->limit(6)->get();

    // Sub-score averages, computed from the same published reviews the rating uses.
    $breakdown = $listing->rating_count > 0
        ? \App\Models\Review::query()
            ->where('listing_id', $listing->id)
            ->where('is_published', true)
            ->selectRaw('AVG(cleanliness) c, AVG(accuracy) a, AVG(check_in) ci, AVG(communication) cm, AVG(location) l, AVG(value) v')
            ->first()
        : null;

    $scores = array_filter([
        'Cleanliness' => $breakdown?->c,
        'Accuracy' => $breakdown?->a,
        'Check-in' => $breakdown?->ci,
        'Communication' => $breakdown?->cm,
        'Location' => $breakdown?->l,
        'Value' => $breakdown?->v,
    ], fn ($score) => $score !== null);
@endphp

<div class="border-t border-line py-8">
    <div class="flex flex-wrap items-baseline gap-3">
        <h2 class="text-xl font-bold text-ink">
            @if ($listing->rating_count > 0)
                <span class="num"><span class="text-gold">★</span>
                    {{ number_format((float) $listing->rating_avg, 2) }}</span>
                · {{ $listing->rating_count }} {{ Str::plural('review', $listing->rating_count) }}
            @else
                Reviews
            @endif
        </h2>
    </div>

    @if ($reviews->isEmpty())
        <p class="mt-3 text-muted">
            No reviews yet. Only guests who have actually stayed here can write one, so this fills up
            after the first few stays.
        </p>
    @else
        @if ($scores)
            {{-- Score bars, as in the reference layout --}}
            <dl class="mt-6 grid gap-x-10 gap-y-3 sm:grid-cols-2">
                @foreach ($scores as $label => $score)
                    <div class="flex items-center gap-4">
                        <dt class="w-28 shrink-0 text-sm">{{ $label }}</dt>
                        <dd class="flex flex-1 items-center gap-3">
                            <span class="h-1 flex-1 overflow-hidden rounded-full bg-line">
                                <span class="block h-full rounded-full bg-brand"
                                      style="width: {{ round(($score / 5) * 100) }}%"></span>
                            </span>
                            <span class="num w-8 text-right text-sm font-semibold text-ink">
                                {{ number_format((float) $score, 1) }}
                            </span>
                        </dd>
                    </div>
                @endforeach
            </dl>
        @endif

        <div class="mt-8 grid gap-x-10 gap-y-7 sm:grid-cols-2">
            @foreach ($reviews as $review)
                <article class="rounded-2xl bg-white p-5 shadow-pill">
                    <div class="flex items-center gap-3">
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand-wash font-bold text-brand-on">
                            {{ Str::upper(Str::substr($review->authorLabel(), 0, 1)) }}
                        </span>
                        <div class="min-w-0">
                            <p class="font-semibold text-ink">{{ $review->authorLabel() }}</p>
                            <p class="num text-xs text-muted">
                                <span class="text-gold">{{ str_repeat('★', $review->rating) }}</span>
                                · {{ $review->created_at->format('F Y') }}
                            </p>
                        </div>
                    </div>

                    <p class="mt-3 text-[15px] leading-relaxed">{{ $review->comment }}</p>

                    @if ($review->host_reply)
                        <div class="mt-4 rounded-xl bg-shell p-3.5">
                            <p class="text-xs font-semibold text-ink">Reply from the host</p>
                            <p class="mt-1 text-sm">{{ $review->host_reply }}</p>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>

        @if ($listing->rating_count > 6)
            <p class="mt-6 text-sm text-muted">Showing the 6 most recent of {{ $listing->rating_count }}.</p>
        @endif
    @endif
</div>
