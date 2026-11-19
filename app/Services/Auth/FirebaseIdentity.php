<?php

declare(strict_types=1);

namespace App\Services\Auth;

/** What we are willing to trust from a verified Firebase ID token. */
final class FirebaseIdentity
{
    public function __construct(
        public readonly string $uid,
        public readonly string $provider,   // google.com | phone
        public readonly ?string $email,
        public readonly bool $emailVerified,
        public readonly ?string $phone,
        public readonly ?string $name,
    ) {}

    public function isPhone(): bool
    {
        return $this->provider === 'phone';
    }

    public function isGoogle(): bool
    {
        return $this->provider === 'google.com';
    }

    /** A sensible display name when Google or the person gave us none. */
    public function displayName(): string
    {
        if ($this->name !== null && trim($this->name) !== '') {
            return trim($this->name);
        }

        if ($this->email !== null) {
            return ucfirst(strtok($this->email, '@') ?: 'Guest');
        }

        return 'Guest';
    }
}
