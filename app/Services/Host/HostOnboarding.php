<?php

declare(strict_types=1);

namespace App\Services\Host;

use App\Enums\ListingStatus;
use App\Enums\UserRole;
use App\Enums\VerificationDocumentType;
use App\Http\Requests\HostOnboardingRequest as Form;
use App\Models\HostProfile;
use App\Models\Listing;
use App\Models\User;
use App\Services\Referrals\ReferralService;
use App\Services\Verification\VerificationService;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns one onboarding submission into the records the rest of the platform
 * already understands: the host profile (pending review), a draft listing with
 * its photos, the two KYC documents, and the payout account.
 *
 * Everything except the payout account is saved in one transaction. The payout
 * account talks to RazorpayX, so it runs after the commit: if the bank rejects
 * it, the application still stands and the host fixes it on the payout page.
 */
final class HostOnboarding
{
    public const AGREEMENT_VERSION = '2026-11';

    /** Rough state centres, used only when a host gives no map pin and no stay exists in the city yet. */
    private const STATE_CENTRES = [
        'Meghalaya' => [25.5788, 91.8933], 'Assam' => [26.1445, 91.7362], 'Arunachal Pradesh' => [27.0844, 93.6053],
        'Nagaland' => [25.6751, 94.1086], 'Manipur' => [24.8170, 93.9368], 'Mizoram' => [23.7271, 92.7176],
        'Tripura' => [23.8315, 91.2868], 'Sikkim' => [27.3314, 88.6138],
    ];

    public function __construct(
        private readonly VerificationService $verification,
        private readonly PayoutAccountSetup $payouts,
        private readonly ReferralService $referrals,
    ) {}

    /**
     * @param array<string, mixed> $data validated form data
     * @param list<UploadedFile> $photos
     * @return array{profile: HostProfile, listing: Listing, payout: array{ok: bool, message: string}, location_approximate: bool}
     */
    public function submit(User $user, array $data, array $photos, UploadedFile $idDocument, UploadedFile $ownershipDocument, ?string $ip): array
    {
        $state = $data['property_state'] === 'Other' ? trim((string) $data['property_state_other']) : $data['property_state'];
        [$lat, $lng, $approximate] = $this->coordinates($data, $state);

        [$profile, $listing] = DB::transaction(function () use ($user, $data, $photos, $idDocument, $ownershipDocument, $ip, $state, $lat, $lng, $approximate) {
            $fullName = trim($data['first_name'].' '.$data['last_name']);

            // A changed number has not been verified yet.
            $phoneChanged = $user->phone !== $data['phone'];
            $user->forceFill([
                'name' => $fullName,
                'phone' => $data['phone'],
                'is_phone_verified' => $phoneChanged ? false : $user->is_phone_verified,
                'role' => UserRole::Host,
            ])->save();

            $this->referrals->registerHost($user, $data['referral_code'] ?? null);

            /** @var HostProfile $profile */
            $profile = $user->hostProfile()->create(['display_name' => $fullName]);
            $profile->forceFill([
                'host_relationship' => $data['host_relationship'],
                'residence_city' => $data['residence_city'],
                'residence_state' => $data['residence_state'],
                'legal_name' => trim((string) $data['legal_name']),
                'business_type' => $data['business_type'],
                'pan_encrypted' => $data['pan'],
                'pan_last4' => substr($data['pan'], -4),
                // Counts as GST-registered only once an admin verifies it.
                'gstin' => $data['gstin'] ?? null,
                'is_gstin_verified' => false,
                'agreement_name' => trim((string) $data['signature']),
                'agreement_accepted_at' => now(),
                'agreement_ip' => $ip,
                'agreement_version' => self::AGREEMENT_VERSION,
                'onboarding' => [
                    'property_type' => $data['property_type'],
                    'maps_url' => $data['maps_url'] ?? null,
                    'location_approximate' => $approximate,
                    'bank_name' => $data['payout_method'] === 'bank_account' ? ($data['bank_name'] ?? null) : null,
                    'commission_bps_shown' => Settings::get('commission_rate_bps'),
                ],
            ])->save();

            $amenities = array_values(array_unique($data['amenities'] ?? []));

            $listing = new Listing([
                'title' => $data['property_name'],
                'description' => $data['description'],
                'category' => Form::PROPERTY_TYPES[$data['property_type']][1],
                'address_line1' => $data['address'],
                'city' => $data['locality'],
                'state' => $state,
                'postal_code' => $data['pincode'],
                'latitude' => $lat,
                'longitude' => $lng,
                'max_guests' => (int) $data['max_guests'],
                'bedrooms' => (int) $data['bedrooms'],
                'bathrooms' => (float) $data['bathrooms'],
                'beds' => max(1, (int) $data['bedrooms']),
                'nightly_price_minor' => (int) $data['nightly_rate'] * 100,
                'cleaning_fee_minor' => 0,
                'amenities' => $amenities,
                'pets_allowed' => in_array('pets_allowed', $amenities, true),
                'check_in_time' => $data['check_in_time'].':00',
                'check_out_time' => $data['check_out_time'].':00',
                'house_rules' => $data['house_rules'] ?? null,
            ]);
            $listing->slug = Str::slug($listing->title).'-'.Str::lower(Str::random(6));
            $listing->host_id = $user->id;
            $listing->status = ListingStatus::Draft;
            $listing->country_code = 'IN';
            $listing->timezone = 'Asia/Kolkata';
            $listing->save();

            foreach (array_values($photos) as $i => $photo) {
                $listing->photos()->create([
                    'path' => $photo->store("listings/{$listing->public_id}", 'public'),
                    'position' => $i + 1,
                ]);
            }

            $this->verification->submit($user, VerificationDocumentType::GovernmentId, $idDocument);
            $this->verification->submit($user,
                $data['host_relationship'] === 'owner' ? VerificationDocumentType::PropertyOwnership : VerificationDocumentType::Noc,
                $ownershipDocument);

            Audit::record('host.onboarding_submitted', $profile, label: $fullName.' · '.$listing->title,
                new: ['listing' => $listing->public_id, 'agreement_version' => self::AGREEMENT_VERSION]);

            return [$profile, $listing];
        });

        // After the commit: RazorpayX may reject the account, which must not undo the application.
        $payout = $this->payouts->save($profile->refresh(), [
            'method' => $data['payout_method'],
            'account_holder' => $data['account_holder'],
            'ifsc' => $data['ifsc'] ?? null,
            'account_number' => $data['account_number'] ?? null,
            'vpa' => $data['vpa'] ?? null,
        ]);

        return ['profile' => $profile->refresh(), 'listing' => $listing, 'payout' => $payout, 'location_approximate' => $approximate];
    }

