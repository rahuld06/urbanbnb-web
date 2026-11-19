<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\App;

use App\Http\Controllers\Controller;
use App\Models\DeviceToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Push registration for the Flutter apps, and the three alert switches.
 *
 * The app calls POST /devices after sign-in and whenever Firebase hands it a new
 * token, and DELETE /devices on sign-out. A token belongs to whoever registered
 * it last: if two accounts share a phone, the person currently signed in receives
 * the alerts, never the previous one.
 */
class DeviceController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'min:20', 'max:1024'],
            'platform' => ['required', Rule::in(['android', 'ios', 'web'])],
            'app_version' => ['nullable', 'string', 'max:20'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $user = $request->user();

        DeviceToken::query()->updateOrCreate(
            ['token_hash' => DeviceToken::hash($data['token'])],
            [
                'user_id' => $user->id,   // moves the token if another account had it
                'token' => $data['token'],
                'platform' => $data['platform'],
                'app_version' => $data['app_version'] ?? null,
                'device_name' => $data['device_name'] ?? null,
                'last_seen_at' => now(),
            ],
        );

        // A runaway client cannot hoard rows: keep the most recently seen few.
        $keep = (int) config('notify.push.max_tokens_per_user', 10);
        $user->deviceTokens()->orderByDesc('last_seen_at')->orderByDesc('id')->skip($keep)->take(1000)->get()
            ->each->delete();

        return response()->json(['registered' => true], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:1024']]);

        $request->user()->deviceTokens()->where('token_hash', DeviceToken::hash($data['token']))->delete();

        return response()->json(['registered' => false]);
    }

    public function channels(Request $request): JsonResponse
    {
        return response()->json(['channels' => $this->present($request)]);
    }

    public function updateChannels(Request $request): JsonResponse
    {
        $data = $request->validate([
            'push' => ['sometimes', 'boolean'],
            'sms' => ['sometimes', 'boolean'],
            'whatsapp' => ['sometimes', 'boolean'],
        ]);

        $request->user()->forceFill([
            'channel_preferences' => [...($request->user()->channel_preferences ?? []), ...$data],
        ])->save();

        return response()->json(['channels' => $this->present($request)]);
    }

    /** @return array<string, mixed> */
    private function present(Request $request): array
    {
        $user = $request->user();

        return [
            'push' => $user->wantsChannel('push'),
            'sms' => $user->wantsChannel('sms'),
            'whatsapp' => $user->wantsChannel('whatsapp'),
            // Texts go only to a verified number; the app can show why nothing arrives.
            'phone_verified' => (bool) $user->is_phone_verified,
            'devices' => $user->deviceTokens()->count(),
        ];
    }
}
