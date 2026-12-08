<?php

declare(strict_types=1);

use App\Enums\VerificationDocumentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Host KYC dossier. Additive only: new nullable columns and new enum values.
 *
 * verification_documents.type   + bank_proof (cancelled cheque or passbook page)
 * verification_documents.side   front | back; null on older rows, read as front
 * host_profiles.property_*      the property's address, landmark and GPS position
 * host_profiles.id_number_encrypted   full ID number for voter ID, licence, passport (never Aadhaar)
 * host_profiles.bank_account_type     savings | current
 */
return new class extends Migration
{
    public function up(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $values = implode("','", array_column(VerificationDocumentType::cases(), 'value'));
            DB::statement("ALTER TABLE verification_documents MODIFY type ENUM('{$values}') NOT NULL");
        }

        Schema::table('verification_documents', function (Blueprint $table) {
            $table->string('side', 5)->nullable()->after('type');
        });

        Schema::table('host_profiles', function (Blueprint $table) {
            $table->string('property_address_line1', 160)->nullable();
            $table->string('property_locality', 160)->nullable();
            $table->string('property_city', 80)->nullable();
            $table->string('property_state', 80)->nullable();
            $table->string('property_pincode', 6)->nullable();
            $table->string('property_landmark', 160)->nullable();
            $table->decimal('property_latitude', 10, 7)->nullable();
            $table->decimal('property_longitude', 10, 7)->nullable();
            $table->unsignedInteger('property_location_accuracy_m')->nullable();
            $table->string('property_location_source', 10)->nullable();   // gps | pin
            $table->timestamp('property_location_captured_at')->nullable();
            $table->text('id_number_encrypted')->nullable();
            $table->string('bank_account_type', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('host_profiles', function (Blueprint $table) {
            $table->dropColumn([
                'property_address_line1', 'property_locality', 'property_city', 'property_state', 'property_pincode',
                'property_landmark', 'property_latitude', 'property_longitude', 'property_location_accuracy_m',
                'property_location_source', 'property_location_captured_at', 'id_number_encrypted', 'bank_account_type',
            ]);
        });

        Schema::table('verification_documents', function (Blueprint $table) {
            $table->dropColumn('side');
        });
    }
};
