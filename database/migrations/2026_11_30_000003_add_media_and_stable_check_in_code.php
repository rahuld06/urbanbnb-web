<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * messages: a live camera photo (with the GPS position and time it was taken)
 * or a video of at most 10 seconds. Files live on the private disk and are
 * served through short-lived signed links.
 *
 * bookings.check_in_code_encrypted: the guest's check-in code, so showing it
 * again returns the same code instead of replacing it (which broke QR scans).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('attachment_path')->nullable()->after('body');
            $table->string('attachment_kind', 10)->nullable()->after('attachment_path');   // photo | video
            $table->string('attachment_mime', 60)->nullable()->after('attachment_kind');
            $table->unsignedInteger('attachment_bytes')->nullable()->after('attachment_mime');
            $table->unsignedInteger('video_ms')->nullable()->after('attachment_bytes');
            $table->decimal('latitude', 10, 7)->nullable()->after('video_ms');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->unsignedInteger('location_accuracy_m')->nullable()->after('longitude');
            $table->timestamp('captured_at')->nullable()->after('location_accuracy_m');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->text('check_in_code_encrypted')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('check_in_code_encrypted');
        });
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['attachment_path', 'attachment_kind', 'attachment_mime', 'attachment_bytes', 'video_ms',
                'latitude', 'longitude', 'location_accuracy_m', 'captured_at']);
        });
    }
};
