<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Who brought in which host, and the money that earned them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('host_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->index()->constrained('users')->restrictOnDelete();
            $table->foreignId('referred_host_id')->unique()->constrained('users')->restrictOnDelete();
            // The next four are copied at sign-up and never change afterwards.
            $table->enum('referrer_role', ['host', 'partner'])->index();
            $table->string('referral_code_used', 16);
            $table->enum('status', ['pending', 'qualified', 'rewarded', 'rejected'])->default('pending')->index();
            $table->enum('reward_type', ['wallet_credit', 'bank_payout']);
            $table->decimal('reward_amount', 10, 2);
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();
        });

        // One credit per referral, enforced by the unique key. Unpaid rows are
        // the balance owed; paid_at and the bank reference close them.
        Schema::create('reward_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->index()->constrained()->restrictOnDelete();
            $table->foreignId('host_referral_id')->unique()->constrained()->restrictOnDelete();
            $table->enum('reward_type', ['wallet_credit', 'bank_payout']);
            $table->decimal('amount', 10, 2);
            $table->timestamp('paid_at')->nullable();
            $table->string('payout_reference', 60)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reward_ledger_entries');
        Schema::dropIfExists('host_referrals');
    }
};
