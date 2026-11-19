<?php

declare(strict_types=1);

use App\Enums\AdminRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Only meaningful when role = admin.
            $table->enum('admin_role', array_column(AdminRole::cases(), 'value'))->nullable()->after('role');
            $table->timestamp('suspended_at')->nullable()->after('is_active');
            $table->string('suspension_reason', 500)->nullable()->after('suspended_at');
            $table->foreignId('suspended_by')->nullable()->after('suspension_reason')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suspended_by');
            $table->dropColumn(['admin_role', 'suspended_at', 'suspension_reason']);
        });
    }
};
