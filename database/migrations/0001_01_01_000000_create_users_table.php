<?php

declare(strict_types=1);

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Replaces Laravel 11's default users migration (keeps password_reset_tokens + sessions,
 * which Filament's session guard needs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('phone', 20)->nullable()->unique(); // E.164, e.g. +919876543210
            $table->enum('role', array_column(UserRole::cases(), 'value'))
                ->default(UserRole::Customer->value)
                ->index();
            $table->string('password');
            $table->string('avatar_path')->nullable();

            // Verification flags (surfaced as "ID Verified" badges in the design).
            $table->timestamp('email_verified_at')->nullable();
            $table->boolean('is_email_verified')->default(false);
            $table->boolean('is_phone_verified')->default(false);
            $table->boolean('is_identity_verified')->default(false); // KYC passed (PAN / Aadhaar via provider)
            $table->boolean('is_pan_verified')->default(false);
            // Never store the Aadhaar number itself (UIDAI rules). Store only the outcome
            // and the KYC provider's reference.
            $table->boolean('is_aadhaar_verified')->default(false);
            $table->string('kyc_provider_reference')->nullable();
            $table->timestamp('identity_verified_at')->nullable();

            $table->string('stripe_customer_id')->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
