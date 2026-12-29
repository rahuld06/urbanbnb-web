<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Admins can now change the cancellation policies, so each booking keeps the terms it was made under. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->json('cancellation_terms')->nullable()->after('cancellation_policy');
        });

        foreach ((array) config('cancellation.policies') as $key => $terms) {
            DB::table('bookings')->where('cancellation_policy', $key)->update(['cancellation_terms' => json_encode($terms)]);
        }
    }

    public function down(): void
    {
        Schema::table('bookings', fn (Blueprint $table) => $table->dropColumn('cancellation_terms'));
    }
};
