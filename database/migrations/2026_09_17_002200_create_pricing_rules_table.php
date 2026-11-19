<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);

            // Who it applies to. A listing rule beats a city rule beats a global one.
            $table->string('scope', 20)->default('global');       // global | city | listing
            $table->string('scope_value', 120)->nullable();       // the city, or the listing id
            $table->foreignId('listing_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('rule_type', 30);                      // weekend | season | occupancy | last_minute | early_bird | length_of_stay
            $table->json('conditions')->nullable();               // the thresholds for that type

            // Percent is stored in basis points, so no float ever touches money.
            $table->string('adjustment_type', 10)->default('percent');   // percent | fixed
            $table->integer('adjustment_bps')->default(0);        // +2000 = +20%, -1500 = −15%
            $table->integer('adjustment_minor')->default(0);      // for fixed adjustments

            $table->unsignedSmallInteger('priority')->default(100); // lower runs first
            $table->date('effective_from')->nullable();
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->index(['is_active', 'scope', 'priority']);
            $table->index(['listing_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pricing_rules');
    }
};
