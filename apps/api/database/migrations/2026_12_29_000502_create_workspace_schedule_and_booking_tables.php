<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspace_schedule_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('week_start')->nullable();
            $table->json('hidden_program_ids')->nullable();
            $table->json('program_colors')->nullable();
            $table->timestamps();
        });

        Schema::create('workspace_schedule_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('items')->nullable();
            $table->timestamps();
        });

        Schema::create('workspace_schedule_quotas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('total')->default(4);
            $table->unsignedInteger('used')->default(0);
            $table->timestamps();
        });

        Schema::create('workspace_booking_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mentor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 150);
            $table->text('notes')->nullable();
            $table->string('status', 30)->default('pending');
            $table->text('mentor_note')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestampTz('scheduled_start')->nullable();
            $table->timestampTz('scheduled_end')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at'], 'workspace_booking_user_status_index');
            $table->index(['mentor_id', 'status', 'created_at'], 'workspace_booking_mentor_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_booking_requests');
        Schema::dropIfExists('workspace_schedule_quotas');
        Schema::dropIfExists('workspace_schedule_notes');
        Schema::dropIfExists('workspace_schedule_preferences');
    }
};
