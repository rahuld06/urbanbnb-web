<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * GST added on top of the guest's price (off by default; see config/escrow.php).
 *
 * bookings             fee_gst_minor, room_gst_minor, room_gst_bps  (what the guest was quoted)
 * escrow_transactions  tax_minor (= fee GST + room GST), room_gst_minor, tax_refunded_minor
 *
 * The split invariant becomes
 *   gross = guest fee + commission + host payout + deposit + tax
 * so the CHECK constraint is replaced on MySQL/MariaDB (the same way as
 * 2026_11_18_000001). Existing rows have tax 0, so they keep satisfying it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('fee_gst_minor')->default(0)->after('guest_service_fee_minor');
            $table->unsignedBigInteger('room_gst_minor')->default(0)->after('fee_gst_minor');
            $table->unsignedSmallInteger('room_gst_bps')->default(0)->after('room_gst_minor');
        });

        Schema::table('escrow_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('tax_minor')->default(0)->after('deposit_minor');
            $table->unsignedBigInteger('room_gst_minor')->default(0)->after('tax_minor');
            $table->unsignedBigInteger('tax_refunded_minor')->default(0)->after('room_gst_minor');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->replaceSplitCheck(
                'gross_amount_minor = guest_service_fee_minor + platform_commission_minor + host_payout_minor + deposit_minor + tax_minor');
            DB::statement('ALTER TABLE escrow_transactions ADD CONSTRAINT chk_escrow_tax CHECK '
                .'(room_gst_minor <= tax_minor AND tax_refunded_minor <= tax_minor)');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->dropCheck('chk_escrow_tax');
            $this->replaceSplitCheck(
                'gross_amount_minor = guest_service_fee_minor + platform_commission_minor + host_payout_minor + deposit_minor');
        }

        Schema::table('escrow_transactions', function (Blueprint $table) {
            $table->dropColumn(['tax_minor', 'room_gst_minor', 'tax_refunded_minor']);
        });
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['fee_gst_minor', 'room_gst_minor', 'room_gst_bps']);
        });
    }

    private function replaceSplitCheck(string $expression): void
    {
        $this->dropCheck('chk_escrow_split');
        DB::statement("ALTER TABLE escrow_transactions ADD CONSTRAINT chk_escrow_split CHECK ({$expression})");
    }

    /** MySQL 8 spells it DROP CHECK, MariaDB spells it DROP CONSTRAINT. */
    private function dropCheck(string $name): void
    {
        try {
            DB::statement("ALTER TABLE escrow_transactions DROP CHECK {$name}");
        } catch (Throwable) {
            DB::statement("ALTER TABLE escrow_transactions DROP CONSTRAINT {$name}");
        }
    }
};
