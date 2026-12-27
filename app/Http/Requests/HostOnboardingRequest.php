<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The six-step host onboarding form, validated as one submission. The form
 * checks each step in the browser as the host goes; this is the authority.
 * Listing rules (title length, price, guests) match StoreListingWebRequest so a
 * listing created here can be edited later without tripping different rules.
 */
class HostOnboardingRequest extends FormRequest
{
    public const RELATIONSHIPS = ['owner' => 'Property owner', 'manager' => 'Authorised manager', 'cohost' => 'Co-host'];

    /** Property type => the listing style it starts as (admins and hosts can change it). */
    public const PROPERTY_TYPES = [
        'entire_home' => ['Entire home', 'homestay'],
        'private_room' => ['Private room', 'homestay'],
        'homestay' => ['Homestay', 'homestay'],
        'villa' => ['Villa', 'private_villa'],
        'cottage' => ['Boutique cottage', 'cabin'],
        'apartment' => ['Apartment', 'city_apartment'],
    ];

    public const STATES = ['Meghalaya', 'Assam', 'Arunachal Pradesh', 'Nagaland', 'Manipur', 'Mizoram', 'Tripura', 'Sikkim', 'Other'];

    /** The amenities offered on this form, in the order shown (keys from config/listings.php). */
    public const AMENITIES = ['wifi', 'parking', 'geyser', 'kitchen', 'breakfast', 'heating', 'power_backup', 'scenic_view', 'pets_allowed', 'washer'];

