<?php

declare(strict_types=1);

use App\Enums\ListingCategory;
use App\Enums\ListingStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listings', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique(); // exposed in URLs instead of auto-increment ids
            $table->foreignId('host_id')->constrained('users')->restrictOnDelete();

            $table->string('title', 160);
            $table->string('slug', 190)->unique();
            $table->text('description');
            $table->enum('category', array_column(ListingCategory::cases(), 'value'))->index();

            // Location
            $table->string('address_line1');
            $table->string('address_line2')->nullable();
            $table->string('locality')->nullable();           // "Gion District", "Indiranagar"
            $table->string('city', 100);
            $table->string('state', 100)->nullable();
            $table->char('country_code', 2);
            $table->string('postal_code', 20)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('timezone', 64)->default('Asia/Kolkata'); // drives check-in / payout timing

            // Capacity
            $table->unsignedSmallInteger('max_guests');
            $table->unsignedSmallInteger('bedrooms')->default(1);
            $table->unsignedSmallInteger('beds')->default(1);
            $table->decimal('bathrooms', 3, 1)->default(1);
            $table->json('amenities')->nullable();

            // Pricing: integer minor units (paise). Never floats.
            $table->char('currency', 3)->default('INR');
            $table->unsignedBigInteger('nightly_price_minor');
            $table->unsignedBigInteger('cleaning_fee_minor')->default(0);
            $table->unsignedBigInteger('security_deposit_minor')->default(0);

            // Rules
            $table->time('check_in_time')->default('14:00:00');
            $table->time('check_out_time')->default('11:00:00');
            $table->unsignedSmallInteger('min_nights')->default(1);
            $table->unsignedSmallInteger('max_nights')->default(30);
            $table->boolean('instant_book')->default(false);

            // Moderation
            $table->enum('status', array_column(ListingStatus::cases(), 'value'))
                ->default(ListingStatus::Draft->value);
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();

            // Denormalised review stats (updated by a job, not on read)
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'city']);
            $table->index(['status', 'category', 'nightly_price_minor']);
            $table->index(['latitude', 'longitude']);
        });

        Schema::create('listing_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('caption', 160)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['listing_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_photos');
        Schema::dropIfExists('listings');
    }
};
