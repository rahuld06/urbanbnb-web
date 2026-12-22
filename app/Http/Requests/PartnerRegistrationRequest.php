<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Freelancer partner sign-up, from /partner and from the host app. */
class PartnerRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => Str::lower(trim((string) $this->input('email'))),
            'pan' => Str::upper(trim((string) $this->input('pan'))),
            'ifsc' => Str::upper(trim((string) $this->input('ifsc'))) ?: null,
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Proof of the phone number; not needed when the account already verified one.
            'id_token' => ['nullable', 'string', 'min:100', 'max:4096'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', 'not_regex:/\.invalid$/'],
            'service_area' => ['required', 'string', 'min:2', 'max:120'],
            'pan' => ['required', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/'],
        ] + self::payoutRules('required');
    }

    /** @return array<string, mixed> the same checks as a host's payout account */
    public static function payoutRules(string $method): array
    {
        return [
            'payout_method' => [$method, Rule::in(['bank_account', 'vpa'])],
            'account_holder' => ['required_with:payout_method', 'nullable', 'string', 'min:3', 'max:120'],
            'ifsc' => ['required_if:payout_method,bank_account', 'nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'account_number' => ['required_if:payout_method,bank_account', 'nullable', 'digits_between:9,18', 'confirmed'],
            'vpa' => ['required_if:payout_method,vpa', 'nullable', 'max:255', 'regex:/^[\w.\-]{2,190}@[a-zA-Z]{2,64}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'pan.regex' => 'Enter a valid PAN, like ABCDE1234F.',
            'ifsc.regex' => 'Enter a valid 11-character IFSC, like SBIN0001234.',
            'ifsc.required_if' => 'Enter the IFSC of your bank branch.',
            'account_number.required_if' => 'Enter your bank account number.',
            'account_number.confirmed' => 'The two account numbers do not match.',
            'vpa.required_if' => 'Enter your UPI ID.',
            'vpa.regex' => 'Enter a valid UPI ID, like name@okicici.',
            'email.not_regex' => 'Enter an email address you can receive mail on.',
        ];
    }
}
