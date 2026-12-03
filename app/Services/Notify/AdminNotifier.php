<?php

declare(strict_types=1);

namespace App\Services\Notify;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Notifications\Notification as Message;
use Illuminate\Support\Facades\Notification;
use Throwable;

/** One place the observers use to reach the team: every active admin account, plus NOTIFY_ADMIN_EMAILS. */
final class AdminNotifier
{
    public static function send(Message $message): void
    {
        $admins = User::query()->where('role', UserRole::Admin)->where('is_active', true)->get();
        Notification::send($admins, $message);

        $extra = array_filter(array_map('trim', explode(',', (string) config('notify.admin_emails'))));
        $known = $admins->pluck('email')->map(fn ($e) => strtolower((string) $e))->all();
        foreach ($extra as $email) {
            if (! in_array(strtolower($email), $known, true)) {
                Notification::route('mail', $email)->notify(clone $message);
            }
        }
    }

    /** Runs an observer's messages; a failed alert must never undo or block the change it is about. */
    public static function safely(Closure $work): void
    {
        try {
            $work();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
