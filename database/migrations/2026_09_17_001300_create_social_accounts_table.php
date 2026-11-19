<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Which Google accounts and phone numbers may sign in as which user. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 30);          // google.com | phone
            $table->string('provider_uid', 191);     // Firebase UID
            $table->string('email', 190)->nullable();
            $table->string('phone', 20)->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();

            // One identity belongs to exactly one account.
            $table->unique(['provider', 'provider_uid']);
            $table->index(['user_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_accounts');
    }
};
