@extends('layouts.app')
@section('title', 'Messages with '.($other->name ?? 'your host'))

@section('content')
<div class="mx-auto max-w-2xl">
    <a href="{{ route('messages') }}" class="link-quiet text-sm">← All messages</a>

    {{-- Who and which stay --}}
    <div class="card mt-4 flex flex-wrap items-center gap-4 p-4">
        <span class="grid h-11 w-11 shrink-0 place-items-center rounded-full bg-brand-wash font-bold text-brand-on">
            {{ Str::upper(Str::substr($other->name ?? '?', 0, 1)) }}
        </span>
        <div class="min-w-[12rem] flex-1">
            <p class="font-bold text-ink">{{ $other->name ?? 'UrbanBNB' }}</p>
            <p class="text-sm text-muted">{{ $isHost ? 'Your guest' : 'Your host' }}</p>
        </div>
        <div class="text-right">
            <a href="{{ route('stays.show', $thread->listing) }}" class="text-sm font-semibold text-ink hover:underline">
                {{ $thread->listing->title }}
            </a>
            <p class="num text-xs text-muted">
                {{ $thread->booking->reference }} ·
                {{ $thread->booking->check_in_date->format('j M') }} –
                {{ $thread->booking->check_out_date->format('j M Y') }}
            </p>
        </div>
    </div>

    {{-- The conversation --}}
    <div id="chat-messages" class="mt-5 space-y-3">
        @foreach ($thread->messages as $message)
            @if ($message->is_system && str_contains($message->body, "\n"))
                <div class="card p-4 text-sm leading-relaxed text-ink">
                    @foreach (explode("\n", $message->body) as $line)
                        @if (Str::startsWith($line, [url('/').'/', 'https://www.google.com/maps/']))
                            <a href="{{ $line }}" target="_blank" rel="noopener" class="block break-all underline">{{ $line }}</a>
                        @else
                            <p class="min-h-[0.75rem] break-words">{{ $line }}</p>
                        @endif
                    @endforeach
                </div>
            @elseif ($message->is_system)
                <p class="mx-auto max-w-[36ch] rounded-full bg-shell px-4 py-2 text-center text-xs text-muted">
                    {{ $message->body }}
                </p>
            @else
                @php 
                    $mine = $message->sender_id === auth()->id();
                    $hidden = $thread->hidesMediaFrom(auth()->user(), $message);
                    $mediaUrl = $hidden ? null : \App\Services\Messaging\MessageMedia::url($message);
                    $body = $thread->bodyFor(auth()->user(), $message);
                @endphp
                <div class="flex {{ $mine ? 'justify-end' : 'justify-start' }}">
                    <div class="max-w-[80%]">
                        @if ($mediaUrl && $message->attachment_kind === 'photo')
                            <a href="{{ $mediaUrl }}" target="_blank" rel="noopener">
                                <img src="{{ $mediaUrl }}" alt="Photo from {{ $message->sender?->name }}" loading="lazy"
                                     class="max-h-80 w-auto rounded-2xl border border-line">
                            </a>
                        @elseif ($mediaUrl && $message->attachment_kind === 'video')
                            <video src="{{ $mediaUrl }}" controls playsinline preload="metadata"
                                   class="max-h-80 w-full rounded-2xl border border-line bg-black"></video>
                        @endif
                        @if (! $hidden && ($caption = \App\Services\Messaging\MessageMedia::caption($message)))
                            <p class="mt-1 px-1 text-[11px] text-muted {{ $mine ? 'text-right' : '' }}">
                                @if ($message->latitude !== null)
                                    <a class="underline" target="_blank" rel="noopener"
                                       href="https://www.google.com/maps?q={{ $message->latitude }},{{ $message->longitude }}">{{ $caption }}</a>
                                @else
                                    {{ $caption }}
                                @endif
                            </p>
                        @endif
                        @if (trim($body) !== '')
                        <div class="rounded-2xl px-4 py-3 text-[15px] leading-relaxed {{ $mediaUrl ? 'mt-2' : '' }}
                                    {{ $mine ? 'bg-brand text-brand-on' : 'bg-white shadow-pill' }}">
                            {{ $body }}
                        </div>
                        @endif
                        <p class="num mt-1 px-1 text-[11px] text-muted {{ $mine ? 'text-right' : '' }}">
                            {{ $message->created_at->format('j M, g:ia') }}
                            @if ($mine && $message->read_at) · read @endif
                        </p>
                    </div>
                </div>
            @endif
        @endforeach
    </div>

    {{-- Write --}}
    @if ($thread->is_closed)
        <p class="card mt-5 p-4 text-center text-sm text-muted">
            This conversation is closed. Contact us if you still need help with this stay.
        </p>
    @else
        @if ($errors->any())
            <p class="mt-5 rounded-xl bg-[#FDF3F1] px-4 py-3 text-sm text-[#9F2C1E]">{{ $errors->first() }}</p>
        @endif
        <form id="chat-form" method="POST" action="{{ route('messages.store', $thread) }}" enctype="multipart/form-data" class="card mt-5 p-4">
            @csrf
            <label class="block">
                <span class="sr-only">Your message</span>
                <textarea name="body" rows="3" maxlength="2000" class="field"
                          placeholder="Ask about arrival times, directions, anything about the stay…"></textarea>
            </label>

            {{-- Live camera photo (with GPS) and a video of at most 10 seconds. --}}
            <input type="file" id="chat-photo" name="photo" accept="image/*" capture="environment" class="hidden">
            <input type="file" id="chat-video" name="video" accept="video/mp4,video/quicktime,video/3gpp,video/*" capture="environment" class="hidden">
            <input type="hidden" name="latitude"><input type="hidden" name="longitude">
            <input type="hidden" name="accuracy"><input type="hidden" name="captured_at">
            <p id="chat-media-status" class="mt-2 hidden text-sm text-muted" role="status"></p>

            <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                <div class="flex gap-2">
                    <button type="button" id="chat-photo-btn" class="btn btn-outline">📷 Live photo</button>
                    <button type="button" id="chat-video-btn" class="btn btn-outline">🎥 Video (10s)</button>
                </div>
                <button id="chat-send" class="btn btn-primary">Send</button>
            </div>
            <p class="mt-2 text-xs text-muted">
                Keep it here. Payments or plans agreed elsewhere are not covered.
            </p>
        </form>
        {{-- The same shape as your own messages above --}}
        <template id="chat-mine">
            <div class="flex justify-end">
                <div class="max-w-[80%]">
                    <div data-body class="rounded-2xl px-4 py-3 text-[15px] leading-relaxed bg-brand text-brand-on"></div>
                    <p data-when class="num mt-1 px-1 text-[11px] text-muted text-right">Sending…</p>
                </div>
            </div>
        </template>
        <script>
          (function () {
            var form = document.getElementById('chat-form');
            var status = document.getElementById('chat-media-status');
            var photo = document.getElementById('chat-photo');
            var video = document.getElementById('chat-video');
            var say = function (t) { status.textContent = t; status.classList.remove('hidden'); };
            var reset = function (input) { input.value = ''; };

            // Text shows in the conversation at once; photos and videos still load the page.
            var send = document.getElementById('chat-send');
            form.addEventListener('submit', async function (event) {
              var text = form.body.value.trim();
              if (!text) return;
              event.preventDefault();
              if (send.disabled) return;

              var data = new FormData(form);
              ['photo', 'video'].forEach(function (name) { data.delete(name); });
              var bubble = document.getElementById('chat-mine').content.firstElementChild.cloneNode(true);
              bubble.querySelector('[data-body]').textContent = text;
              document.getElementById('chat-messages').append(bubble);
              form.body.value = '';
              send.disabled = true;

              try {
                var result = await instant.post(form.action, data);
                bubble.querySelector('[data-when]').textContent = result.sent_at;
                if (result.warning) instant.notice(result.warning);
              } catch (error) {
                bubble.remove();
                form.body.value = form.body.value ? text + '\n' + form.body.value : text;
                instant.notice(error.message);
              }
              send.disabled = false;
            });

            document.getElementById('chat-photo-btn').addEventListener('click', function () { photo.click(); });
            document.getElementById('chat-video-btn').addEventListener('click', function () { video.click(); });

            // Photo: needs the position where it was taken.
            photo.addEventListener('change', function () {
              if (!photo.files.length) return;
              if (!navigator.geolocation) { say('This browser cannot share location, so the photo cannot be sent.'); reset(photo); return; }
              say('Getting your location…');
              navigator.geolocation.getCurrentPosition(function (pos) {
                form.latitude.value = pos.coords.latitude;
                form.longitude.value = pos.coords.longitude;
                form.accuracy.value = Math.round(pos.coords.accuracy || 0);
                form.captured_at.value = new Date().toISOString();
                say('Sending photo…');
                form.submit();
              }, function () {
                say('Allow location for this site to send a live photo. It shows where the photo was taken.');
                reset(photo);
              }, { enableHighAccuracy: true, timeout: 20000, maximumAge: 0 });
            });

            // Video: at most 10 seconds (the server checks again).
            video.addEventListener('change', function () {
              if (!video.files.length) return;
              var file = video.files[0];
              if (file.size > 20 * 1024 * 1024) { say('Videos can be at most 20 MB. Record a shorter clip.'); reset(video); return; }
              var probe = document.createElement('video');
              probe.preload = 'metadata';
              probe.onloadedmetadata = function () {
                URL.revokeObjectURL(probe.src);
                if (probe.duration > 10.5) { say('Videos can be at most 10 seconds. This one is ' + probe.duration.toFixed(1) + ' seconds.'); reset(video); return; }
                form.captured_at.value = new Date().toISOString();
                say('Sending video…');
                form.submit();
              };
              probe.onerror = function () { say('Could not read this video. Record it with your phone camera.'); reset(video); };
              probe.src = URL.createObjectURL(file);
            });
          })();
        </script>
    @endif

    <p class="mt-4 text-center text-xs text-muted">
        Need us instead? <a href="{{ route('support') }}" class="link-quiet">Contact UrbanBNB</a>
    </p>
</div>
@endsection
