<?php

declare(strict_types=1);

namespace App\Services\Escrow;

use App\Enums\EscrowStatus;
use App\Models\EscrowEvent;
use App\Models\EscrowTransaction;
use App\Models\User;

/**
 * Writes hash-chained audit events. Call inside the same DB transaction as the
 * status change so the ledger and the state can never disagree.
 */
final class EscrowLedger
{
    public function record(
        EscrowTransaction $escrow,
        string $event,
        ?EscrowStatus $from,
        EscrowStatus $to,
        int $amountMinor = 0,
        ?User $actor = null,
        string $actorType = 'system',
        ?string $gatewayObjectId = null,
        ?string $note = null,
        array $meta = [],
    ): EscrowEvent {
        $prevHash = EscrowEvent::query()
            ->where('escrow_transaction_id', $escrow->id)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('hash');

        $createdAt = now()->toImmutable();

        $hash = hash('sha256', implode('|', [
            $prevHash ?? 'GENESIS',
            $escrow->reference,
            $event,
            $from?->value ?? '-',
            $to->value,
            $amountMinor,
            $gatewayObjectId ?? '-',
            $actor?->id ?? '-',
            $createdAt->format('Y-m-d\TH:i:s.uP'),
        ]));

        return EscrowEvent::query()->create([
            'escrow_transaction_id' => $escrow->id,
            'event' => $event,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'amount_minor' => $amountMinor,
            'actor_type' => $actor?->isAdmin() ? 'admin' : $actorType,
            'actor_id' => $actor?->id,
            'gateway_object_id' => $gatewayObjectId,
            'note' => $note,
            'meta' => $meta ?: null,
            'prev_hash' => $prevHash,
            'hash' => $hash,
            'created_at' => $createdAt,
        ]);
    }
}
