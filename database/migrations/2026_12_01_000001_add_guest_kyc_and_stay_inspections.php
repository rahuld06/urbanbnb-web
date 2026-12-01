<?php

declare(strict_types=1);

use App\Enums\VerificationDocumentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Guest KYC, WhatsApp opt-in, and check-in / check-out records.
 *
 * verification_documents.type   + aadhaar, driving_licence, passport (guest ID)
 * users.whatsapp_opt_in_at      when the person asked for booking updates on WhatsApp
 * bookings.checked_out_at       when the host confirmed the check-out
 * stay_inspections              the guest's room check at check-in and the host's
 *                               inspection at check-out (checklist, notes, photos)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $values = implode("','", array_column(VerificationDocumentType::cases(), 'value'));
            DB::statement("ALTER TABLE verification_documents MODIFY type ENUM('{$values}') NOT NULL");
        }

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('whatsapp_opt_in_at')->nullable();
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->timestamp('checked_out_at')->nullable();
        });

        Schema::create('stay_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                                 // check_in | check_out
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('checklist');                                  // [{key, label, ok}]
            $table->boolean('all_ok');
            $table->text('notes')->nullable();
            $table->json('photos')->nullable();                         // private-disk paths
            $table->timestamps();

            $table->unique(['booking_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stay_inspections');
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('checked_out_at');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('whatsapp_opt_in_at');
        });
    }
};
