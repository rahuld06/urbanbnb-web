<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // FCM registration tokens run to ~200 characters; leave room.
            $table->string('token', 512);
            $table->char('token_hash', 64)->unique();   // unique index on a hash, since MySQL cannot index 512 chars of utf8mb4
            $table->string('platform', 10);             // android | ios | web
            $table->string('app_version', 20)->nullable();
            $table->string('device_name', 80)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'platform']);
        });

        // Kept apart from notification_preferences, which the email form rewrites in full.
        Schema::table('users', function (Blueprint $table) {
            $table->json('channel_preferences')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('channel_preferences'));
        Schema::dropIfExists('device_tokens');
    }
};
