<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_speeds', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('route', 190);
            $table->unsignedInteger('band_ms');
            $table->unsignedInteger('hits');
            $table->unique(['day', 'route', 'band_ms']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_speeds');
    }
};
