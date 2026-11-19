<?php

declare(strict_types=1);

namespace App\Enums;

enum TicketStatus: string
{
    case Open = 'open';
    case Assigned = 'assigned';
    case Investigating = 'investigating';
    case WaitingCustomer = 'waiting_customer';
    case WaitingHost = 'waiting_host';
    case Escalated = 'escalated';
    case Resolved = 'resolved';
    case Closed = 'closed';
    case Reopened = 'reopened';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::Assigned => 'Assigned',
            self::Investigating => 'Looking into it',
            self::WaitingCustomer => 'Waiting for you',
            self::WaitingHost => 'Waiting for the host',
            self::Escalated => 'Escalated',
            self::Resolved => 'Resolved',
            self::Closed => 'Closed',
            self::Reopened => 'Reopened',
        };
    }

    /** Still ours to answer. */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Resolved, self::Closed], true);
    }

    public function color(): string
    {
        return match ($this) {
            self::Resolved, self::Closed => 'success',
            self::Escalated => 'danger',
            self::WaitingCustomer, self::WaitingHost => 'warning',
            default => 'info',
        };
    }
}
