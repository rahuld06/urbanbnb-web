<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // Calendars imported from Airbnb, Booking.com, Google and the rest.
        Schema::create('calendar_feeds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);                 // "Airbnb", "Booking.com"
            $table->text('url');
            $table->timestamp('last_synced_at')->nullable();
            $table->unsignedSmallInteger('last_event_count')->default(0);
            $table->string('last_error', 300)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['listing_id', 'is_active']);
        });

        Schema::table('listing_nights', function (Blueprint $table) {
            // Which feed put this block here, so a removed event can be cleaned up.
            $table->foreignId('calendar_feed_id')->nullable()->after('booking_id')
                ->constrained()->cascadeOnDelete();
            $table->string('external_uid', 191)->nullable()->after('calendar_feed_id');
            $table->index(['calendar_feed_id', 'external_uid']);
        });

        // enum() has no "add a value" in Laravel's builder, so this is raw SQL.
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE listing_nights MODIFY COLUMN source
            ENUM('booking', 'host_block', 'ical') NOT NULL DEFAULT 'booking'");
        }

        // Each listing publishes its own calendar at an unguessable address.
        Schema::table('listings', function (Blueprint $table) {
            $table->string('ical_token', 48)->nullable()->unique()->after('public_id');
        });

        foreach (DB::table('listings')->pluck('id') as $id) {
            DB::table('listings')->where('id', $id)->update(['ical_token' => Str::random(40)]);
        }
    }

    public function down(): void
    {
        Schema::table('listing_nights', function (Blueprint $table) {
            $table->dropConstrainedForeignId('calendar_feed_id');
            $table->dropColumn('external_uid');
        });

        if (DB::getDriverName() === 'mysql') {

            DB::statement("ALTER TABLE listing_nights MODIFY COLUMN source
            ENUM('booking', 'host_block') NOT NULL DEFAULT 'booking'");

        }

        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn('ical_token');
        });

        Schema::dropIfExists('calendar_feeds');
    }
};
