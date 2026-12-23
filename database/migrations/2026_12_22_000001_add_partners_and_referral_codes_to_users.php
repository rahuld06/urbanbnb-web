<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Freelancer partners (role=partner) and referral codes.
 *
 * Guests keep the existing role value 'customer'. users.role is an ENUM on
 * MySQL, so 'partner' is added to it; on SQLite the create migration already
 * builds the list from the UserRole enum.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement("ALTER TABLE users MODIFY role ENUM('customer','host','admin','partner') NOT NULL DEFAULT 'customer'");
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('referral_code', 16)->nullable()->unique();
            $table->foreignId('referred_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('partner_status', ['pending', 'approved', 'suspended'])->nullable()->index();
            $table->string('service_area', 120)->nullable();
        });

        // What we need to pay a partner. Hosts keep theirs on host_profiles.
        Schema::create('partner_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('pan_encrypted')->nullable();
            $table->string('pan_last4', 4)->nullable();
            $table->enum('payout_method', ['bank_account', 'vpa'])->nullable();
            $table->string('account_holder', 120)->nullable();
            $table->string('bank_ifsc', 11)->nullable();
            $table->string('bank_account_last4', 4)->nullable();
            $table->text('bank_account_number_encrypted')->nullable();
            $table->string('vpa_masked')->nullable();
            $table->text('vpa_encrypted')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_profiles');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('referred_by_user_id');
            $table->dropUnique(['referral_code']);
            $table->dropIndex(['partner_status']);
            $table->dropColumn(['referral_code', 'partner_status', 'service_area']);
        });

        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::table('users')->where('role', 'partner')->update(['role' => 'customer']);
            DB::statement("ALTER TABLE users MODIFY role ENUM('customer','host','admin') NOT NULL DEFAULT 'customer'");
        }
    }
};
