<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Manual payouts (PAYOUT_DRIVER=manual): the company pays hosts from its own
 * bank and records the UTR in the admin panel.
 *
 * - escrow_transactions.payout_driver is an ENUM on MySQL; 'manual' is added.
 * - host_profiles.vpa_encrypted keeps a host's full UPI ID (encrypted with
 *   APP_KEY) so the admin can pay it; vpa_masked stays the display form.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE escrow_transactions MODIFY payout_driver ENUM('razorpayx','razorpay_route','manual') NOT NULL");
        }

        Schema::table('host_profiles', function (Blueprint $table) {
            $table->text('vpa_encrypted')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('host_profiles', function (Blueprint $table) {
            $table->dropColumn('vpa_encrypted');
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE escrow_transactions MODIFY payout_driver ENUM('razorpayx','razorpay_route') NOT NULL");
        }
    }
};
