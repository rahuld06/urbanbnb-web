<?php

declare(strict_types=1);

use App\Enums\VerificationDocumentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Host tax and legal details, collected from every host (app and website),
 * not only those who used the long web onboarding form.
 *
 * verification_documents.type        + selfie (live photo, compared with the photo ID)
 * host_profiles.residence_address    home address line, for invoices and TDS
 * host_profiles.residence_pincode
 * host_profiles.id_document_type     aadhaar | passport | voter_id | driving_licence
 * host_profiles.id_number_last4      last 4 characters only; never the full Aadhaar number
 * verification_documents.latitude/longitude/location_accuracy_m/captured_at
 *                                    where and when a live photo was taken (GPS from the phone)
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $values = implode("','", array_column(VerificationDocumentType::cases(), 'value'));
            DB::statement("ALTER TABLE verification_documents MODIFY type ENUM('{$values}') NOT NULL");
        }

        Schema::table('host_profiles', function (Blueprint $table) {
            $table->string('residence_address', 255)->nullable()->after('residence_state');
            $table->string('residence_pincode', 6)->nullable()->after('residence_address');
            $table->string('id_document_type', 20)->nullable();
            $table->string('id_number_last4', 4)->nullable();
        });

        Schema::table('verification_documents', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('location_accuracy_m')->nullable();
            $table->timestamp('captured_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('verification_documents', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'location_accuracy_m', 'captured_at']);
        });
        Schema::table('host_profiles', function (Blueprint $table) {
            $table->dropColumn(['residence_address', 'residence_pincode', 'id_document_type', 'id_number_last4']);
        });
    }
};
