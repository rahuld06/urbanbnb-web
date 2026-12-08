<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Append-only. Updating or deleting an audit row throws, because a log that can
 * be rewritten proves nothing in a dispute.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['old_value' => 'array', 'new_value' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new RuntimeException('Audit entries cannot be changed.'));
        static::deleting(fn () => throw new RuntimeException('Audit entries cannot be deleted.'));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    /** Human wording for the action, falling back to the raw key. */
    public function label(): string
    {
        return match ($this->action) {
            'host.approved' => 'Approved a host',
            'host.rejected' => 'Rejected a host application',
            'listing.approved' => 'Published a listing',
            'listing.rejected' => 'Sent a listing back',
            'listing.unpublished' => 'Unpublished a listing',
            'listing.edited' => 'Edited a listing',
            'document.verified' => 'Verified a document',
            'document.rejected' => 'Rejected a document',
            'user.suspended' => 'Suspended an account',
            'user.deleted' => 'Deleted an account',
            'host.legal_details_saved' => 'Saved tax and legal details',
            'account.contact_verified' => 'Verified a mobile number or email',
            'host.kyc_downloaded' => 'Downloaded KYC documents',
            'host.moved_to_pending' => 'Moved a host back to pending review',
            'user.restored' => 'Restored an account',
            'escrow.released' => 'Released a payout',
            'escrow.refunded' => 'Refunded a guest',
            'escrow.frozen' => 'Froze a payment',
            'escrow.unfrozen' => 'Unfroze a payment',
            'dispute.resolved' => 'Resolved a dispute',
            'review.hidden' => 'Hid a review',
            'review.restored' => 'Restored a review',
            'settings.changed' => 'Changed platform settings',
            'ticket.status_changed' => 'Changed a ticket status',
            'calendar.blocked' => 'Blocked calendar dates',
            'export.csv' => 'Downloaded a CSV',
            'import.csv' => 'Uploaded a CSV',
            default => str($this->action)->replace('.', ' ')->headline()->toString(),
        };
    }
}
