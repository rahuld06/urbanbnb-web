@if ($guest->guest_rating_count > 0)
    <span class="num ml-2 text-sm font-normal text-muted">★ {{ number_format((float) $guest->guest_rating_avg, 2) }} from hosts ({{ $guest->guest_rating_count }})</span>
@else
    <span class="ml-2 text-sm font-normal text-muted">New guest, no host reviews yet</span>
@endif
