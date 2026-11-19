<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Listing;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local test data. Safe to run repeatedly:  php artisan db:seed --class=DemoSeeder
 *
 *  • 2 approved hosts with payable (fake) RazorpayX destinations
 *  • 1 host awaiting review  → shows in the admin Verification Queue
 *  • 8 approved listings     → visible in /api/v1/listings
 *  • 2 pending listings      → show in admin Listing Approvals
 *  • 1 customer
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // Test accounts with known passwords. Local only, on purpose.
        if (! app()->environment(['local', 'testing'])) {
            $this->command->error('Seeders carry known passwords and are blocked outside local.');

            return;
        }
        $priya = $this->host('host@test.com', 'Priya Host', 'Priya Stays', '+919876500001', 'HDFC Bank', '4401', 99.4);
        $arjun = $this->host('host2@test.com', 'Arjun Host', 'Coastal Collective', '+919876500003', 'ICICI Bank', '7732', 96.1);

        // Pending host: appears in the Verification Queue, cannot create listings yet.
        $pending = User::firstOrCreate(
            ['email' => 'host3@test.com'],
            ['name' => 'Meera Host', 'password' => 'Host@12345', 'phone' => '+919876500004'],
        );
        $pending->forceFill(['role' => 'host', 'is_identity_verified' => true])->save();
        $pending->hostProfile()->firstOrCreate(['user_id' => $pending->id], ['display_name' => 'Meera Homes']);

        User::firstOrCreate(
            ['email' => 'guest@test.com'],
            ['name' => 'Rahul Guest', 'password' => 'Guest@12345', 'phone' => '+919876500002'],
        );

        //  slug, host, title, category, locality, city, state, lat, lng, guests, bd, beds, bath, nightly ₹, cleaning ₹, instant, status
        $rows = [
            ['skyline-loft', $priya, 'Skyline Loft', 'modern_loft', 'Indiranagar', 'Bengaluru', 'Karnataka', 12.9784, 77.6408, 4, 2, 2, 2, 4800, 1500, false, 'approved'],
            ['heritage-colonial-villa', $priya, 'Heritage Colonial Villa', 'private_villa', 'Whitefield', 'Bengaluru', 'Karnataka', 12.9698, 77.7500, 8, 4, 5, 4, 14500, 3000, false, 'approved'],
            ['garden-studio-penthouse', $priya, 'Garden Studio Penthouse', 'urban_penthouse', 'Koramangala', 'Bengaluru', 'Karnataka', 12.9352, 77.6245, 2, 1, 1, 1, 3300, 900, true, 'approved'],
            ['sea-breeze-beach-house', $arjun, 'Sea Breeze Beach House', 'beachfront', 'Candolim', 'Panaji', 'Goa', 15.5180, 73.7626, 6, 3, 3, 3, 9800, 2200, true, 'approved'],
            ['old-town-ryokan-suite', $arjun, 'Old Town Ryokan Suite', 'ryokan_heritage', 'Fontainhas', 'Panaji', 'Goa', 15.4989, 73.8278, 2, 1, 1, 1, 6200, 1200, false, 'approved'],
            ['pine-ridge-cabin', $arjun, 'Pine Ridge Cabin', 'cabin', 'Bhowali', 'Nainital', 'Uttarakhand', 29.3900, 79.5000, 4, 2, 2, 2, 5600, 1400, true, 'approved'],
            ['bandra-workation-flat', $priya, 'Bandra Workation Flat', 'workation_ready', 'Bandra West', 'Mumbai', 'Maharashtra', 19.0596, 72.8295, 3, 1, 2, 1, 7400, 1600, true, 'approved'],
            ['lake-view-heritage-haveli', $arjun, 'Lake View Heritage Haveli', 'ryokan_heritage', 'Gangaur Ghat', 'Udaipur', 'Rajasthan', 24.5800, 73.6833, 5, 3, 3, 3, 11200, 2500, false, 'approved'],
            ['hilltop-tea-estate-villa', $priya, 'Hilltop Tea Estate Villa', 'private_villa', 'Coonoor', 'Ooty', 'Tamil Nadu', 11.3530, 76.7959, 6, 3, 4, 3, 8900, 2000, false, 'pending_approval'],
            ['riverside-glass-cabin', $arjun, 'Riverside Glass Cabin', 'cabin', 'Rishikesh', 'Dehradun', 'Uttarakhand', 30.0869, 78.2676, 2, 1, 1, 1, 6800, 1500, false, 'pending_approval'],
        ];

        foreach ($rows as [$slug, $host, $title, $category, $locality, $city, $state, $lat, $lng, $guests, $bd, $beds, $bath, $nightly, $cleaning, $instant, $status]) {
            $listing = Listing::withTrashed()->firstOrNew(['slug' => $slug]);
            $listing->fill([
                'title' => $title,
                'description' => "{$title} in {$locality}, {$city}. Sleeps {$guests}, with {$bd} bedrooms. Escrow-protected booking: your payment is released to the host 24 hours after a verified check-in.",
                'category' => $category,
                'address_line1' => 'Plot '.random_int(2, 90).', '.$locality,
                'locality' => $locality,
                'city' => $city,
                'state' => $state,
                'country_code' => 'IN',
                'latitude' => $lat,
                'longitude' => $lng,
                'timezone' => 'Asia/Kolkata',
                'max_guests' => $guests,
                'bedrooms' => $bd,
                'beds' => $beds,
                'bathrooms' => $bath,
                'amenities' => ['wifi', 'kitchen', 'ac', 'workspace', 'parking'],
                'currency' => 'INR',
                'nightly_price_minor' => $nightly * 100,
                'cleaning_fee_minor' => $cleaning * 100,
                'min_nights' => 1,
                'max_nights' => 30,
                'instant_book' => $instant,
            ]);
            $listing->host_id = $host->id;
            $listing->status = $status;
            $listing->submitted_at = now()->subDays(random_int(1, 6));
            $listing->approved_at = $status === 'approved' ? now() : null;
            // Ratings are computed from real reviews, never seeded.
            $listing->rating_avg = 0;
            $listing->rating_count = 0;
            $listing->save();
        }

        $approved = Listing::query()->where('status', 'approved')->count();
        $this->command->info("Seeded {$approved} approved listings, 2 pending approval.");
        $this->command->info('Guest:  guest@test.com / Guest@12345');
        $this->command->info('Hosts:  host@test.com, host2@test.com (approved) · host3@test.com (pending) / Host@12345');
        $this->command->newLine();
        $this->command->table(['Listing', 'City', '₹/night', 'Public ID'],
            Listing::query()->where('status', 'approved')->get()
                ->map(fn ($l) => [$l->title, $l->city, number_format($l->nightly_price_minor / 100), $l->public_id])
                ->all());
    }

    private function host(string $email, string $name, string $displayName, string $phone, string $bank, string $last4, float $trust): User
    {
        $user = User::firstOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => 'Host@12345', 'phone' => $phone],
        );
        $user->forceFill(['role' => 'host', 'is_identity_verified' => true, 'is_email_verified' => true])->save();

        $profile = $user->hostProfile()->firstOrCreate(['user_id' => $user->id], ['display_name' => $displayName]);
        $profile->forceFill([
            'status' => 'approved',
            'payout_method' => 'bank_account',
            'bank_account_holder' => $name,
            'bank_name' => $bank,
            'bank_ifsc' => strtoupper(substr(str_replace(' ', '', $bank), 0, 4)).'0001234',
            'bank_account_last4' => $last4,
            'razorpayx_contact_id' => 'cont_demo_'.$user->id,
            'razorpayx_fund_account_id' => 'fa_demo_'.$user->id,
            'bank_validated_at' => now(),
            'is_bank_mandate_verified' => true,
            'payout_destination_changed_at' => null, // no 72h cooldown while testing
            'trust_score' => $trust,
        ])->save();

        return $user;
    }
}
