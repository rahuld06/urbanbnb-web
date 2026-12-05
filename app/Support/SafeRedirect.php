<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Reads a "?redirect=" return path without letting it point off the site.
 * Only same-site paths are accepted ("/host/dashboard"), never full URLs or
 * protocol-relative ones ("//evil.example"), so a crafted login link cannot
 * bounce someone to another domain after they sign in.
 */
final class SafeRedirect
{
    public static function path(?string $value): ?string
    {
        if ($value === null || $value === '' || strlen($value) > 500) {
            return null;
        }

        if ($value[0] !== '/' || str_starts_with($value, '//') || str_contains($value, '\\')) {
            return null;
        }

        // Control characters (CR/LF and friends) have no place in a path.
        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return null;
        }

        return $value;
    }
}
