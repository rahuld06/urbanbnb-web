<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the multi-step host onboarding form records about the applicant:
 * their relationship to the property, where they live, and the signed
 * agreement (typed name, time, IP and the version of the terms they saw).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('host_profiles', function (Blueprint $table) {
            $table->string('host_relationship', 20)->nullable()->after('bio');   // owner | manager | cohost
            $table->string('residence_city', 100)->nullable()->after('host_relationship');
            $table->string('residence_state', 100)->nullable()->after('residence_city');
            $table->string('agreement_name', 120)->nullable();
            $table->timestamp('agreement_accepted_at')->nullable();
            $table->string('agreement_ip', 45)->nullable();
            $table->string('agreement_version', 20)->nullable();
            $table->json('onboarding')->nullable();   // property type, maps link, bank name: kept for the reviewer
        });
    }

    public function down(): void
    {
        Schema::table('host_profiles', function (Blueprint $table) {
            $table->dropColumn(['host_relationship', 'residence_city', 'residence_state', 'agreement_name',
                'agreement_accepted_at', 'agreement_ip', 'agreement_version', 'onboarding']);
        });
    }
};
