<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            // The two sub-scores the spec lists that were missing
            $table->unsignedTinyInteger('check_in')->nullable()->after('accuracy');
            $table->unsignedTinyInteger('communication')->nullable()->after('check_in');

            /*
            | Seen by the host and by staff, never published. It is where a guest
            | says the thing they will not say in public, which is usually the
            | thing the host most needs to hear.
            */
            $table->text('private_feedback')->nullable()->after('comment');
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropColumn(['check_in', 'communication', 'private_feedback']);
        });
    }
};
