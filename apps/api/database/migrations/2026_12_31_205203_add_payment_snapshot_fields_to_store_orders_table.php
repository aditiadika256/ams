<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('store_orders', function (Blueprint $table): void {
            $table->foreignId('payment_account_id')->nullable()->constrained()->nullOnDelete();
            $table->json('payment_account_snapshot')->nullable();
            $table->string('payment_status', 20)->nullable()->index();
            $table->foreignId('cash_received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('cash_received_at')->nullable();
            $table->foreignId('cash_received_branch_id')->nullable()->constrained('branches')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_account_id');
            $table->dropColumn(['payment_account_snapshot', 'payment_status', 'cash_received_at']);
            $table->dropConstrainedForeignId('cash_received_by');
            $table->dropConstrainedForeignId('cash_received_branch_id');
        });
    }
};
