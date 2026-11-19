<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_feeds', function (Blueprint $table) {
            // How often to pull this feed, in minutes.
            $table->unsignedSmallInteger('sync_interval_minutes')->default(60)->after('is_active');

            // Consecutive failures. A feed that has failed repeatedly is backed
            // off rather than hammered every hour, and surfaced to the host.
            $table->unsignedTinyInteger('consecutive_failures')->default(0)->after('last_error');
            $table->timestamp('last_attempted_at')->nullable()->after('last_synced_at');

            $table->index(['is_active', 'last_attempted_at']);
        });
    }

    public function down(): void
    {
        Schema::table('calendar_feeds', function (Blueprint $table) {
            $table->dropColumn(['sync_interval_minutes', 'consecutive_failures', 'last_attempted_at']);
        });
    }
};
