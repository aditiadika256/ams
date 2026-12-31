<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_wallets', function (Blueprint $table): void {
            $table->id();
            $table->string('account_key', 40)->unique();
            $table->decimal('balance', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('platform_wallet_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_wallet_id')->constrained()->restrictOnDelete();
            $table->string('type', 10);
            $table->decimal('amount', 12, 2);
            $table->decimal('balance_after', 12, 2);
            $table->string('reference_type')->nullable();
            $table->string('reference_id')->nullable();
            $table->string('description');
            $table->timestamps();
            $table->unique(['reference_type', 'reference_id'], 'platform_wallet_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_wallet_transactions');
        Schema::dropIfExists('platform_wallets');
    }
};
