<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

/**
 * One call site for recording that something consequential happened.
 *
 * Deliberately never throws: an audit write failing must not roll back the
 * action it describes. A missing log line is bad; a refund that silently did
 * not happen because logging failed is worse.
 */
final class Audit
{
    public static function record(
        string $action,
        ?Model $entity = null,
        ?string $label = null,
        ?array $old = null,
        ?array $new = null,
        ?string $reason = null,
    ): void {
        try {
            $user = auth()->user();
            $request = request();

            AuditLog::query()->create([
                'actor_id' => $user?->id,
                'actor_role' => $user?->admin_role?->value ?? $user?->role?->value,
                'action' => $action,
                'entity_type' => $entity ? $entity::class : null,
                'entity_id' => $entity?->getKey(),
                'entity_label' => $label ?? self::labelFor($entity),
                'old_value' => $old,
                'new_value' => $new,
                'reason' => $reason,
                'ip' => $request?->ip(),
                'user_agent' => mb_substr((string) $request?->userAgent(), 0, 250),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function labelFor(?Model $entity): ?string
    {
        if ($entity === null) {
            return null;
        }

        foreach (['reference', 'title', 'name', 'email', 'public_id'] as $field) {
            if (! empty($entity->{$field})) {
                return mb_substr((string) $entity->{$field}, 0, 150);
            }
        }

        return null;
    }
}
