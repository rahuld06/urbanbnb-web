<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            // One review per stay. The unique key is the whole anti-spam design:
            // you cannot review a place you did not pay to sleep in.
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('host_id')->constrained('users')->cascadeOnDelete();

            $table->unsignedTinyInteger('rating');          // 1–5 overall
            $table->unsignedTinyInteger('cleanliness')->nullable();
            $table->unsignedTinyInteger('accuracy')->nullable();
            $table->unsignedTinyInteger('location')->nullable();
            $table->unsignedTinyInteger('value')->nullable();
            $table->text('comment');

            $table->text('host_reply')->nullable();
            $table->timestamp('host_replied_at')->nullable();

            // Admins can hide a review without destroying the evidence.
            $table->boolean('is_published')->default(true);
            $table->string('hidden_reason', 300)->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['listing_id', 'is_published', 'created_at']);
            $table->index(['host_id', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
