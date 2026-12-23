<?php

declare(strict_types=1);

namespace App\Services\Notify;

use App\Enums\UserRole;
use App\Models\NotificationLog;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Channels\WhatsAppChannel;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobFailed;
use Throwable;

/**
 * Records every notification the app sends, old and new, by listening to
 * Laravel's own events. "sent" means handed to the mail server or provider
 * without an error. Logging problems are reported, never allowed to stop a message.
 */
final class DeliveryLog
{
    public function subscribe(Dispatcher $events): void
    {
        $events->listen(NotificationSending::class, function (NotificationSending $e): void {
            $this->write($e->notifiable, $e->notification, $e->channel, 'sending');
        });
        $events->listen(NotificationSent::class, function (NotificationSent $e): void {
            $this->write($e->notifiable, $e->notification, $e->channel, self::switchedOff($e->channel) ? 'off' : 'sent');
        });
        $events->listen(NotificationFailed::class, function (NotificationFailed $e): void {
            $x = $e->data['exception'] ?? null;
            $this->write($e->notifiable, $e->notification, $e->channel, 'failed', $x instanceof Throwable ? $x->getMessage() : null);
        });
        // A worker killed by a timeout never reaches the events above.
        $events->listen(JobFailed::class, function (JobFailed $e): void {
            try {
                $command = (string) ($e->job->payload()['data']['command'] ?? '');
                if (! str_contains($command, 'SendQueuedNotifications')) {
                    return;
                }
                $command = unserialize($command);
                if ($command instanceof SendQueuedNotifications) {
                    foreach ($command->notifiables as $notifiable) {
                        foreach ($command->channels ?? [] as $channel) {
                            $this->write($notifiable, $command->notification, $channel, 'failed', $e->exception->getMessage());
                        }
                    }
                }
            } catch (Throwable $x) {
                report($x);
            }
        });
    }

    private function write(object $notifiable, object $notification, string $channel, string $status, ?string $error = null): void
    {
        try {
            $user = $notifiable instanceof User ? $notifiable : null;
            $key = match (true) {
                $user !== null => 'user:'.$user->id,
                $notifiable instanceof AnonymousNotifiable => $channel.':'.implode(',', (array) ($notifiable->routes[$channel] ?? '')),
                default => $notifiable::class,
            };

            $log = NotificationLog::query()->firstOrNew([
                'notification_id' => $notification->id,
                'channel' => self::channelName($channel),
                'recipient_key' => mb_substr($key, 0, 190),
            ]);
            $log->fill([
                'type' => class_basename($notification),
                'user_id' => $user?->id,
                'role' => match ($user?->role) {
                    UserRole::Host => 'host',
                    UserRole::Customer => 'guest',
                    UserRole::Partner => 'partner',
                    default => 'admin',
                },
                'status' => $status,
                'attempts' => (int) ($log->exists ? $log->attempts : 0) + ($status === 'sending' ? 1 : 0),
                'error' => $error === null ? null : mb_substr($error, 0, 1000),
            ])->save();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function channelName(string $channel): string
    {
        return match ($channel) {
            PushChannel::class => 'push',
            SmsChannel::class => 'sms',
            WhatsAppChannel::class => 'whatsapp',
            'database' => 'in-app',
            default => class_basename($channel),
        };
    }

    /** The "log" driver writes a line to the log file and sends nothing. */
    private static function switchedOff(string $channel): bool
    {
        $name = self::channelName($channel);

        return in_array($name, ['push', 'sms', 'whatsapp'], true) && config("notify.{$name}.driver", 'log') === 'log';
    }
}
