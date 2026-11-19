<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\VerificationDocumentType;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Five complete host applications waiting for an admin, each with:
 *   • a pending host profile
 *   • three KYC documents uploaded and unreviewed
 *   • a payout account awaiting the ₹1 check (two already verified)
 *   • a listing submitted with four photos
 *
 * Nothing is pre-approved, so the whole verification flow can be walked in the
 * admin panel: verify the documents, approve the host, then approve the listing.
 *
 * The documents and photos are generated illustrations. They are stamped
 * "SAMPLE DOCUMENT" and describe nobody real.
 *
 *   php artisan db:seed --class=HostApplicationSeeder
 */
class HostApplicationSeeder extends Seeder
{
    public function run(): void
    {
        // Test accounts with known passwords. Local only, on purpose.
        if (! app()->environment(['local', 'testing'])) {
            $this->command->error('Seeders carry known passwords and are blocked outside local.');

            return;
        }
        $rows = [];

        foreach ($this->applications() as $application) {
            $host = $this->host($application);
            $this->documents($host, $application);
            $listing = $this->listing($host, $application);

            $rows[] = [
                $application['name'],
                $application['email'],
                $host->verificationDocuments()->count().' docs',
                $application['bank_verified'] ? 'bank verified' : 'bank pending',
                $listing->title,
                $listing->photos()->count().' photos',
            ];
        }

        $this->command->info('Five host applications are waiting for review. Password for all: Host@12345');
        $this->command->newLine();
        $this->command->table(['Host', 'Email', 'KYC', 'Payout', 'Listing', 'Photos'], $rows);
        $this->command->newLine();
        $this->command->line('In the admin panel, for each host:');
        $this->command->line('  1. KYC Documents     verify the three files');
        $this->command->line('  2. Verification Queue approve the host (blocked until all three pass)');
        $this->command->line('  3. Listing Approvals  review the photos and publish');
        $this->command->warn('Documents and photos are generated samples, not real property or identity documents.');
    }

    private function host(array $data): User
    {
        $user = User::firstOrCreate(
            ['email' => $data['email']],
            ['name' => $data['name'], 'password' => 'Host@12345', 'phone' => $data['phone']],
        );

        // Nothing verified: that is the admin's job.
        $user->forceFill([
            'role' => 'host',
            'is_email_verified' => true,
            'is_identity_verified' => false,
            'is_pan_verified' => false,
            'is_aadhaar_verified' => false,
        ])->save();

        $user->hostProfile()->firstOrCreate(['user_id' => $user->id], ['display_name' => $data['display_name']])
            ->forceFill([
                'status' => 'pending_review',
                'bio' => $data['bio'],
                'is_property_docs_verified' => false,
                'payout_method' => 'bank_account',
                'bank_account_holder' => $data['name'],
                'bank_name' => $data['bank'],
                'bank_ifsc' => $data['ifsc'],
                'bank_account_last4' => $data['last4'],
                'razorpayx_contact_id' => 'cont_sample_'.$user->id,
                'razorpayx_fund_account_id' => 'fa_sample_'.$user->id,
                'bank_validation_id' => 'fav_sample_'.$user->id,
                // Two applicants have cleared the penny drop; three have not.
                'bank_validated_at' => $data['bank_verified'] ? now()->subHours(3) : null,
                'bank_registered_name' => $data['bank_verified'] ? $data['name'] : null,
                'is_bank_mandate_verified' => $data['bank_verified'],
                'payout_destination_changed_at' => null,
                'trust_score' => 0,
            ])->save();

        return $user->refresh();
    }

    /** Copies the sample files onto the private disk and records them as pending. */
    private function documents(User $host, array $data): void
    {
        if ($host->verificationDocuments()->exists()) {
            return;
        }

        $source = database_path('seeders/photos/documents/'.$data['slug']);

        if (! File::isDirectory($source)) {
            $this->command->warn("No sample documents at {$source}; skipping {$data['name']}.");

            return;
        }

        $map = [
            'government-id.jpg' => VerificationDocumentType::GovernmentId,
            'pan-card.jpg' => VerificationDocumentType::Pan,
            'property-proof.jpg' => VerificationDocumentType::PropertyOwnership,
        ];

        foreach ($map as $filename => $type) {
            $file = $source.'/'.$filename;

            if (! File::exists($file)) {
                continue;
            }

            $path = "verification/{$host->id}/{$filename}";
            Storage::disk('local')->put($path, File::get($file));

            $host->verificationDocuments()->create([
                'type' => $type,
                'path' => $path,
                'original_name' => $filename,
                'mime' => 'image/jpeg',
                'size_bytes' => File::size($file),
                'status' => 'pending',
                'created_at' => now()->subHours(random_int(2, 30)),
            ]);
        }
    }

