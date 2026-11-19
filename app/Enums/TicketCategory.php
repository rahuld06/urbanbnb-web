<?php

declare(strict_types=1);

namespace App\Enums;

enum TicketCategory: string
{
    case BookingProblem = 'booking_problem';
    case PaymentOrRefund = 'payment_or_refund';
    case PropertyNotAsDescribed = 'property_not_as_described';
    case HostUnreachable = 'host_unreachable';
    case SafetyConcern = 'safety_concern';
    case AccountOrLogin = 'account_or_login';
    case HostingHelp = 'hosting_help';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::BookingProblem => 'A problem with a booking',
            self::PaymentOrRefund => 'Payment or refund',
            self::PropertyNotAsDescribed => 'The place was not as described',
            self::HostUnreachable => 'I cannot reach the host',
            self::SafetyConcern => 'A safety concern',
            self::AccountOrLogin => 'Account or signing in',
            self::HostingHelp => 'Help with hosting',
            self::Other => 'Something else',
        };
    }

    /** Safety goes to the top of the queue, always. */
    public function defaultPriority(): string
    {
        return match ($this) {
            self::SafetyConcern => 'urgent',
            self::PropertyNotAsDescribed, self::HostUnreachable, self::PaymentOrRefund => 'high',
            default => 'normal',
        };
    }
}
