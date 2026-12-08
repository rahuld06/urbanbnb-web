<?php

declare(strict_types=1);

namespace App\Services\Host;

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
 * Photo ID: only the type and the last 4 characters are kept; never the full
 * Aadhaar number (UIDAI rules).
 */
final class HostLegalDetails
{
    /** @return array<string, mixed> what the forms show */
    public static function present(HostProfile $p): array
    {
        return [
            'legal_name' => $p->legal_name,
            'business_type' => $p->business_type ?? 'individual',
            'pan_last4' => $p->pan_last4,
            'gstin' => $p->gstin,
            'date_of_birth' => $p->user?->date_of_birth?->toDateString(),
            'residence_address' => $p->residence_address,
            'residence_city' => $p->residence_city,
            'residence_state' => $p->residence_state,
            'residence_pincode' => $p->residence_pincode,
            'id_document_type' => $p->id_document_type,
            'id_number_last4' => $p->id_number_last4,
            'agreement_accepted_at' => $p->agreement_accepted_at?->toIso8601String(),
            'agreement_version' => $p->agreement_version,
            'id_types' => HostProfile::ID_TYPES,
            'missing' => $p->legalDetailsMissing(),
        ];
    }

    /**
     * Validates and saves. The PAN may be left empty once given, to keep it.
     *
     * @return array<string, mixed>
     */
    public function save(HostProfile $profile, array $input, ?string $ip): array
    {
        $input['pan'] = strtoupper((string) preg_replace('/\s+/', '', (string) ($input['pan'] ?? '')));
        $input['gstin'] = filled($input['gstin'] ?? null) ? strtoupper((string) preg_replace('/\s+/', '', (string) $input['gstin'])) : null;
        $input['residence_pincode'] = preg_replace('/\D/', '', (string) ($input['residence_pincode'] ?? ''));
        $input['id_number_last4'] = strtoupper(trim((string) ($input['id_number_last4'] ?? '')));

        $data = Validator::make($input, [
            'legal_name' => ['required', 'string', 'min:3', 'max:120'],
            'business_type' => ['required', Rule::in(['individual', 'proprietorship'])],
            // A person's PAN (individual or sole proprietor) has P as its 4th letter.
            'pan' => [$profile->pan_last4 ? 'nullable' : 'required', 'regex:/^[A-Z]{3}P[A-Z]\d{4}[A-Z]$/'],
            'gstin' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/',
                Rule::unique('host_profiles', 'gstin')->ignore($profile->id)],
            'date_of_birth' => ['required', 'date', 'before_or_equal:-18 years', 'after:1900-01-01'],
            'residence_address' => ['required', 'string', 'min:10', 'max:255'],
            'residence_city' => ['required', 'string', 'max:100'],
            'residence_state' => ['required', 'string', 'max:100'],
            'residence_pincode' => ['required', 'regex:/^[1-9]\d{5}$/'],
            'id_document_type' => ['required', Rule::in(array_keys(HostProfile::ID_TYPES))],
            'id_number_last4' => ['required', 'regex:/^[A-Z0-9]{4}$/'],
            'agree' => [$profile->agreement_accepted_at ? 'nullable' : 'accepted'],
            'signature' => [$profile->agreement_accepted_at ? 'nullable' : 'required', 'string', 'max:120'],
        ], [
            'pan.regex' => 'Enter your own PAN: 10 characters like ABCPE1234F, with P as the 4th letter.',
            'gstin.regex' => 'That is not a valid GSTIN (15 characters).',
            'date_of_birth.before_or_equal' => 'Hosts must be 18 or older.',
            'residence_pincode.regex' => 'Enter a 6-digit PIN code.',
            'id_number_last4.regex' => 'Enter the last 4 letters or digits of the ID number.',
            'agree.accepted' => 'Accept the host agreement to continue.',
        ])->after(function ($v) use ($input) {
            $name = mb_strtolower(trim((string) ($input['legal_name'] ?? '')));
            $signed = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) ($input['signature'] ?? ''))));
            if (filled($input['signature'] ?? null) && $signed !== $name) {
                $v->errors()->add('signature', 'Type your legal name exactly as above to sign.');
            }
        })->validate();

        DB::transaction(function () use ($profile, $data, $ip) {
            $profile->user->forceFill(['date_of_birth' => $data['date_of_birth']])->save();

            $fields = [
                'legal_name' => trim($data['legal_name']),
                'business_type' => $data['business_type'],
                'residence_address' => trim($data['residence_address']),
                'residence_city' => trim($data['residence_city']),
                'residence_state' => trim($data['residence_state']),
                'residence_pincode' => $data['residence_pincode'],
                'id_document_type' => $data['id_document_type'],
                'id_number_last4' => $data['id_number_last4'],
            ];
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
