<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One thread per booking. Conversations exist because a stay exists,
        // which is what keeps enquiry-stage scams off the platform.
        Schema::create('message_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guest_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('host_id')->constrained('users')->cascadeOnDelete();

            $table->timestamp('last_message_at')->nullable();
            $table->unsignedInteger('guest_unread')->default(0);
            $table->unsignedInteger('host_unread')->default(0);

            // Closed when the stay is long over; admins can still read it.
            $table->boolean('is_closed')->default(false);
            $table->timestamps();

            $table->index(['guest_id', 'last_message_at']);
            $table->index(['host_id', 'last_message_at']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_thread_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');

            // Written by the platform rather than a person: "Booking confirmed".
            $table->boolean('is_system')->default(false);

            /*
            | Set when a message looks like an attempt to move the conversation
            | or the payment off the platform. Not blocked: flagged, so a human
            | decides. Blocking outright produces false positives on sentences
            | like "my flight number is 6E 231".
            */
            $table->json('flags')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['message_thread_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('message_threads');
    }
};
