<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each column is added only if it is absent.
     *
     * avatar_path already exists on the original users table, and a migration
     * that assumes otherwise fails halfway, leaving the rest unapplied.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'avatar_path')) {
                $table->string('avatar_path')->nullable()->after('phone');
            }

            if (! Schema::hasColumn('users', 'date_of_birth')) {
                $table->date('date_of_birth')->nullable()->after('avatar_path');
            }

            if (! Schema::hasColumn('users', 'country')) {
                $table->string('country', 2)->default('IN')->after('date_of_birth');
            }

            if (! Schema::hasColumn('users', 'preferred_language')) {
                $table->string('preferred_language', 5)->default('en')->after('country');
            }

            // Who to call if something happens during a stay. Optional, and only
            // ever shown to support staff handling that booking.
            if (! Schema::hasColumn('users', 'emergency_contact_name')) {
                $table->string('emergency_contact_name', 120)->nullable()->after('preferred_language');
            }

            if (! Schema::hasColumn('users', 'emergency_contact_phone')) {
                $table->string('emergency_contact_phone', 20)->nullable()->after('emergency_contact_name');
            }

            /*
            | Which optional emails this person wants. Booking confirmations,
            | payment receipts and security notices are always sent: they are a
            | record of money moving.
            */
            if (! Schema::hasColumn('users', 'notification_preferences')) {
                $table->json('notification_preferences')->nullable()->after('emergency_contact_phone');
            }

            if (! Schema::hasColumn('users', 'deactivated_at')) {
                $table->timestamp('deactivated_at')->nullable()->after('notification_preferences');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach ([
                'date_of_birth', 'country', 'preferred_language',
                'emergency_contact_name', 'emergency_contact_phone',
                'notification_preferences', 'deactivated_at',
            ] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
