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
        Schema::table('point_wallets', function (Blueprint $table) {
            $table->timestamp('allocations_initialized_at')->nullable();
        });

        Schema::create('point_burn_policies', function (Blueprint $table) {
            $table->id();
            $table->string('scope')->unique();
            $table->unsignedSmallInteger('expiry_days')->default(180);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('point_transaction_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('point_transactions')->cascadeOnDelete();
            $table->foreignId('earned_transaction_id')->constrained('point_transactions')->cascadeOnDelete();
            $table->unsignedInteger('amount');
            $table->timestamps();
            $table->unique(['transaction_id', 'earned_transaction_id'], 'pta_transaction_earned_unique');
            $table->index('earned_transaction_id', 'pta_earned_transaction_index');
        });

        Schema::table('point_transactions', function (Blueprint $table) {
            $table->index(
                ['point_wallet_id', 'type', 'expires_at'],
                'point_txn_wallet_expiry_index'
            );
            $table->index(
                ['type', 'expires_at', 'point_wallet_id'],
                'point_txn_expiry_due_index'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('point_transactions', function (Blueprint $table) {
            $table->dropIndex('point_txn_wallet_expiry_index');
            $table->dropIndex('point_txn_expiry_due_index');
        });

        Schema::dropIfExists('point_transaction_allocations');
        Schema::dropIfExists('point_burn_policies');

        Schema::table('point_wallets', function (Blueprint $table) {
            $table->dropColumn('allocations_initialized_at');
        });
    }
};
