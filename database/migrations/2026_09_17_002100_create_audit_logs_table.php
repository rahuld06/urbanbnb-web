<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        | One append-only record of every consequential action, whoever took it.
        |
        | The platform already had three separate trails: escrow_events,
        | verification_audits and a log file. None of them answered the question
        | staff actually ask, which is "who touched this, and when".
        |
        | Append-only is enforced in the model, not just by convention: an audit
        | log that can be edited is not evidence.
        */
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();

            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_role', 30)->nullable();
            $table->string('action', 80);                  // host.approved, booking.refunded

            $table->string('entity_type', 60)->nullable(); // App\Models\Booking
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('entity_label', 160)->nullable(); // UB-2026-0042, so the row reads without a join

            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->string('reason', 500)->nullable();

            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->timestamp('created_at')->useCurrent();

            $table->index(['entity_type', 'entity_id']);
            $table->index(['actor_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
