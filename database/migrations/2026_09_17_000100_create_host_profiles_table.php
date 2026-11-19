<?php

declare(strict_types=1);

use App\Enums\HostStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('host_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('status', array_column(HostStatus::cases(), 'value'))
                ->default(HostStatus::PendingReview->value)
                ->index();
            $table->string('display_name');
            $table->text('bio')->nullable();

            // "Host Credential Health" panel
            $table->string('gstin', 15)->nullable()->unique();
            $table->boolean('is_gstin_verified')->default(false);
            $table->boolean('is_property_docs_verified')->default(false); // deeds / NOC
            $table->boolean('is_bank_mandate_verified')->default(false);  // payout destination verified

            // ── Payout destination (RazorpayX) ───────────────────────────────
            // The full account number is sent to RazorpayX once and never stored here.
            $table->enum('payout_method', ['bank_account', 'vpa'])->nullable();
            $table->string('bank_account_holder', 120)->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->string('bank_ifsc', 11)->nullable();
            $table->string('bank_account_last4', 4)->nullable();
            $table->string('vpa_masked', 60)->nullable();
            $table->string('razorpayx_contact_id')->nullable()->unique();      // cont_…
            $table->string('razorpayx_fund_account_id')->nullable()->unique(); // fa_…
            $table->string('bank_validation_id')->nullable();                  // fav_… (penny drop)
            $table->string('bank_registered_name')->nullable();                // name returned by the bank
            $table->timestamp('bank_validated_at')->nullable();
            // Fraud control: payouts pause for a cooldown after destination changes.
            $table->timestamp('payout_destination_changed_at')->nullable();

            // ── Razorpay Route (alternative driver) ──────────────────────────
            $table->string('razorpay_linked_account_id')->nullable()->unique(); // acc_…
            $table->boolean('razorpay_route_active')->default(false);

            // ── Stripe Connect (alternative driver) ──────────────────────────
            $table->string('stripe_account_id')->nullable()->unique();
            $table->boolean('stripe_details_submitted')->default(false);
            $table->boolean('stripe_charges_enabled')->default(false);
            $table->boolean('stripe_payouts_enabled')->default(false);

            $table->decimal('trust_score', 5, 2)->default(0);
            $table->unsignedTinyInteger('superhost_tier')->nullable();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('host_profiles');
    }
};
