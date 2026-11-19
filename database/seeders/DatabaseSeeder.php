<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * `php artisan db:seed` — footer pages always; demo hosts, listings and
     * KYC samples only outside production.
     */
    public function run(): void
    {
        $this->call(PageSeeder::class);

        if (! app()->isProduction()) {
            $this->call([
                DemoSeeder::class,
                ShillongSeeder::class,
                HostApplicationSeeder::class,
            ]);
        }
    }
}
