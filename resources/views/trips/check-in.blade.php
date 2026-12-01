@extends('layouts.app')
@section('title', 'Check in')

@section('content')
<div class="mx-auto max-w-xl">
    <a href="{{ route('trips') }}" class="text-sm text-muted">← Your trips</a>
    <h1 class="mt-3 font-display text-[1.8rem] font-extrabold text-ink">Check in to {{ $booking->listing->title }}</h1>
    <p class="mt-2 text-muted">Scan the QR your host shows you (or type the code under it), then check the room.</p>

    @if (session('error'))
        <p class="mt-5 rounded-xl bg-[#FDF3F1] px-4 py-3 text-sm text-[#9F2C1E]">{{ session('error') }}</p>
    @endif
    @if ($errors->any())
        <p class="mt-5 rounded-xl bg-[#FDF3F1] px-4 py-3 text-sm text-[#9F2C1E]">{{ $errors->first() }}</p>
    @endif

    <form method="POST" action="{{ route('trips.check-in.store', $booking) }}" class="card mt-6 space-y-5 p-5">
        @csrf
        <div>
            <label class="label" for="code">Host's check-in code</label>
            <div class="mt-1 flex gap-2">
                <input id="code" name="code" required value="{{ old('code') }}" maxlength="80" autocomplete="off"
                       class="field num flex-1 uppercase" placeholder="10 characters under the QR">
                <button type="button" id="scan-btn" class="btn btn-outline">📷 Scan</button>
            </div>
            <div id="scanner" class="mt-3 hidden overflow-hidden rounded-xl"></div>
        </div>

        <fieldset>
            <legend class="label">Is everything as booked?</legend>
            <p class="text-xs text-muted">Tick what is right. Anything left unticked is reported to your host and to us.</p>
            <div class="mt-2 space-y-2">
                @foreach (config('stays.check_in') as $key => $label)
                    <label class="flex items-start gap-3 rounded-xl border border-line px-3 py-2">
                        <input type="hidden" name="check[{{ $key }}]" value="0">
                        <input type="checkbox" name="check[{{ $key }}]" value="1" class="mt-1 accent-[#16C047]" @checked(old("check.$key", '1') === '1')>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <label class="block">
            <span class="label">Anything to note? (optional)</span>
            <textarea name="notes" rows="3" maxlength="2000" class="field" placeholder="e.g. geyser not heating">{{ old('notes') }}</textarea>
        </label>

        <button class="btn btn-primary w-full">Confirm check-in</button>
    </form>
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
  (function () {
    var btn = document.getElementById('scan-btn'), box = document.getElementById('scanner'), input = document.getElementById('code'), reader;
    btn.addEventListener('click', function () {
      if (!window.Html5Qrcode) { alert('The scanner could not load. Type the code under the QR instead.'); return; }
      box.classList.remove('hidden');
      reader = reader || new Html5Qrcode('scanner');
      reader.start({ facingMode: 'environment' }, { fps: 10, qrbox: 220 }, function (text) {
        input.value = text;
        reader.stop(); box.classList.add('hidden');
      }).catch(function () { alert('Allow the camera to scan, or type the code under the QR.'); box.classList.add('hidden'); });
    });
  })();
</script>
@endsection
