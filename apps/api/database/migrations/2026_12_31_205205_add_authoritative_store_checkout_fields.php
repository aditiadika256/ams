<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_orders', function (Blueprint $table): void {
            $table->string('shipping_method', 40)->default('regular');
            $table->decimal('subtotal_cash', 12, 2)->default(0);
            $table->decimal('shipping_cost', 12, 2)->default(0);
            $table->decimal('discount_cash', 12, 2)->default(0);
            $table->decimal('shipping_discount_cash', 12, 2)->default(0);
            $table->string('promo_code', 100)->nullable();
            $table->string('shipping_voucher_code', 100)->nullable();
            $table->string('payment_provider', 30)->nullable();
            $table->string('payment_channel', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $table): void {
            $table->dropColumn([
                'shipping_method',
                'subtotal_cash',
                'shipping_cost',
                'discount_cash',
                'shipping_discount_cash',
                'promo_code',
                'shipping_voucher_code',
                'payment_provider',
                'payment_channel',
            ]);
        });
    }
};
