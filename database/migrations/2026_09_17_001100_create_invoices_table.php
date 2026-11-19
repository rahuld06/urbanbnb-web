<?php

declare(strict_types=1);

use App\Enums\InvoiceType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            // e.g. INV/2026-27/000042 — unique, gapless within its series
            $table->string('number', 40)->unique();
            $table->enum('type', array_column(InvoiceType::cases(), 'value'));
            $table->string('financial_year', 9);            // 2026-27

            $table->foreignId('user_id')->constrained()->restrictOnDelete();     // who it is addressed to
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('escrow_transaction_id')->nullable()->constrained()->nullOnDelete();

            $table->char('currency', 3)->default('INR');
            $table->unsignedBigInteger('subtotal_minor');       // before platform fees
            $table->unsignedBigInteger('fee_minor');            // the platform's own charge
            $table->unsignedBigInteger('fee_tax_minor');        // GST on that charge
            $table->unsignedBigInteger('total_minor');          // what changed hands
            $table->unsignedSmallInteger('fee_tax_bps');        // rate snapshot

            // Frozen copies: an invoice must never change when a profile is edited.
            $table->json('issuer');     // company details at time of issue
            $table->json('recipient');  // name, and GSTIN if the host gave one
            $table->json('lines');      // description, qty, amount per line
            $table->string('notes', 500)->nullable();

            $table->timestamp('issued_at');
            $table->timestamps();

            $table->index(['user_id', 'type']);
            $table->index(['booking_id', 'type']);
        });

        // One row per series per year, locked while a number is taken.
        Schema::create('invoice_counters', function (Blueprint $table) {
            $table->string('series', 40)->primary();   // "INV/2026-27"
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_counters');
        Schema::dropIfExists('invoices');
    }
};
