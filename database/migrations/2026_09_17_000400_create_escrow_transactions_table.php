<?php

declare(strict_types=1);

use App\Enums\EscrowStatus;
use App\Enums\PaymentProvider;
use App\Enums\PayoutDriver;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('escrow_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 24)->unique();          // e.g. ESC-8840-IN
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('host_id')->constrained('users')->restrictOnDelete();

            // Money (minor units). Invariant, enforced by CHECK below:
            //   gross = guest_service_fee + platform_commission + host_payout
            $table->char('currency', 3);
            $table->unsignedBigInteger('gross_amount_minor');
            $table->unsignedBigInteger('guest_service_fee_minor');
            $table->unsignedSmallInteger('commission_rate_bps');   // 500 = 5.00%, snapshotted
            $table->unsignedBigInteger('platform_commission_minor');
            $table->unsignedBigInteger('host_payout_minor');
            $table->unsignedBigInteger('refunded_amount_minor')->default(0);

            // ── Collection (gateway-neutral) ─────────────────────────────────
            $table->enum('gateway', array_column(PaymentProvider::cases(), 'value'));
            $table->string('gateway_order_id')->unique();          // Razorpay order_… | Stripe pi_…
            $table->string('gateway_payment_id')->nullable()->unique(); // Razorpay pay_… | Stripe ch_…
            $table->string('gateway_refund_id')->nullable();       // rfnd_… | re_…
            $table->string('payment_method', 30)->nullable();      // card, upi, netbanking…

            // ── Payout (driver-neutral) ──────────────────────────────────────
            $table->enum('payout_driver', array_column(PayoutDriver::cases(), 'value'));
            $table->string('payout_destination')->nullable();       // fa_… | acc_… | acct_… (resolved at payout time)
            $table->string('payout_destination_label', 60)->nullable(); // "HDFC ****4401"
            $table->string('payout_reference')->nullable()->unique(); // pout_… | trf_… | tr_…
            $table->string('payout_status', 30)->nullable();       // raw gateway status
            $table->string('payout_mode', 10)->nullable();         // IMPS | NEFT | RTGS | UPI
            $table->string('payout_utr', 40)->nullable();          // bank reference shown to hosts
            $table->unsignedSmallInteger('payout_attempt')->default(1); // part of the idempotency key
            $table->timestamp('payout_initiated_at')->nullable();

            $table->enum('status', array_column(EscrowStatus::cases(), 'value'))
                ->default(EscrowStatus::AwaitingPayment->value);

            // Timeline
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('authorization_expires_at')->nullable();
            $table->timestamp('held_at')->nullable();              // captured into escrow
            $table->timestamp('release_eligible_at')->nullable();  // arrival + 24h
            $table->timestamp('released_at')->nullable();          // payout CONFIRMED (UTR received)
            $table->timestamp('refunded_at')->nullable();
            $table->timestamp('frozen_at')->nullable();
            $table->string('frozen_reason', 500)->nullable();

            // Release bookkeeping
            $table->unsignedSmallInteger('release_attempts')->default(0);
            $table->timestamp('last_release_attempt_at')->nullable();
            $table->string('failure_code', 100)->nullable();
            $table->text('failure_message')->nullable();

            $table->timestamps();

            $table->index(['status', 'release_eligible_at']);      // payout sweep
            $table->index(['status', 'payout_initiated_at']);      // reconciliation sweep
            $table->index(['host_id', 'status']);
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement(
                'ALTER TABLE escrow_transactions ADD CONSTRAINT chk_escrow_split CHECK '
                .'(gross_amount_minor = guest_service_fee_minor + platform_commission_minor + host_payout_minor)'
            );
            DB::statement(
                'ALTER TABLE escrow_transactions ADD CONSTRAINT chk_escrow_refund CHECK '
                .'(refunded_amount_minor <= gross_amount_minor)'
            );
        }

        /*
         * Append-only, hash-chained audit ledger ("Smart Settlement Proof" in the admin UI).
         * Essential when held funds sit in the platform's own bank account: it is the
         * record of what the platform owes to whom.
         */
        Schema::create('escrow_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('escrow_transaction_id')->constrained()->restrictOnDelete();
            $table->string('event', 50);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->bigInteger('amount_minor')->default(0);
            $table->enum('actor_type', ['system', 'user', 'admin', 'gateway']);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('gateway_object_id')->nullable();
            $table->string('note', 500)->nullable();
            $table->json('meta')->nullable();
            $table->char('prev_hash', 64)->nullable();
            $table->char('hash', 64)->unique();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['escrow_transaction_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('escrow_events');
        Schema::dropIfExists('escrow_transactions');
    }
};
