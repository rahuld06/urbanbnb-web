<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            if (!Schema::hasColumn('listings', 'custom_amenities'))
                $table->json('custom_amenities')->nullable()->after('amenities');
            if (!Schema::hasColumn('listings', 'pets_allowed'))
                $table->boolean('pets_allowed')->default(false)->after('amenities');
            if (!Schema::hasColumn('listings', 'booking_policy'))
                $table->string('booking_policy')->default('platform')->after('instant_book');
        });

        Schema::table('bookings', function (Blueprint $table) {
            if (!Schema::hasColumn('bookings', 'guests_adults'))
                $table->unsignedSmallInteger('guests_adults')->default(1)->after('guests_count');
            if (!Schema::hasColumn('bookings', 'guests_children'))
                $table->unsignedSmallInteger('guests_children')->default(0)->after('guests_adults');
            if (!Schema::hasColumn('bookings', 'guests_infants'))
                $table->unsignedSmallInteger('guests_infants')->default(0)->after('guests_children');
            if (!Schema::hasColumn('bookings', 'guests_pets'))
                $table->unsignedSmallInteger('guests_pets')->default(0)->after('guests_infants');
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn(['custom_amenities', 'pets_allowed', 'booking_policy']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['guests_adults', 'guests_children', 'guests_infants', 'guests_pets']);
        });
    }
};
