<?php

declare(strict_types=1);

use App\Enums\DisputeStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disputes', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();             // e.g. DSP-119
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('escrow_transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('raised_by')->constrained('users')->restrictOnDelete();
            $table->enum('source', ['guest', 'host', 'admin', 'chargeback']);
            $table->string('reason_code', 50);                     // not_as_described, no_access, damage…
            $table->text('description')->nullable();
            $table->json('evidence')->nullable();                  // storage paths
            $table->enum('status', array_column(DisputeStatus::cases(), 'value'))
                ->default(DisputeStatus::Open->value)
                ->index();
            $table->unsignedBigInteger('refund_amount_minor')->nullable();
            $table->text('resolution_notes')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        // Webhook idempotency for every provider (gateways retry and reorder events).
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->string('id')->primary();                       // "<provider>:<event id>"
            $table->string('provider', 20);                        // razorpay | razorpayx | stripe | stripe_connect
            $table->string('type', 100)->index();
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('disputes');
    }
};
