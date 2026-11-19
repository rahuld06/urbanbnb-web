<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * A Shillong host with two places, both with photos:
 *   • Pine Hollow Cottage  — submitted, waiting in the admin approval queue
 *   • Mawkhar Attic Studio — already approved, so guests can see photos on the site
 *
 * The images in database/seeders/photos/shillong are generated illustrations,
 * not photographs of real properties. Replace them before going anywhere near production.
 *
 *   php artisan db:seed --class=ShillongSeeder
 */
class ShillongSeeder extends Seeder
{
    public function run(): void
    {
        // Test accounts with known passwords. Local only, on purpose.
        if (! app()->environment(['local', 'testing'])) {
            $this->command->error('Seeders carry known passwords and are blocked outside local.');

            return;
        }
        $host = User::firstOrCreate(
            ['email' => 'host.shillong@test.com'],
            ['name' => 'Daphi Kharkongor', 'password' => 'Host@12345', 'phone' => '+919876500010'],
        );
        $host->forceFill(['role' => 'host', 'is_identity_verified' => true, 'is_email_verified' => true])->save();

        $host->hostProfile()->firstOrCreate(['user_id' => $host->id], ['display_name' => 'Khasi Hills Stays'])
            ->forceFill([
                'status' => 'approved',
                'bio' => 'Two family-run places in Shillong, both a short drive from Police Bazar.',
                'payout_method' => 'bank_account',
                'bank_account_holder' => 'Daphi Kharkongor',
                'bank_name' => 'State Bank of India',
                'bank_ifsc' => 'SBIN0001234',
                'bank_account_last4' => '8821',
                'razorpayx_contact_id' => 'cont_demo_shillong',
                'razorpayx_fund_account_id' => 'fa_demo_shillong',
                'bank_validated_at' => now(),
                'is_bank_mandate_verified' => true,
                'is_property_docs_verified' => true,
                'payout_destination_changed_at' => null,
                'trust_score' => 97.5,
            ])->save();

        $pending = $this->listing($host, [
            'slug' => 'pine-hollow-cottage-shillong',
            'title' => 'Pine Hollow Cottage with valley view',
            'description' => 'A two-bedroom stone cottage on the pine slope above Laitumkhrah, with a glass-fronted '
                ."living room looking down the valley. Mornings are misty and quiet; Police Bazar is a ten minute drive. \n\n"
                .'Wood heater, hot water through the day, and a kitchen stocked for making your own breakfast. '
                .'Parking for one car inside the gate.',
            'category' => 'cabin',
            'address_line1' => 'Pine Hollow, Dhankheti Road',
            'locality' => 'Laitumkhrah',
            'postal_code' => '793003',
            'latitude' => 25.5744,
            'longitude' => 91.8930,
            'max_guests' => 5,
            'bedrooms' => 2,
            'beds' => 3,
            'bathrooms' => 2,
            'nightly' => 5200,
            'cleaning' => 1200,
            'instant_book' => false,
        ], status: 'pending_approval');

        $approved = $this->listing($host, [
            'slug' => 'mawkhar-attic-studio-shillong',
            'title' => 'Mawkhar Attic Studio near Police Bazar',
            'description' => 'A bright attic studio five minutes from Police Bazar, good for one or two people. '
                ."Sloped wooden ceiling, a desk by the window, and strong internet for working days. \n\n"
                .'Cafés, the market and shared taxis are all walkable, so you can leave the car behind.',
            'category' => 'workation_ready',
            'address_line1' => '14 Mawkhar Main Road',
            'locality' => 'Mawkhar',
            'postal_code' => '793001',
            'latitude' => 25.5788,
            'longitude' => 91.8869,
            'max_guests' => 2,
            'bedrooms' => 1,
            'beds' => 1,
            'bathrooms' => 1,
            'nightly' => 3400,
            'cleaning' => 700,
            'instant_book' => true,
        ], status: 'approved');

        $this->command->info('Host:     host.shillong@test.com / Host@12345');
        $this->command->info('Waiting for approval: '.$pending->title.'  ('.$pending->photos()->count().' photos)');
        $this->command->info('Live on the site:     '.$approved->title.'  ('.$approved->photos()->count().' photos)');
        $this->command->newLine();
        $this->command->warn('The photos are generated illustrations, not real property photographs.');
    }

    private function listing(User $host, array $data, string $status): Listing
    {
        $listing = Listing::withTrashed()->firstOrNew(['slug' => $data['slug']]);

        $listing->fill([
            'title' => $data['title'],
            'description' => $data['description'],
            'category' => $data['category'],
            'address_line1' => $data['address_line1'],
            'locality' => $data['locality'],
            'city' => 'Shillong',
            'state' => 'Meghalaya',
            'country_code' => 'IN',
            'postal_code' => $data['postal_code'],
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'timezone' => 'Asia/Kolkata',
            'max_guests' => $data['max_guests'],
            'bedrooms' => $data['bedrooms'],
            'beds' => $data['beds'],
            'bathrooms' => $data['bathrooms'],
            'amenities' => ['wifi', 'kitchen', 'heating', 'geyser', 'workspace', 'parking', 'power_backup'],
            'currency' => 'INR',
            'nightly_price_minor' => $data['nightly'] * 100,
            'cleaning_fee_minor' => $data['cleaning'] * 100,
            'min_nights' => 1,
            'max_nights' => 30,
            'instant_book' => $data['instant_book'],
        ]);

        $listing->host_id = $host->id;
        $listing->status = $status;
        $listing->submitted_at = now()->subHours(6);
        $listing->approved_at = $status === 'approved' ? now()->subHours(2) : null;
        $listing->rating_avg = 0;  // ratings come from real reviews now
        $listing->rating_count = 0;
        $listing->save();

        $this->attachPhotos($listing);

        return $listing;
    }

    private function attachPhotos(Listing $listing): void
    {
        if ($listing->photos()->exists()) {
            return;
        }

        $source = database_path('seeders/photos/shillong');

        if (! File::isDirectory($source)) {
            $this->command->warn("No seed photos found at {$source}; skipping images.");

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
}