    private function listing(User $host, array $data): Listing
    {
        $listing = Listing::withTrashed()->firstOrNew(['slug' => $data['slug_listing']]);

        $listing->fill([
            'title' => $data['listing_title'],
            'description' => $data['listing_description'],
            'category' => $data['category'],
            'address_line1' => $data['address'],
            'locality' => $data['locality'],
            'city' => $data['city'],
            'state' => $data['state'],
            'country_code' => 'IN',
            'postal_code' => $data['pin'],
            'latitude' => $data['lat'],
            'longitude' => $data['lng'],
            'timezone' => 'Asia/Kolkata',
            'max_guests' => $data['guests'],
            'bedrooms' => $data['bedrooms'],
            'beds' => $data['beds'],
            'bathrooms' => $data['baths'],
            'amenities' => $data['amenities'],
            'currency' => 'INR',
            'nightly_price_minor' => $data['nightly'] * 100,
            'cleaning_fee_minor' => $data['cleaning'] * 100,
            'min_nights' => 1,
            'max_nights' => 30,
            'instant_book' => false,
        ]);

        $listing->host_id = $host->id;
        $listing->status = 'pending_approval';
        $listing->submitted_at = now()->subHours(random_int(3, 40));
        $listing->approved_at = null;
        $listing->rating_avg = 0;
        $listing->rating_count = 0;
        $listing->save();

        $this->photos($listing, $data['slug_listing']);

        return $listing;
    }

    private function photos(Listing $listing, string $folder): void
    {
        if ($listing->photos()->exists()) {
            return;
        }

        $source = database_path('seeders/photos/hosts/'.$folder);

        if (! File::isDirectory($source)) {
            $this->command->warn("No sample photos at {$source}.");

            return;
        }

        $position = 0;

        foreach (collect(File::files($source))->sortBy(fn ($f) => $f->getFilename()) as $file) {
            $path = "listings/{$listing->public_id}/".$file->getFilename();
            Storage::disk('public')->put($path, File::get($file->getRealPath()));

            $listing->photos()->create([
                'path' => $path,
                'caption' => str($file->getFilenameWithoutExtension())->after('-')->headline(),
                'position' => ++$position,
            ]);
        }
    }

