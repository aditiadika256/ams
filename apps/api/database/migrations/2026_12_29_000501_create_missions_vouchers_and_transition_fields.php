<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gamification_ranks', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 50)->unique();
            $table->string('title', 100);
            $table->unsignedInteger('min_exp')->default(0);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('gamification_badges', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->string('icon', 80)->nullable();
            $table->unsignedInteger('exp_bonus')->default(0);
            $table->timestamps();
        });

        Schema::create('gamification_missions', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('category', 30)->default('daily');
            $table->unsignedInteger('target')->default(1);
            $table->unsignedInteger('exp_reward')->default(0);
            $table->unsignedInteger('point_reward')->default(0);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'category', 'expires_at'], 'gamification_missions_active_index');
        });

        Schema::create('gamification_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('current_rank_id')->nullable()->constrained('gamification_ranks')->nullOnDelete();
            $table->unsignedInteger('exp')->default(0);
            $table->unsignedInteger('study_streak')->default(0);
            $table->date('last_streak_date')->nullable();
            $table->timestamps();
        });

        Schema::create('gamification_mission_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mission_id')->constrained('gamification_missions')->cascadeOnDelete();
            $table->unsignedInteger('progress')->default(0);
            $table->timestampTz('claimed_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'mission_id']);
        });

        Schema::create('gamification_badge_unlocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('badge_id')->constrained('gamification_badges')->cascadeOnDelete();
            $table->timestampTz('unlocked_at');
            $table->timestamps();
            $table->unique(['user_id', 'badge_id']);
        });

        Schema::create('gamification_streak_checkins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('checkin_date');
            $table->unsignedInteger('bonus_exp')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'checkin_date']);
        });

        Schema::create('checkout_vouchers', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 100)->unique();
            $table->string('scope', 20)->default('all');
            $table->string('discount_type', 20);
            $table->decimal('discount_value', 12, 2);
            $table->decimal('minimum_subtotal', 12, 2)->default(0);
            $table->decimal('maximum_discount', 12, 2)->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['is_active', 'scope', 'expires_at'], 'checkout_vouchers_active_index');
        });

        Schema::table('store_orders', function (Blueprint $table): void {
            $table->timestampTz('cancelled_at')->nullable()->after('tracking_number');
            $table->text('cancel_reason')->nullable()->after('cancelled_at');
            $table->timestampTz('confirmed_at')->nullable()->after('cancel_reason');
            $table->timestampTz('received_at')->nullable()->after('confirmed_at');
            $table->timestampTz('refunded_at')->nullable()->after('received_at');
            $table->text('refund_reason')->nullable()->after('refunded_at');
        });
    }

    public function down(): void
    {
        Schema::table('store_orders', function (Blueprint $table): void {
            $table->dropColumn([
                'cancelled_at',
                'cancel_reason',
                'confirmed_at',
                'received_at',
                'refunded_at',
                'refund_reason',
            ]);
        });

        Schema::dropIfExists('checkout_vouchers');
        Schema::dropIfExists('gamification_streak_checkins');
        Schema::dropIfExists('gamification_badge_unlocks');
        Schema::dropIfExists('gamification_mission_progress');
        Schema::dropIfExists('gamification_profiles');
        Schema::dropIfExists('gamification_missions');
        Schema::dropIfExists('gamification_badges');
        Schema::dropIfExists('gamification_ranks');
    }
};
