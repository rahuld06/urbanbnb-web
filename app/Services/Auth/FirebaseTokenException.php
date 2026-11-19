<?php

declare(strict_types=1);

namespace App\Services\Auth;

use RuntimeException;

/**
 * A token we refused. The message is what the person sees; the reason is for
 * our logs, so we can tell a misconfiguration from an attack.
 */
class FirebaseTokenException extends RuntimeException
{
    public function __construct(string $message, public readonly string $reason = 'INVALID_TOKEN')
    {
        parent::__construct($message);
    }
}
