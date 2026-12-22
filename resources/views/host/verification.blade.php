@extends('layouts.app')
@section('title', 'Verification')

@section('content')
<div class="mx-auto max-w-3xl">
    <h1 class="text-[26px] font-bold text-ink">Verification</h1>
    <p class="mt-2 max-w-[62ch]">
        Guests are paying before they arrive, so we check who you are and that the place is yours before
        your first listing goes live. Files are private and only our review team can open them.
    </p>

    @php
        $requiredDone = collect($items)->where('required', true)->where('satisfied', true)->count();
        $requiredTotal = collect($items)->where('required', true)->count();
    @endphp

    <div class="mt-6 rounded-xl border p-5 {{ $complete ? 'border-brand/40 bg-brand-wash' : 'border-vault/30 bg-vault-wash' }}">
        <p class="font-bold {{ $complete ? 'text-brand-on' : 'text-vault' }}">
            {{ $complete ? 'Everything required is verified' : "{$requiredDone} of {$requiredTotal} required documents verified" }}
        </p>
        <p class="mt-1 text-sm {{ $complete ? 'text-brand-on' : 'text-vault' }}">
            @if ($complete)
                @if ($profile?->status->value === 'approved')
                    Your account is approved. You can publish listings and receive payouts.
                @else
                    Nothing more to send. Our team makes the final decision on your account.
                @endif
            @else
                Send the ones marked required. We check them within a day.
            @endif
        </p>
    </div>

    @include('host.partials.verify-contacts', ['user' => auth()->user()])

    @if (! auth()->user()->contactsMissing())
    <section class="card mt-6 flex flex-wrap items-center gap-4 p-5">
        <div class="min-w-[16rem] flex-1">
            <h2 class="font-bold text-ink">
                Tax and legal details
                <span class="ml-1 text-sm font-semibold text-vault">Required</span>
            </h2>
            <p class="mt-1 text-sm text-muted">
                @if ($legalMissing === [])
                    Saved: PAN, legal name, role, date of birth, home and property address, property location, photo ID number and host agreement.
                @else
                    Still needed: {{ implode(', ', $legalMissing) }}.
                @endif
            </p>
        </div>
        <a href="{{ route('host.legal-details') }}" class="btn {{ $legalMissing === [] ? 'btn-outline' : 'btn-primary' }}">
            {{ $legalMissing === [] ? 'Review' : 'Add details' }}
        </a>
    </section>

    <div class="mt-4 space-y-4">
        @foreach ($items as $item)
            @php $doc = $item['document']; @endphp
            @php $status = $item['status']?->value; @endphp
            <section class="card p-5">
                <div class="flex flex-wrap items-start gap-3">
                    <div class="min-w-[16rem] flex-1">
                        <h2 class="font-bold text-ink">
                            {{ $item['type']->label() }}{{ $item['sides'] > 1 ? ' ('.\App\Enums\VerificationDocumentType::sideLabel($item['side'], $profile?->id_document_type).')' : '' }}
                            @if ($item['required'])
                                <span class="ml-1 text-sm font-semibold text-vault">Required</span>
                            @else
                                <span class="ml-1 text-sm font-normal text-muted">Optional</span>
                            @endif
                        </h2>
                        <p class="mt-1 text-sm text-muted">{{ $item['type']->help() }}</p>
                    </div>

                    <span class="rounded-full px-3 py-1 text-xs font-semibold
                        {{ $status === 'approved' ? 'bg-brand-wash text-brand-on'
                           : ($status === 'rejected' ? 'bg-[#FDF3F1] text-[#B3261E]'
                           : ($status === 'pending' ? 'bg-vault-wash text-vault' : 'bg-shell text-muted')) }}">
                        {{ $item['status']?->label() ?? 'Not sent' }}
                    </span>
                </div>

                @if ($doc)
                    <p class="mt-3 text-sm">
                        <span class="font-medium text-ink">{{ $doc->original_name }}</span>
                        <span class="num text-muted">· {{ number_format($doc->size_bytes / 1024) }} KB · sent {{ $doc->created_at->diffForHumans() }}</span>
                    </p>
                    @if ($status === 'rejected' && $doc->rejection_reason)
                        <p class="mt-2 rounded-lg bg-[#FDF3F1] px-3 py-2 text-sm text-[#B3261E]">
                            {{ $doc->rejection_reason }}
                        </p>
                    @endif
                    @if ($status === 'pending')
                        <form method="POST" action="{{ route('host.verification.destroy', $doc) }}" class="mt-3">
                            @csrf @method('DELETE')
                            <button class="text-sm font-semibold text-[#B3261E] underline">Remove and send a different file</button>
                        </form>
                    @endif
                @endif

                @if ($status !== 'approved' && $status !== 'pending')
                    <form method="POST" action="{{ route('host.verification.store') }}" enctype="multipart/form-data"
                          class="mt-4 flex flex-wrap items-center gap-3">
                        @csrf
                        <input type="hidden" name="type" value="{{ $item['type']->value }}">
                        <input type="hidden" name="side" value="{{ $item['side'] }}">
                        @if ($item['type']->isLivePhoto())
                            {{-- Taken here with the camera (no gallery), stamped with the GPS position. --}}
                            <div data-live-photo class="w-full">
                                <video playsinline muted class="hidden w-full max-w-xs rounded-xl bg-black" data-video></video>
                                <img alt="Your live photo" class="hidden w-full max-w-xs rounded-xl" data-preview>
                                <input type="file" name="document" class="hidden" data-file>
                                <input type="hidden" name="latitude" data-lat>
                                <input type="hidden" name="longitude" data-lng>
                                <input type="hidden" name="accuracy" data-acc>
                                <input type="hidden" name="captured_at" data-at>
                                <p class="mt-2 text-sm text-muted" data-msg>Uses your camera and location. Allow both when your browser asks.</p>
                                <div class="mt-3 flex flex-wrap gap-3">
                                    <button type="button" class="btn btn-outline" data-start>Open camera</button>
                                    <button type="button" class="btn btn-outline hidden" data-snap>Take photo</button>
                                    <button class="btn btn-primary hidden" data-send>Send photo</button>
                                </div>
                            </div>
                        @else
                            <input type="file" name="document" accept=".jpg,.jpeg,.png,.webp,.pdf" required class="text-sm">
                            <button class="btn btn-outline">{{ $status === 'rejected' ? 'Send a new file' : 'Send file' }}</button>
                        @endif
                    </form>
                @endif
            </section>
        @endforeach
    </div>
    @endif

    <p class="mt-6 text-sm text-muted">
        Do not send your full Aadhaar number. Mask the first eight digits, or send a different photo ID.
    </p>
    @include('partials.support-email', ['audience' => 'host'])
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-live-photo]').forEach((box) => {
    const $ = (sel) => box.querySelector(sel);
    const video = $('[data-video]'), preview = $('[data-preview]'), start = $('[data-start]'), snap = $('[data-snap]'), send = $('[data-send]');
    const say = (text) => { $('[data-msg]').textContent = text; };
    const show = (el, on) => el.classList.toggle('hidden', !on);
    let stream = null;

    start.addEventListener('click', async () => {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            return say('This browser cannot open the camera. Open this page on your phone in Chrome or Safari.');
        }
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' }, audio: false });
        } catch (e) {
            return say('The camera is blocked. Allow camera access for this site in your browser settings, then try again.');
        }
        video.srcObject = stream;
        await video.play();
        show(video, true); show(preview, false); show(start, false); show(snap, true); show(send, false);
        say('Face the camera in good light, no sunglasses or cap, then take the photo.');
    });

    snap.addEventListener('click', () => {
        const canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        canvas.getContext('2d').drawImage(video, 0, 0);
        stream.getTracks().forEach((t) => t.stop());
        show(video, false); show(snap, false);
        start.textContent = 'Retake';
        canvas.toBlob((blob) => {
            const files = new DataTransfer();
            files.items.add(new File([blob], 'live-photo.jpg', { type: 'image/jpeg' }));
            $('[data-file]').files = files.files;
            $('[data-at]').value = new Date().toISOString();
            preview.src = URL.createObjectURL(blob);
            show(preview, true);
            if (!navigator.geolocation) {
                show(start, true);
                return say('This browser cannot share your location. Open this page on your phone.');
            }
            say('Getting your location…');
            navigator.geolocation.getCurrentPosition((pos) => {
                $('[data-lat]').value = pos.coords.latitude;
                $('[data-lng]').value = pos.coords.longitude;
                $('[data-acc]').value = Math.round(pos.coords.accuracy);
                say('Photo and location ready. Send it, or retake.');
                show(start, true); show(send, true);
            }, () => {
                say('Location is blocked. Allow location for this site in your browser settings, then retake the photo.');
                show(start, true);
            }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
        }, 'image/jpeg', 0.85);
    });
});
</script>
@endpush
