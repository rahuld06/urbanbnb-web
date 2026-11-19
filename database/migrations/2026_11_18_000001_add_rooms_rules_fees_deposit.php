<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rooms/units, house rules, extra-guest fees, a charged security deposit and
 * cancellation tiers.
 *
 * The deposit rides inside the same payment as the stay, so the guest makes
 * one payment. The escrow row records it separately so it is never paid out
 * to the host with the stay and can be returned or claimed on its own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table) {
            $table->text('house_rules')->nullable()->after('description');
            $table->boolean('smoking_allowed')->default(false)->after('pets_allowed');
            $table->boolean('parties_allowed')->default(false)->after('smoking_allowed');
            $table->time('quiet_hours_start')->nullable()->after('parties_allowed');
            $table->time('quiet_hours_end')->nullable()->after('quiet_hours_start');
            // Guests included in the nightly price. Null means "no extra-guest pricing".
            $table->unsignedSmallInteger('base_guests')->nullable()->after('max_guests');
            $table->unsignedBigInteger('extra_guest_fee_minor')->default(0)->after('cleaning_fee_minor');
            // 'platform' keeps the original promise (full refund before arrival).
            $table->string('cancellation_policy', 20)->default('platform')->after('booking_policy');
        });

        Schema::create('listing_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('description', 500)->nullable();
            $table->unsignedSmallInteger('max_guests')->default(2);
            $table->unsignedSmallInteger('bedrooms')->default(1);
            $table->unsignedSmallInteger('beds')->default(1);
            // Null falls back to the listing's own nightly price.
            $table->unsignedBigInteger('nightly_price_minor')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['listing_id', 'is_active']);
        });

        Schema::table('listing_nights', function (Blueprint $table) {
            // 0 = the whole property (every existing row). A real id = one room.
            // Not a foreign key on purpose: 0 has to be a legal value.
            $table->unsignedBigInteger('unit_id')->default(0)->after('listing_id');
        });

        // New key first, so the listing_id foreign key always has an index to use.
        Schema::table('listing_nights', function (Blueprint $table) {
            $table->unique(['listing_id', 'unit_id', 'night'], 'listing_nights_unit_night_unique');
        });
        Schema::table('listing_nights', function (Blueprint $table) {
            $table->dropUnique(['listing_id', 'night']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('unit_id')->nullable()->after('listing_id');
            $table->unsignedBigInteger('extra_guest_fee_minor')->default(0)->after('cleaning_fee_minor');
            $table->unsignedBigInteger('security_deposit_minor')->default(0)->after('extra_guest_fee_minor');
            $table->string('cancellation_policy', 20)->default('platform')->after('security_deposit_minor');
            $table->unsignedBigInteger('cancellation_refund_minor')->nullable()->after('cancellation_reason');
        });

        Schema::table('escrow_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('deposit_minor')->default(0)->after('guest_service_fee_minor');
            // none | held | returned | claimed | settled
            $table->string('deposit_status', 20)->default('none')->after('deposit_minor');
            $table->unsignedBigInteger('deposit_returned_minor')->default(0)->after('deposit_status');
            $table->unsignedBigInteger('deposit_claim_minor')->default(0)->after('deposit_returned_minor');
            $table->unsignedBigInteger('deposit_awarded_minor')->default(0)->after('deposit_claim_minor');
            $table->string('deposit_claim_reason', 1000)->nullable()->after('deposit_awarded_minor');
            $table->timestamp('deposit_claimed_at')->nullable()->after('deposit_claim_reason');
            $table->timestamp('deposit_settled_at')->nullable()->after('deposit_claimed_at');
            // Set when the host is still owed money after a deposit decision and a
            // human has to send it. Cleared by `deposits:mark-paid`.
            $table->timestamp('deposit_award_paid_at')->nullable()->after('deposit_settled_at');
            $table->index(['deposit_status', 'deposit_settled_at']);
        });

        if (DB::getDriverName() === 'mysql') {
            // MySQL 8 spells it DROP CHECK, MariaDB spells it DROP CONSTRAINT.
            try {
                DB::statement('ALTER TABLE escrow_transactions DROP CHECK chk_escrow_split');
            } catch (Throwable) {
                DB::statement('ALTER TABLE escrow_transactions DROP CONSTRAINT chk_escrow_split');
            }

            DB::statement(
                'ALTER TABLE escrow_transactions ADD CONSTRAINT chk_escrow_split CHECK '
                .'(gross_amount_minor = guest_service_fee_minor + platform_commission_minor + host_payout_minor + deposit_minor)'
            );
            DB::statement(
                'ALTER TABLE escrow_transactions ADD CONSTRAINT chk_escrow_deposit CHECK '
                .'(deposit_returned_minor + deposit_awarded_minor <= deposit_minor)'
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE escrow_transactions DROP CHECK chk_escrow_deposit');
            DB::statement('ALTER TABLE escrow_transactions DROP CHECK chk_escrow_split');
            DB::statement(
                'ALTER TABLE escrow_transactions ADD CONSTRAINT chk_escrow_split CHECK '
                .'(gross_amount_minor = guest_service_fee_minor + platform_commission_minor + host_payout_minor)'
            );
        }

        Schema::table('escrow_transactions', function (Blueprint $table) {
            $table->dropIndex(['deposit_status', 'deposit_settled_at']);
            $table->dropColumn(['deposit_minor', 'deposit_status', 'deposit_returned_minor', 'deposit_claim_minor',
                'deposit_awarded_minor', 'deposit_claim_reason', 'deposit_claimed_at', 'deposit_settled_at',
                'deposit_award_paid_at']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['unit_id', 'extra_guest_fee_minor', 'security_deposit_minor',
                'cancellation_policy', 'cancellation_refund_minor']);
        });

        Schema::table('listing_nights', function (Blueprint $table) {
            $table->unique(['listing_id', 'night']);
        });
        Schema::table('listing_nights', function (Blueprint $table) {
            $table->dropUnique('listing_nights_unit_night_unique');
            $table->dropColumn('unit_id');
        });

        Schema::dropIfExists('listing_units');

        Schema::table('listings', function (Blueprint $table) {
            $table->dropColumn(['house_rules', 'smoking_allowed', 'parties_allowed', 'quiet_hours_start',
                'quiet_hours_end', 'base_guests', 'extra_guest_fee_minor', 'cancellation_policy']);
        });
    }
};
