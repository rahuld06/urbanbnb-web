<?php

declare(strict_types=1);

namespace App\Services\Host;

use App\Http\Requests\HostOnboardingRequest;
use App\Models\HostProfile;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * A host's tax and legal details, the same from the app and the website.
 *
 * PAN: TDS under section 194-O is 1% with it and 5% without, and Razorpay needs
 * it for payouts. Legal name and home address go on invoices and TDS returns.
 * Photo ID: the full number is kept encrypted for voter ID, driving licence and
 * passport; for Aadhaar only the last 4 digits (UIDAI rules).
 * Property: its address, a landmark and the GPS position, from the phone or a map pin.
 */
final class HostLegalDetails
{
    /** Rough box around India, to catch a wrong or default position. */
    private const INDIA_LAT = [6.0, 37.5];

    private const INDIA_LNG = [68.0, 97.5];

    /** Full-number formats, after spaces and hyphens are removed. */
    private const ID_PATTERNS = [
        'voter_id' => ['/^[A-Z]{3}\d{7}$/', 'A voter ID (EPIC) number is 3 letters and 7 digits, like ABC1234567.'],
        'passport' => ['/^[A-Z]\d{7}$/', 'A passport number is 1 letter and 7 digits, like K1234567.'],
        'driving_licence' => ['/^[A-Z]{2}[0-9A-Z]{8,14}$/', 'Enter the licence number as printed, like MH1220110012345.'],
    ];

    /** @return array<string, mixed> what the forms show */
    public static function present(HostProfile $p): array
    {
        return [
            'legal_name' => $p->legal_name,
            'business_type' => $p->business_type ?? 'individual',
            'host_relationship' => $p->host_relationship,
            'relationships' => HostOnboardingRequest::RELATIONSHIPS,
            'pan_last4' => $p->pan_last4,
            'gstin' => $p->gstin,
            'date_of_birth' => $p->user?->date_of_birth?->toDateString(),
            'residence_address' => $p->residence_address,
            'residence_city' => $p->residence_city,
            'residence_state' => $p->residence_state,
            'residence_pincode' => $p->residence_pincode,
            'id_document_type' => $p->id_document_type,
            'id_number_last4' => $p->id_number_last4,
            'id_number_saved' => filled($p->id_number_encrypted) || ($p->id_document_type === 'aadhaar' && filled($p->id_number_last4)),
            'property_address_line1' => $p->property_address_line1,
            'property_locality' => $p->property_locality,
            'property_city' => $p->property_city,
            'property_state' => $p->property_state,
            'property_pincode' => $p->property_pincode,
            'property_landmark' => $p->property_landmark,
            'property_latitude' => $p->property_latitude !== null ? (float) $p->property_latitude : null,
            'property_longitude' => $p->property_longitude !== null ? (float) $p->property_longitude : null,
            'property_location_accuracy_m' => $p->property_location_accuracy_m,
            'property_location_source' => $p->property_location_source,
            'property_maps_url' => $p->propertyMapsUrl(),
            'agreement_accepted_at' => $p->agreement_accepted_at?->toIso8601String(),
            'agreement_version' => $p->agreement_version,
            'id_types' => HostProfile::ID_TYPES,
            'contacts_missing' => $p->user?->contactsMissing() ?? [],
            'missing' => $p->legalDetailsMissing(),
        ];
    }