    /**
     * A shared location wins, then a pin in the Google Maps link, then the
     * average of approved stays in the same city, then the state centre.
     *
     * @return array{0: float, 1: float, 2: bool} lat, lng, approximate?
     */
    private function coordinates(array $data, string $state): array
    {
        if (isset($data['latitude'], $data['longitude']) && $data['latitude'] !== null && $data['longitude'] !== null) {
            return [(float) $data['latitude'], (float) $data['longitude'], false];
        }

        if ($pin = self::coordinatesFromMapsUrl($data['maps_url'] ?? null)) {
            return [$pin[0], $pin[1], false];
        }

        $city = Listing::query()->approved()->where('city', $data['locality'])
            ->selectRaw('AVG(latitude) AS lat, AVG(longitude) AS lng')->first();
        if ($city && $city->lat !== null) {
            return [round((float) $city->lat, 7), round((float) $city->lng, 7), true];
        }

        [$lat, $lng] = self::STATE_CENTRES[$state] ?? self::STATE_CENTRES['Meghalaya'];

        return [$lat, $lng, true];
    }

    /**
     * Reads a pin from the usual Google Maps link shapes:
     * …/@25.57,91.88,15z  ·  …!3d25.57!4d91.88  ·  ?q=25.57,91.88  ·  ?ll=25.57,91.88
     * Short links (maps.app.goo.gl) carry no coordinates and return null.
     *
     * @return array{0: float, 1: float}|null
     */
    public static function coordinatesFromMapsUrl(?string $url): ?array
    {
        if (! $url) {
            return null;
        }
        $url = urldecode($url);
        $patterns = [
            '/!3d(-?\d{1,2}\.\d+)!4d(-?\d{1,3}\.\d+)/',
            '/@(-?\d{1,2}\.\d+),(-?\d{1,3}\.\d+)/',
            '/[?&](?:q|ll|query|destination)=(-?\d{1,2}\.\d+),\s*(-?\d{1,3}\.\d+)/',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $url, $m)) {
                $lat = (float) $m[1];
                $lng = (float) $m[2];
                if ($lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180) {
                    return [$lat, $lng];
                }
            }
        }

        return null;
    }
}
