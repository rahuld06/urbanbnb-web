<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Editable content pages (policies, explainers) with the footer built from them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title', 160);
            $table->string('excerpt', 300)->nullable();
            $table->longText('body');
            $table->enum('footer_group', ['support', 'hosting', 'company', 'legal', 'none'])->default('support');
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('is_published')->default(true);
            // Shows a visible "not reviewed by a lawyer yet" banner on the page.
            $table->boolean('needs_legal_review')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_published', 'footer_group', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pages');
    }
};
