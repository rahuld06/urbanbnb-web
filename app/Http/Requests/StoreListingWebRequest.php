<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ListingCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Website version of StoreListingRequest. Hosts type rupees, the database
 * stores paise, so the conversion happens here in one place.
 */
class StoreListingWebRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $toMinor = fn (mixed $rupees) => $rupees === null || $rupees === ''
            ? null
            : (int) round(((float) $rupees) * 100);

        $this->merge(array_filter([
            'nightly_price_minor' => $toMinor($this->input('nightly_price')),
            'cleaning_fee_minor' => $toMinor($this->input('cleaning_fee')) ?? 0,
            'security_deposit_minor' => $toMinor($this->input('security_deposit')) ?? 0,
            'extra_guest_fee_minor' => $toMinor($this->input('extra_guest_fee')) ?? 0,
        ], fn ($v) => $v !== null));

        // Unticked checkboxes are simply absent from a form post; that must read as "no".
        if ($this->isMethod('post') || $this->has('_form')) {
            $this->merge([
                'pets_allowed' => $this->boolean('pets_allowed'),
                'smoking_allowed' => $this->boolean('smoking_allowed'),
                'parties_allowed' => $this->boolean('parties_allowed'),
                'base_guests' => $this->filled('base_guests') ? (int) $this->input('base_guests') : null,
            ]);
        }
    }

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'min:10', 'max:160', new \App\Rules\NoContactDetails],
            'description' => [$required, 'string', 'min:40', 'max:5000', new \App\Rules\NoContactDetails],
            'category' => [$required, Rule::enum(ListingCategory::class)],

            'address_line1' => [$required, 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:255'],
            'city' => [$required, 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'latitude' => [$required, 'numeric', 'between:-90,90'],
            'longitude' => [$required, 'numeric', 'between:-180,180'],
            'timezone' => ['sometimes', 'timezone:all'],

            'max_guests' => [$required, 'integer', 'min:1', 'max:50'],
            'bedrooms' => ['sometimes', 'integer', 'min:0', 'max:50'],
            'beds' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'bathrooms' => ['sometimes', 'numeric', 'min:0.5', 'max:50'],
            'amenities' => ['sometimes', 'array', 'max:60'],
            'amenities.*' => ['string', Rule::in(array_keys(config('listings.amenities')))],
            'custom_amenities'   => ['nullable', 'array'],
            'custom_amenities.*' => ['string', 'max:80'],
            'pets_allowed'        => ['boolean'],

            'house_rules' => ['nullable', 'string', 'max:2000', new \App\Rules\NoContactDetails],
            'smoking_allowed' => ['boolean'],
            'parties_allowed' => ['boolean'],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_hours_start'],
            'base_guests' => ['nullable', 'integer', 'min:1', 'lte:max_guests'],
            'extra_guest_fee_minor' => ['sometimes', 'integer', 'min:0', 'max:10000000'],
            'cancellation_policy' => ['sometimes', Rule::in(array_keys(\App\Services\Cancellation\CancellationTiers::all()))],

            // Converted from rupees above
            'nightly_price_minor' => [$required, 'integer', 'min:10000', 'max:100000000'],
            'cleaning_fee_minor' => ['sometimes', 'integer', 'min:0', 'max:10000000'],
            'security_deposit_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000'],

            'check_in_time' => ['sometimes', 'date_format:H:i'],
            'check_out_time' => ['sometimes', 'date_format:H:i'],
            'min_nights' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'max_nights' => ['sometimes', 'integer', 'gte:min_nights', 'max:365'],
            'instant_book' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'nightly_price_minor.required' => 'Enter a price per night.',
            'nightly_price_minor.min' => 'The price per night must be at least ₹100.',
            'description.min' => 'Write at least a couple of sentences so guests know what to expect.',
            'title.min' => 'Give the place a fuller name, at least 10 characters.',
        ];
    }

    /** Only the columns the model may fill. */
    public function listingData(): array
    {
        return collect($this->validated())
            ->except(['nightly_price', 'cleaning_fee', 'security_deposit', 'extra_guest_fee', '_form'])
            ->all();
    }
}
