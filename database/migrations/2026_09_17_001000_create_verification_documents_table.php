<?php

declare(strict_types=1);

use App\Enums\VerificationDocumentType;
use App\Enums\VerificationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('verification_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('type', array_column(VerificationDocumentType::cases(), 'value'));
            // Stored on the private disk. Never served from /storage.
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedInteger('size_bytes');
            $table->enum('status', array_column(VerificationStatus::cases(), 'value'))
                ->default(VerificationStatus::Pending->value);
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'type']);
        });

        /** Who changed which verification flag, when, and why. Append-only in practice. */
        Schema::create('verification_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();     // the host
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete(); // the admin
            $table->foreignId('verification_document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 50);          // document_approved, document_rejected, flag_set…
            $table->string('field', 60)->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['user_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_audits');
        Schema::dropIfExists('verification_documents');
    }
};
