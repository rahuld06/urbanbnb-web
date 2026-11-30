<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Models\Message;
use App\Models\MessageThread;
use App\Support\VideoDuration;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Chat media, the same for website and apps:
 *   photo  taken with the camera just now, with the GPS position and time it was taken
 *   video  at most 10 seconds (checked here from the file itself, not only on the phone)
 */
final class MessageMedia
{
    public const MAX_VIDEO_MS = 10_500;   // 10 s, with half a second for encoder rounding

    public const DISK = 'local';

    /** Rules to merge into the send request. The body becomes optional when a file is attached. */
    public static function rules(): array
    {
        return [
            'body' => ['nullable', 'required_without_all:photo,video', 'string', 'max:2000'],
            'photo' => ['nullable', 'prohibits:video', 'file', 'max:10240',
                'mimetypes:image/jpeg,image/png,image/webp,image/heic,image/heif'],
            // The container itself is checked when its length is read (VideoDuration).
            'video' => ['nullable', 'file', 'max:20480', 'extensions:mp4,mov,m4v,3gp'],
            'latitude' => ['required_with:photo', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_with:photo', 'nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'captured_at' => ['required_with:photo,video', 'nullable', 'date'],
        ];
    }

    public static function messages(): array
    {
        return [
            'latitude.required_with' => 'Allow location so the photo carries where it was taken.',
            'longitude.required_with' => 'Allow location so the photo carries where it was taken.',
            'video.max' => 'Videos can be at most 20 MB. Record a shorter clip.',
            'video.extensions' => 'Record the video with your phone camera (MP4).',
            'photo.mimetypes' => 'Take the photo with your camera (JPEG, PNG or HEIC).',
        ];
    }

    /**
     * Stores the file and returns the message columns, or null when nothing was attached.
     *
     * @return array<string, mixed>|null
     */
    public static function store(MessageThread $thread, Request $request): ?array
    {
        /** @var UploadedFile|null $file */
        $file = $request->file('photo') ?? $request->file('video');
        if (! $file) {
            return null;
        }
        $kind = $request->hasFile('photo') ? 'photo' : 'video';

        // "Live": taken moments ago, not an old picture from the gallery.
        $captured = CarbonImmutable::parse((string) $request->input('captured_at'));
        if ($captured->lt(now()->subMinutes(10)) || $captured->gt(now()->addMinutes(2))) {
            throw ValidationException::withMessages(['captured_at' => 'Send a photo or video taken just now with the camera.']);
        }

        $videoMs = null;
        if ($kind === 'video') {
            $videoMs = VideoDuration::milliseconds($file->getRealPath());
            if ($videoMs === null) {
                throw ValidationException::withMessages(['video' => 'Could not read this video. Record it with your phone camera (MP4).']);
            }
            if ($videoMs > self::MAX_VIDEO_MS) {
                throw ValidationException::withMessages(['video' => 'Videos can be at most 10 seconds. This one is '
                    .number_format($videoMs / 1000, 1).' seconds.']);
            }
        }

        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: ($kind === 'photo' ? 'jpg' : 'mp4'));
        $path = $file->storeAs("messages/{$thread->id}", Str::uuid().'.'.$ext, self::DISK);

        return [
            'attachment_path' => $path,
            'attachment_kind' => $kind,
            'attachment_mime' => $file->getMimeType(),
            'attachment_bytes' => $file->getSize(),
            'video_ms' => $videoMs,
            'latitude' => $kind === 'photo' ? $request->input('latitude') : ($request->input('latitude') ?: null),
            'longitude' => $kind === 'photo' ? $request->input('longitude') : ($request->input('longitude') ?: null),
            'location_accuracy_m' => $request->filled('accuracy') ? (int) round((float) $request->input('accuracy')) : null,
            'captured_at' => $captured,
        ];
    }

    /** A link that works for two hours (website <img>/<video>, and the apps without extra headers). */
    public static function url(Message $m): ?string
    {
        return $m->attachment_path ? URL::temporarySignedRoute('signed.message-media', now()->addHours(2), ['message' => $m->id]) : null;
    }

    /** What the apps get for a message's attachment. */
    public static function present(Message $m): ?array
    {
        if (! $m->attachment_path) {
            return null;
        }

        return [
            'kind' => $m->attachment_kind,
            'url' => self::url($m),
            'mime' => $m->attachment_mime,
            'video_ms' => $m->video_ms,
            'latitude' => $m->latitude !== null ? (float) $m->latitude : null,
            'longitude' => $m->longitude !== null ? (float) $m->longitude : null,
            'accuracy_m' => $m->location_accuracy_m,
            'captured_at' => $m->captured_at?->toIso8601String(),
        ];
    }

    /** One line under a photo: where and when it was taken. */
    public static function caption(Message $m): ?string
    {
        if ($m->latitude === null || $m->longitude === null) {
            return $m->captured_at ? 'Taken '.$m->captured_at->timezone('Asia/Kolkata')->format('j M, g:i a') : null;
        }

        return sprintf('📍 %.5f, %.5f%s · %s', $m->latitude, $m->longitude,
            $m->location_accuracy_m ? ' (±'.$m->location_accuracy_m.' m)' : '',
            $m->captured_at?->timezone('Asia/Kolkata')->format('j M, g:i a') ?? '');
    }
}
