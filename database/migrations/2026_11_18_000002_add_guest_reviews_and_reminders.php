<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The host's review of the guest. Same rule as the other direction: one
        // per stay, only by the host who hosted it, only once the stay has happened.
        Schema::create('guest_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('host_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained('users')->cascadeOnDelete();

            $table->unsignedTinyInteger('rating');                       // 1–5 overall
            $table->unsignedTinyInteger('cleanliness')->nullable();      // left the place tidy
            $table->unsignedTinyInteger('communication')->nullable();
            $table->unsignedTinyInteger('house_rules')->nullable();      // respected the rules
            $table->boolean('would_host_again')->nullable();
            $table->text('comment');
            $table->text('private_feedback')->nullable();                // for staff only

            $table->boolean('is_published')->default(true);
            $table->string('hidden_reason', 300)->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['guest_id', 'is_published']);
            $table->index(['host_id', 'created_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->decimal('guest_rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('guest_rating_count')->default(0);
        });

        Schema::table('bookings', function (Blueprint $table) {
            // How many nudges each side has had, so a reminder is sent once per step.
            $table->unsignedTinyInteger('review_reminders_sent')->default(0);
            $table->timestamp('last_review_reminder_at')->nullable();
            $table->unsignedTinyInteger('guest_review_reminders_sent')->default(0);
            $table->timestamp('last_guest_review_reminder_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['review_reminders_sent', 'last_review_reminder_at',
                'guest_review_reminders_sent', 'last_guest_review_reminder_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['guest_rating_avg', 'guest_rating_count']);
        });
        Schema::dropIfExists('guest_reviews');
    }
};
