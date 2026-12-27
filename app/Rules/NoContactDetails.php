<?php

declare(strict_types=1);

namespace App\Rules;

use App\Support\ContactDetails;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** For anything a host writes that people can read before they book. */
final class NoContactDetails implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && ContactDetails::in($value)) {
            $fail('Remove phone numbers, emails and links here. Guests can message you on UrbanBNB, and get the address once their booking is confirmed.');
        }
    }
}
