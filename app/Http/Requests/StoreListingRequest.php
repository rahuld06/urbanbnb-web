<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ListingCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreListingRequest extends FormRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'max:160', new \App\Rules\NoContactDetails],
            'description' => [$required, 'string', 'max:5000', new \App\Rules\NoContactDetails],
            'category' => [$required, Rule::enum(ListingCategory::class)],
            'address_line1' => [$required, 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:255'],
            'city' => [$required, 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country_code' => [$required, 'string', 'size:2'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'latitude' => [$required, 'numeric', 'between:-90,90'],
            'longitude' => [$required, 'numeric', 'between:-180,180'],
            'timezone' => [$required, 'timezone:all'],
            'max_guests' => [$required, 'integer', 'min:1', 'max:50'],
            'bedrooms' => ['sometimes', 'integer', 'min:0', 'max:50'],
            'beds' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'bathrooms' => ['sometimes', 'numeric', 'min:0', 'max:50'],
            'amenities' => ['sometimes', 'array', 'max:60'],
            'amenities.*' => ['string', 'max:60'],
            'currency' => ['sometimes', Rule::in(['INR'])],
            // Minor units: ₹4,800 → 480000
            'nightly_price_minor' => [$required, 'integer', 'min:10000', 'max:100000000'],
            'cleaning_fee_minor' => ['sometimes', 'integer', 'min:0', 'max:10000000'],
            'security_deposit_minor' => ['sometimes', 'integer', 'min:0', 'max:100000000'],
            'check_in_time' => ['sometimes', 'date_format:H:i'],
            'check_out_time' => ['sometimes', 'date_format:H:i'],
            'min_nights' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'max_nights' => ['sometimes', 'integer', 'gte:min_nights', 'max:365'],
            'instant_book' => ['sometimes', 'boolean'],

            'house_rules' => ['nullable', 'string', 'max:2000', new \App\Rules\NoContactDetails],
            'pets_allowed' => ['sometimes', 'boolean'],
            'smoking_allowed' => ['sometimes', 'boolean'],
            'parties_allowed' => ['sometimes', 'boolean'],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_hours_start'],
            'base_guests' => ['nullable', 'integer', 'min:1', 'lte:max_guests'],
            'extra_guest_fee_minor' => ['sometimes', 'integer', 'min:0', 'max:10000000'],
            'cancellation_policy' => ['sometimes', Rule::in(array_keys(\App\Services\Cancellation\CancellationTiers::all()))],
        ];
    }
}
