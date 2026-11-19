{{-- Nearby location button — include near the "Where" input --}}
<button type="button" id="nearbyBtn"
    class="inline-flex items-center gap-1 text-xs text-brand font-medium mt-1 hover:underline"
    onclick="useNearby()">
    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
              d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
    </svg>
    Use my location
</button>
<input type="hidden" name="lat" id="searchLat">
<input type="hidden" name="lng" id="searchLng">

<script>
function useNearby() {
    const btn = document.getElementById('nearbyBtn');
    if (!navigator.geolocation) { alert('Geolocation not supported'); return; }
    btn.textContent = 'Locating…';
    btn.disabled = true;
    navigator.geolocation.getCurrentPosition(async pos => {
        const { latitude: lat, longitude: lng } = pos.coords;
        document.getElementById('searchLat').value = lat;
        document.getElementById('searchLng').value = lng;
        try {
            const res = await fetch(`/api/v1/nearby-location?lat=${lat}&lng=${lng}`);
            const data = await res.json();
            const cityInput = document.querySelector('input[name="city"], input[name="where"]');
            if (cityInput) cityInput.value = data.label || 'Nearby';
            btn.textContent = '📍 ' + (data.label || 'Nearby');
        } catch(e) {
            btn.textContent = 'Use my location';
        }
        btn.disabled = false;
    }, () => {
        btn.textContent = 'Use my location';
        btn.disabled = false;
    });
}
</script>