    private function applications(): array
    {
        return [
            [
                'slug' => 'rajesh-mehta', 'name' => 'Rajesh Mehta', 'email' => 'rajesh.host@test.com',
                'phone' => '+919876500021', 'display_name' => 'Mehta Havelis', 'bank' => 'HDFC Bank',
                'ifsc' => 'HDFC0000123', 'last4' => '2291', 'bank_verified' => true,
                'bio' => 'Third-generation family haveli in the old city, restored room by room.',
                'slug_listing' => 'pink-city-haveli', 'listing_title' => 'Pink City Haveli, courtyard suite',
                'listing_description' => 'A restored haveli suite off Hawa Mahal Road, opening onto a sandstone courtyard. '
                    ."Thick walls keep it cool through the afternoon, and breakfast is served under the arches. \n\n"
                    .'Two bedrooms, a sitting room, and a terrace looking towards Nahargarh.',
                'category' => 'ryokan_heritage', 'address' => '7 Chandpole Bazaar', 'locality' => 'Old City',
                'city' => 'Jaipur', 'state' => 'Rajasthan', 'pin' => '302001', 'lat' => 26.9260, 'lng' => 75.8235,
                'guests' => 4, 'bedrooms' => 2, 'beds' => 3, 'baths' => 2, 'nightly' => 7200, 'cleaning' => 1500,
                'amenities' => ['wifi', 'ac', 'kitchen', 'parking', 'geyser'],
            ],
            [
                'slug' => 'anita-nair', 'name' => 'Anita Nair', 'email' => 'anita.host@test.com',
                'phone' => '+919876500022', 'display_name' => 'Backwater Homes', 'bank' => 'Federal Bank',
                'ifsc' => 'FDRL0001234', 'last4' => '7734', 'bank_verified' => false,
                'bio' => 'Two waterfront houses near Fort Kochi, run with my brother.',
                'slug_listing' => 'backwater-villa', 'listing_title' => 'Backwater Villa with private jetty',
                'listing_description' => 'A teak and lime villa on the water at Vypin, twenty minutes by ferry from Fort Kochi. '
                    ."Fishing boats pass at dawn, and the veranda catches the breeze all evening. \n\n"
                    .'Three bedrooms, a cook available on request, and a jetty you can swim from.',
                'category' => 'private_villa', 'address' => 'Kannamali Beach Road', 'locality' => 'Vypin',
                'city' => 'Kochi', 'state' => 'Kerala', 'pin' => '682008', 'lat' => 9.9312, 'lng' => 76.2673,
                'guests' => 6, 'bedrooms' => 3, 'beds' => 4, 'baths' => 3, 'nightly' => 9600, 'cleaning' => 2000,
                'amenities' => ['wifi', 'ac', 'kitchen', 'parking', 'pool'],
            ],
            [
                'slug' => 'tenzing-bhutia', 'name' => 'Tenzing Bhutia', 'email' => 'tenzing.host@test.com',
                'phone' => '+919876500023', 'display_name' => 'Ridge Bungalows', 'bank' => 'State Bank of India',
                'ifsc' => 'SBIN0004321', 'last4' => '1180', 'bank_verified' => false,
                'bio' => 'A tea estate bungalow my grandfather managed, now open to guests.',
                'slug_listing' => 'tea-garden-bungalow', 'listing_title' => 'Tea Garden Bungalow above Darjeeling',
                'listing_description' => 'A planter\'s bungalow set in working tea gardens, an hour from Darjeeling town. '
                    ."Kanchenjunga is visible from the lawn on clear mornings. \n\n"
                    .'Wood fires in every room, estate walks with the manager, and meals cooked on the premises.',
                'category' => 'cabin', 'address' => 'Happy Valley Estate Road', 'locality' => 'Happy Valley',
                'city' => 'Darjeeling', 'state' => 'West Bengal', 'pin' => '734101', 'lat' => 27.0500, 'lng' => 88.2600,
                'guests' => 5, 'bedrooms' => 3, 'beds' => 3, 'baths' => 2, 'nightly' => 8400, 'cleaning' => 1800,
                'amenities' => ['wifi', 'heating', 'kitchen', 'parking', 'power_backup'],
            ],
            [
                'slug' => 'marie-anand', 'name' => 'Marie Anand', 'email' => 'marie.host@test.com',
                'phone' => '+919876500024', 'display_name' => 'White Town Stays', 'bank' => 'ICICI Bank',
                'ifsc' => 'ICIC0002345', 'last4' => '5506', 'bank_verified' => true,
                'bio' => 'Restoring colonial houses in White Town and letting them carefully.',
                'slug_listing' => 'french-quarter-house', 'listing_title' => 'French Quarter house with inner courtyard',
                'listing_description' => 'A courtyard house on a quiet street in White Town, two minutes from the promenade. '
                    ."Shuttered windows, terracotta floors, and a frangipani tree in the middle. \n\n"
                    .'Bicycles included, and the bakery on the corner opens at six.',
                'category' => 'urban_penthouse', 'address' => '14 Rue Dumas', 'locality' => 'White Town',
                'city' => 'Puducherry', 'state' => 'Puducherry', 'pin' => '605001', 'lat' => 11.9336, 'lng' => 79.8355,
                'guests' => 4, 'bedrooms' => 2, 'beds' => 2, 'baths' => 2, 'nightly' => 6800, 'cleaning' => 1400,
                'amenities' => ['wifi', 'ac', 'kitchen', 'workspace', 'lift'],
            ],
            [
                'slug' => 'sunil-rawat', 'name' => 'Sunil Rawat', 'email' => 'sunil.host@test.com',
                'phone' => '+919876500025', 'display_name' => 'River Bend Retreats', 'bank' => 'Punjab National Bank',
                'ifsc' => 'PUNB0123456', 'last4' => '9042', 'bank_verified' => false,
                'bio' => 'Quiet riverside rooms for people who come to walk and not much else.',
                'slug_listing' => 'ganga-view-retreat', 'listing_title' => 'Ganga View Retreat, Tapovan',
                'listing_description' => 'Four rooms above the river at Tapovan, away from the main road and the crowds. '
                    ."Mornings are for the water; afternoons for the terrace. \n\n"
                    .'Vegetarian kitchen, no alcohol, and yoga classes a short walk away.',
                'category' => 'workation_ready', 'address' => 'Tapovan Sarai Road', 'locality' => 'Tapovan',
                'city' => 'Rishikesh', 'state' => 'Uttarakhand', 'pin' => '249192', 'lat' => 30.1288, 'lng' => 78.3200,
                'guests' => 3, 'bedrooms' => 1, 'beds' => 2, 'baths' => 1, 'nightly' => 4300, 'cleaning' => 900,
                'amenities' => ['wifi', 'workspace', 'kitchen', 'geyser', 'power_backup'],
            ],
        ];
    }
}
