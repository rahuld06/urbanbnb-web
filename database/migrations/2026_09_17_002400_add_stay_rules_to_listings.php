<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            /*
            | Which weekdays a stay may start and end on, as ISO numbers
            | (1 = Monday … 7 = Sunday). Null means any day, which is the
            | sensible default: most hosts never want this.
            */
            $table->json('arrival_days')->nullable()->after('max_nights');
            $table->json('departure_days')->nullable()->after('arrival_days');

            // Nights kept free after each checkout, for cleaning or airing.
            $table->unsignedTinyInteger('preparation_days')->default(0)->after('departure_days');
        });

        Schema::table('listing_nights', function (Blueprint $table) {
            // A label for host blocks: "Diwali — family staying", "Deep clean".
            $table->string('label', 120)->nullable()->after('external_uid');
            $table->string('guest_name', 120)->nullable()->after('label');
        });

        // 'manual' covers a reservation the host took directly: a real guest in
        // the room, but no money through the platform.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE listing_nights MODIFY COLUMN source
            ENUM('booking', 'host_block', 'ical', 'manual', 'preparation') NOT NULL DEFAULT 'booking'");
        }
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn(['arrival_days', 'departure_days', 'preparation_days']);
        });

        Schema::table('listing_nights', function (Blueprint $table) {
            $table->dropColumn(['label', 'guest_name']);
        });

        if (DB::getDriverName() === 'mysql') {

            DB::statement("ALTER TABLE listing_nights MODIFY COLUMN source
            ENUM('booking', 'host_block', 'ical') NOT NULL DEFAULT 'booking'");

        }
    }
};
