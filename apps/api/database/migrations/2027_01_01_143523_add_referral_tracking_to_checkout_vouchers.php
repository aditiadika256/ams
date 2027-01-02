<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('checkout_vouchers', function (Blueprint $table) {
            $table->unsignedInteger('reserved_count')->default(0);
            $table->foreignId('referral_mentor_id')->nullable()->constrained('mentors')->restrictOnDelete();
            $table->decimal('commission_rate', 5, 2)->nullable();
        });

        Schema::create('checkout_voucher_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('checkout_voucher_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignId('store_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('referral_mentor_id')->nullable()->constrained('mentors')->restrictOnDelete();
            $table->string('code_snapshot', 100);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->decimal('commission_rate', 5, 2)->nullable();
            $table->string('status', 20)->default('reserved');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->timestamps();
            $table->index(['checkout_voucher_id', 'status'], 'voucher_redemptions_voucher_status_index');
            $table->unique(['store_order_id', 'checkout_voucher_id'], 'voucher_redemptions_store_order_unique');
        });

        Schema::create('program_referral_commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('voucher_redemption_id')->constrained('checkout_voucher_redemptions')->restrictOnDelete();
            $table->foreignId('mentor_id')->constrained('mentors')->restrictOnDelete();
            $table->string('payment_key', 100)->unique();
            $table->string('payment_type', 30);
            $table->string('payment_reference', 100);
            $table->decimal('received_amount', 12, 2);
            $table->decimal('commission_rate', 5, 2);
            $table->decimal('commission_amount', 12, 2);
            $table->string('status', 20)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at'], 'program_commissions_status_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_referral_commissions');
        Schema::dropIfExists('checkout_voucher_redemptions');

        Schema::table('checkout_vouchers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('referral_mentor_id');
            $table->dropColumn(['reserved_count', 'commission_rate']);
        });
    }
};
