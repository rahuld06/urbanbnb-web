<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dispute outcomes can split a booking: refund part to the guest and pay the
 * rest to the host. The original split stays intact (and keeps satisfying the
 * CHECK constraint); this column records what the host is actually owed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('escrow_transactions', function (Blueprint $table) {
            $table->unsignedBigInteger('settlement_host_payout_minor')->nullable()->after('host_payout_minor');
            $table->string('settlement_note', 500)->nullable()->after('settlement_host_payout_minor');
        });
    }

    public function down(): void
    {
        Schema::table('escrow_transactions', function (Blueprint $table) {
            $table->dropColumn(['settlement_host_payout_minor', 'settlement_note']);
        });
    }
};
