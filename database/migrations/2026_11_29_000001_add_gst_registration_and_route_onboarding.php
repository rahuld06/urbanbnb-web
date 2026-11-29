<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GST by the host's registration, commission GST, TCS, and Razorpay Route
 * linked-account onboarding.
 *
 * escrow_transactions
 *   commission_gst_minor / commission_gst_payer   GST on the host commission and who paid it
 *   room_gst_to_host_minor                        room GST sent to a GST-registered host
 *                                                 (room_gst_minor stays "room GST UrbanBnB holds")
 *   tcs_minor                                     TCS kept from a registered host's payout
 * All four are already inside gross / host_payout / tax_minor, so the existing
 * split CHECK (gross = fee + commission + payout + deposit + tax) is unchanged.
 *
 * bookings.commission_gst_minor   for reports; the guest-facing fee_gst_minor already
 *                                 includes it when the guest pays it
 *
 * host_profiles   what Route needs to open a linked account. PAN and the full
 *                 bank account number are encrypted with APP_KEY (model casts).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('escrow_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('commission_gst_minor')->default(0)->after('tax_minor');
            $table->string('commission_gst_payer', 10)->default('guest')->after('commission_gst_minor');
            $table->unsignedBigInteger('room_gst_to_host_minor')->default(0)->after('room_gst_minor');
            $table->unsignedBigInteger('tcs_minor')->default(0)->after('room_gst_to_host_minor');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('commission_gst_minor')->default(0)->after('room_gst_bps');
        });

        Schema::table('host_profiles', function (Blueprint $table) {
            $table->string('legal_name', 120)->nullable();
            $table->string('business_type', 20)->nullable();          // individual | proprietorship
            $table->text('pan_encrypted')->nullable();
            $table->string('pan_last4', 4)->nullable();
            $table->text('bank_account_number_encrypted')->nullable(); // kept so Route can be set up after the penny drop
            $table->string('razorpay_stakeholder_id')->nullable();
            $table->string('razorpay_route_product_id')->nullable();
            // created | under_review | needs_clarification | activated | suspended | rejected | failed
            $table->string('razorpay_route_status', 30)->nullable();
            $table->string('razorpay_route_note', 500)->nullable();
            $table->timestamp('razorpay_route_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('host_profiles', function (Blueprint $table) {
            $table->dropColumn(['legal_name', 'business_type', 'pan_encrypted', 'pan_last4', 'bank_account_number_encrypted',
                'razorpay_stakeholder_id', 'razorpay_route_product_id', 'razorpay_route_status', 'razorpay_route_note', 'razorpay_route_updated_at']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('commission_gst_minor');
        });
        Schema::table('escrow_transactions', function (Blueprint $table) {
            $table->dropColumn(['commission_gst_minor', 'commission_gst_payer', 'room_gst_to_host_minor', 'tcs_minor']);
        });
    }
};