    public const MIN_PHOTOS = 3;

    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->hostProfile === null && ! $this->user()->isPartner();
    }

    protected function prepareForValidation(): void
    {
        // "98765 43210", "09876543210" and "+91 98765-43210" all become +919876543210.
        $phone = preg_replace('/[\s\-()]/', '', (string) $this->input('phone'));
        if ($phone !== '' && ! str_starts_with($phone, '+')) {
            $phone = '+91'.ltrim($phone, '0');
        }

        $this->merge([
            'phone' => $phone,
            'ifsc' => $this->filled('ifsc') ? strtoupper(trim((string) $this->input('ifsc'))) : null,
            'vpa' => $this->filled('vpa') ? strtolower(trim((string) $this->input('vpa'))) : null,
            'pincode' => preg_replace('/\D/', '', (string) $this->input('pincode')),
            'pan' => strtoupper(preg_replace('/\s/', '', (string) $this->input('pan'))),
            'gstin' => $this->filled('gstin') ? strtoupper(preg_replace('/\s/', '', (string) $this->input('gstin'))) : null,
        ]);
    }

    public function rules(): array
    {
        $doc = ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'];

        return [
            // Step 1 — you
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'phone' => ['required', 'regex:/^\+91[6-9]\d{9}$/', Rule::unique('users', 'phone')->ignore($this->user()?->id)],
            'referral_code' => ['nullable', 'string', 'max:20'],
            'residence_city' => ['required', 'string', 'max:100'],
            'residence_state' => ['required', 'string', 'max:100'],
            'host_relationship' => ['required', Rule::in(array_keys(self::RELATIONSHIPS))],

            // Step 2 — the property
            'property_name' => ['required', 'string', 'min:10', 'max:160'],
            'property_type' => ['required', Rule::in(array_keys(self::PROPERTY_TYPES))],
            'property_state' => ['required', Rule::in(self::STATES)],
            'property_state_other' => ['required_if:property_state,Other', 'nullable', 'string', 'max:100'],
            'locality' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'min:10', 'max:255'],
            'pincode' => ['required', 'regex:/^[1-9]\d{5}$/'],
            'maps_url' => ['nullable', 'url', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'bedrooms' => ['required', 'integer', 'min:0', 'max:50'],
            'bathrooms' => ['required', 'numeric', 'min:0.5', 'max:50'],
            'max_guests' => ['required', 'integer', 'min:1', 'max:50'],

            // Step 3 — listing, price, rules, photos
            'description' => ['required', 'string', 'min:40', 'max:5000', new \App\Rules\NoContactDetails],
            'amenities' => ['nullable', 'array'],
            'amenities.*' => [Rule::in(self::AMENITIES)],
            'nightly_rate' => ['required', 'integer', 'min:100', 'max:1000000'],
            'check_in_time' => ['required', 'date_format:H:i'],
            'check_out_time' => ['required', 'date_format:H:i'],
            'house_rules' => ['nullable', 'string', 'max:2000', new \App\Rules\NoContactDetails],
            'photos' => ['required', 'array', 'min:'.self::MIN_PHOTOS, 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],

            // Step 4 — KYC
            'id_document' => $doc,
            'ownership_document' => $doc,

            // Step 5 — tax identity and payouts
            'legal_name' => ['required', 'string', 'min:3', 'max:120'],
            'business_type' => ['required', Rule::in(['individual', 'proprietorship'])],
            'pan' => ['required', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/'],
            'gstin' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', 'unique:host_profiles,gstin'],
            // Razorpay Route settles only to bank accounts.
            'payout_method' => ['required', Rule::in(self::routePayouts() ? ['bank_account'] : ['bank_account', 'vpa'])],
            'account_holder' => ['required', 'string', 'min:3', 'max:120'],
            'bank_name' => ['required_if:payout_method,bank_account', 'nullable', 'string', 'max:100'],
            'account_number' => ['required_if:payout_method,bank_account', 'nullable', 'digits_between:9,18', 'confirmed'],
            'ifsc' => ['required_if:payout_method,bank_account', 'nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'vpa' => ['required_if:payout_method,vpa', 'nullable', 'regex:/^[\w.\-]{2,256}@[a-zA-Z]{2,64}$/'],

            // Step 6 — agreement
            'agree_accuracy' => ['accepted'],
            'agree_rules' => ['accepted'],
            'agree_commission' => ['accepted'],
            'signature' => ['required', 'string', 'max:120'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $full = mb_strtolower(trim($this->input('first_name').' '.$this->input('last_name')));
                $signed = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $this->input('signature'))));
                if ($full !== '' && $signed !== $full) {
                    $validator->errors()->add('signature', 'Type your full name exactly as in step 1 to sign.');
                }
            },
        ];
    }

    /** Payouts go through Razorpay Route, which needs a bank account. */
    public static function routePayouts(): bool
    {
        return config('payments.payout_driver') === \App\Enums\PayoutDriver::RazorpayRoute->value;
    }

    public function attributes(): array
    {
        return [
            'phone' => 'phone / WhatsApp number',
            'property_name' => 'property name',
            'locality' => 'city, town or locality',
            'nightly_rate' => 'nightly rate',
            'id_document' => 'government photo ID',
            'ownership_document' => 'ownership or authorisation proof',
            'account_number' => 'account number',
            'ifsc' => 'IFSC code',
            'vpa' => 'UPI ID',
            'legal_name' => 'legal name',
            'business_type' => 'business type',
            'pan' => 'PAN',
            'gstin' => 'GSTIN',
            'photos.*' => 'photo',
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a 10-digit Indian mobile number; we add +91.',
            'phone.unique' => 'This number is already used by another UrbanBnB account.',
            'pincode.regex' => 'Enter the 6-digit PIN code.',
            'photos.min' => 'Add at least :min photos: bedrooms, bathrooms and the outside.',
            'ifsc.regex' => 'An IFSC code looks like SBIN0001234.',
            'vpa.regex' => 'A UPI ID looks like name@okicici.',
            'pan.regex' => 'A PAN looks like ABCDE1234F.',
            'gstin.regex' => 'A GSTIN is 15 characters, like 17ABCDE1234F1Z5.',
            'gstin.unique' => 'This GSTIN is already registered by another host.',
            'payout_method.in' => 'Payouts go to a bank account. UPI IDs cannot receive them.',
            'account_number.confirmed' => 'The two account numbers do not match.',
            'agree_accuracy.accepted' => 'Please confirm your details are accurate.',
            'agree_rules.accepted' => 'Please agree to keep your calendar and bookings in order.',
            'agree_commission.accepted' => 'Please confirm you understand the commission and payouts.',
            'property_name.min' => 'Use at least 10 characters, e.g. "Pine View Homestay".',
        ];
    }
}