    /**
     * Validates and saves. The PAN and the ID number may be left empty once given, to keep them.
     *
     * @return array<string, mixed>
     */
    public function save(HostProfile $profile, array $input, ?string $ip): array
    {
        $input['pan'] = strtoupper((string) preg_replace('/\s+/', '', (string) ($input['pan'] ?? '')));
        $input['gstin'] = filled($input['gstin'] ?? null) ? strtoupper((string) preg_replace('/\s+/', '', (string) $input['gstin'])) : null;
        $input['residence_pincode'] = preg_replace('/\D/', '', (string) ($input['residence_pincode'] ?? ''));
        $input['property_pincode'] = preg_replace('/\D/', '', (string) ($input['property_pincode'] ?? ''));
        $input['id_number'] = strtoupper((string) preg_replace('/[\s\-\/]+/', '', (string) ($input['id_number'] ?? '')));
        $input['id_number_last4'] = strtoupper(trim((string) ($input['id_number_last4'] ?? '')));

        $idNumber = null;   // full number to keep (not Aadhaar)
        $idLast4 = null;

        $data = Validator::make($input, [
            'legal_name' => ['required', 'string', 'min:3', 'max:120'],
            'business_type' => ['required', Rule::in(['individual', 'proprietorship'])],
            'host_relationship' => ['required', Rule::in(array_keys(HostOnboardingRequest::RELATIONSHIPS))],
            'pan' => [$profile->pan_last4 ? 'nullable' : 'required', 'regex:/^[A-Z]{5}\d{4}[A-Z]$/'],
            'gstin' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',
                Rule::unique('host_profiles', 'gstin')->ignore($profile->id)],
            'date_of_birth' => ['required', 'date', 'before_or_equal:-18 years', 'after:1900-01-01'],
            'residence_address' => ['required', 'string', 'min:10', 'max:255'],
            'residence_city' => ['required', 'string', 'max:100'],
            'residence_state' => ['required', 'string', 'max:100'],
            'residence_pincode' => ['required', 'regex:/^[1-9]\d{5}$/'],
            'id_document_type' => ['required', Rule::in(array_keys(HostProfile::ID_TYPES))],
            'id_number' => ['nullable', 'string', 'max:20'],
            'id_number_last4' => ['nullable', 'string', 'max:4'],
            'property_address_line1' => ['required', 'string', 'min:2', 'max:160'],
            'property_locality' => ['required', 'string', 'min:2', 'max:160'],
            'property_city' => ['required', 'string', 'max:80'],
            'property_state' => ['required', 'string', 'max:80'],
            'property_pincode' => ['required', 'regex:/^[1-9]\d{5}$/'],
            'property_landmark' => ['required', 'string', 'min:3', 'max:160'],
            'property_latitude' => ['required', 'numeric', 'between:'.implode(',', self::INDIA_LAT)],
            'property_longitude' => ['required', 'numeric', 'between:'.implode(',', self::INDIA_LNG)],
            'property_location_accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'property_location_source' => ['required', Rule::in(['gps', 'pin'])],
            'agree' => [$profile->agreement_accepted_at ? 'nullable' : 'accepted'],
            'signature' => [$profile->agreement_accepted_at ? 'nullable' : 'required', 'string', 'max:120'],
        ], [
            'pan.regex' => 'Enter a valid PAN: 10 characters like ABCDE1234F.',
            'gstin.regex' => 'That is not a valid GSTIN (15 characters).',
            'date_of_birth.before_or_equal' => 'Hosts must be 18 or older.',
            'residence_pincode.regex' => 'Enter a 6-digit PIN code.',
            'property_pincode.regex' => 'Enter a 6-digit PIN code.',
            'property_latitude.required' => 'Tap "Use my current location", or place the pin on the map.',
            'property_longitude.required' => 'Tap "Use my current location", or place the pin on the map.',
            'property_latitude.between' => 'The property location must be in India. Place the pin on the map.',
            'property_longitude.between' => 'The property location must be in India. Place the pin on the map.',
            'property_location_source.required' => 'Tap "Use my current location", or place the pin on the map.',
            'agree.accepted' => 'Accept the host agreement to continue.',
        ], [
            'host_relationship' => 'role',
        ])->after(function ($v) use ($input, $profile, &$idNumber, &$idLast4) {
            $name = mb_strtolower(trim((string) ($input['legal_name'] ?? '')));
            $signed = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) ($input['signature'] ?? ''))));
            if (filled($input['signature'] ?? null) && $signed !== $name) {
                $v->errors()->add('signature', 'Type your legal name exactly as above to sign.');
            }

            $type = (string) ($input['id_document_type'] ?? '');
            $number = $input['id_number'] !== '' ? $input['id_number'] : $input['id_number_last4'];
            $sameType = $type === $profile->id_document_type;

            if ($type === 'aadhaar') {
                // Only the last 4 digits are ever kept; a full number is cut down here.
                if ($number !== '' && ! preg_match('/^(\d{4}|\d{12})$/', $number)) {
                    $v->errors()->add('id_number', 'Enter the last 4 digits of your Aadhaar number.');
                } elseif ($number !== '') {
                    $idLast4 = substr($number, -4);
                } elseif (! ($sameType && filled($profile->id_number_last4))) {
                    $v->errors()->add('id_number', 'Enter the last 4 digits of your Aadhaar number.');
                }
            } elseif (isset(self::ID_PATTERNS[$type])) {
                [$pattern, $message] = self::ID_PATTERNS[$type];
                if ($input['id_number'] !== '') {
                    if (preg_match($pattern, $input['id_number'])) {
                        $idNumber = $input['id_number'];
                        $idLast4 = substr($idNumber, -4);
                    } else {
                        $v->errors()->add('id_number', $message);
                    }
                } elseif (! ($sameType && filled($profile->id_number_encrypted))) {
                    $v->errors()->add('id_number', 'Enter the full ID number.');
                }
            }
        })->validate();

        DB::transaction(function () use ($profile, $data, $ip, $idNumber, $idLast4) {
            $profile->user->forceFill(['date_of_birth' => $data['date_of_birth']])->save();

            $lat = round((float) $data['property_latitude'], 7);
            $lng = round((float) $data['property_longitude'], 7);
            $moved = $profile->property_latitude === null
                || abs((float) $profile->property_latitude - $lat) > 1e-7 || abs((float) $profile->property_longitude - $lng) > 1e-7;

            $fields = [
                'legal_name' => trim($data['legal_name']),
                'business_type' => $data['business_type'],
                'host_relationship' => $data['host_relationship'],
                'residence_address' => trim($data['residence_address']),
                'residence_city' => trim($data['residence_city']),
                'residence_state' => trim($data['residence_state']),
                'residence_pincode' => $data['residence_pincode'],
                'id_document_type' => $data['id_document_type'],
                'property_address_line1' => trim($data['property_address_line1']),
                'property_locality' => trim($data['property_locality']),
                'property_city' => trim($data['property_city']),
                'property_state' => trim($data['property_state']),
                'property_pincode' => $data['property_pincode'],
                'property_landmark' => trim($data['property_landmark']),
            ];
            if ($moved) {
                $fields += [
                    'property_latitude' => $lat,
                    'property_longitude' => $lng,
                    'property_location_accuracy_m' => isset($data['property_location_accuracy'])
                        ? (int) round((float) $data['property_location_accuracy']) : null,
                    'property_location_source' => $data['property_location_source'],
                    'property_location_captured_at' => now(),
                ];
            }
            if ($idLast4 !== null) {
                $fields += ['id_number_last4' => $idLast4, 'id_number_encrypted' => $idNumber];
            }
            if ($data['id_document_type'] === 'aadhaar') {
                $fields['id_number_encrypted'] = null;   // never keep a full Aadhaar number
            }
            if (filled($data['pan'] ?? null)) {
                $fields += ['pan_encrypted' => $data['pan'], 'pan_last4' => substr($data['pan'], -4)];
            }
            if (($data['gstin'] ?? null) !== $profile->gstin) {
                // Counts as GST-registered only once an admin verifies it.
                $fields += ['gstin' => $data['gstin'] ?? null, 'is_gstin_verified' => false];
            }
            if ($profile->agreement_accepted_at === null) {
                $fields += [
                    'agreement_name' => trim((string) $data['signature']),
                    'agreement_accepted_at' => now(),
                    'agreement_ip' => $ip,
                    'agreement_version' => HostOnboarding::AGREEMENT_VERSION,
                ];
            }

            $profile->forceFill($fields)->save();
        });

        Audit::record('host.legal_details_saved', $profile->user);

        return self::present($profile->refresh());
    }
}
