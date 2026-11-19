<?php

declare(strict_types=1);

use App\Enums\BookingStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();            // e.g. UB-7K2M9QX4
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('listing_id')->constrained()->restrictOnDelete();
            // Denormalised from listings.host_id so host dashboards avoid a join and
            // the payee is frozen at booking time.
            $table->foreignId('host_id')->constrained('users')->restrictOnDelete();

            $table->date('check_in_date');
            $table->date('check_out_date');
            $table->unsignedSmallInteger('nights');
            $table->unsignedSmallInteger('guests_count');

            // Price snapshot (minor units). Listing price changes never alter a booking.
            $table->char('currency', 3);
            $table->unsignedBigInteger('nightly_rate_minor');
            $table->unsignedBigInteger('subtotal_minor');        // nightly_rate × nights
            $table->unsignedBigInteger('cleaning_fee_minor');
            $table->unsignedBigInteger('guest_service_fee_minor'); // "Marketplace & Escrow fee"
            $table->unsignedBigInteger('total_price_minor');     // what the guest pays

            $table->enum('status', array_column(BookingStatus::cases(), 'value'))
                ->default(BookingStatus::PendingPayment->value);
            $table->timestamp('host_response_due_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancellation_reason', 500)->nullable();

            // Arrival verification (QR code shown by guest, scanned by host).
            $table->string('check_in_code_hash')->nullable();
            $table->timestamp('scheduled_arrival_at')->nullable(); // check_in_date + listing check_in_time, stored in UTC
            $table->timestamp('checked_in_at')->nullable();
            $table->enum('check_in_method', ['qr_scan', 'host_manual', 'scheduled_fallback'])->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->timestamps();

            $table->index(['customer_id', 'status']);
            $table->index(['host_id', 'status', 'check_in_date']);
            $table->index(['listing_id', 'check_in_date']);
            $table->index(['status', 'host_response_due_at']);
        });

        /*
         * One row per occupied night. The unique key makes double-booking impossible
         * even under concurrent requests. MySQL has no range exclusion constraint,
         * so this is the most reliable option.
         */
        Schema::create('listing_nights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->date('night');
            $table->foreignId('booking_id')->nullable()->constrained()->cascadeOnDelete();
            $table->enum('source', ['booking', 'host_block'])->default('booking');
            $table->timestamps();

            $table->unique(['listing_id', 'night']);
            $table->index('booking_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_nights');
        Schema::dropIfExists('bookings');
    }
};
