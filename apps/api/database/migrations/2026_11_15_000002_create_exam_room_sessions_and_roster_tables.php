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
        // 1. exam_room_sessions
        if (! Schema::hasTable('exam_room_sessions')) {
            Schema::create('exam_room_sessions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('exam_package_id')->constrained('exam_packages')->cascadeOnDelete();
                $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
                $table->foreignId('batch_id')->nullable()->constrained('program_batches')->nullOnDelete();
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->foreignId('physical_room_id')->nullable()->constrained('physical_rooms')->nullOnDelete();
                $table->string('title', 255);
                $table->string('delivery_type', 50)->default('online'); // online, offline_branch, hybrid
                $table->date('session_date');
                $table->time('start_time');
                $table->time('end_time');
                $table->integer('duration_minutes');
                $table->integer('max_capacity')->default(50);
                $table->integer('current_participants_count')->default(0);
                $table->string('session_token', 10)->nullable();
                $table->timestampTz('token_generated_at')->nullable();
                $table->string('status', 30)->default('scheduled'); // scheduled, in_progress, completed, cancelled
                $table->boolean('allow_late_entry')->default(true);
                $table->integer('late_entry_limit_minutes')->default(15);
                $table->smallInteger('row_status')->default(1);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampsTz();

                $table->index(['branch_id', 'session_date']);
                $table->index(['status', 'session_date']);
                $table->index('created_by');
                $table->index('updated_by');
                $table->index(['row_status', 'created_at']);
            });
        }

        // 2. session_proctor_assignments
        if (! Schema::hasTable('session_proctor_assignments')) {
            Schema::create('session_proctor_assignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('exam_room_session_id')->constrained('exam_room_sessions')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('role', 50)->default('chief_proctor'); // chief_proctor, assistant_proctor, technical_support
                $table->text('assigned_notes')->nullable();
                $table->smallInteger('row_status')->default(1);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampsTz();

                $table->unique(['exam_room_session_id', 'user_id']);
                $table->index('created_by');
                $table->index('updated_by');
            });
        }

        // 3. exam_room_participants
        if (! Schema::hasTable('exam_room_participants')) {
            Schema::create('exam_room_participants', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('exam_room_session_id')->constrained('exam_room_sessions')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('program_access_id')->nullable()->constrained('program_accesses')->nullOnDelete();
                $table->string('seat_number', 20)->nullable();
                $table->string('attendance_status', 30)->default('registered'); // registered, checked_in, in_progress, completed, absent, disqualified
                $table->timestampTz('checked_in_at')->nullable();
                $table->smallInteger('row_status')->default(1);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampsTz();

                $table->unique(['exam_room_session_id', 'user_id']);
                $table->index(['attendance_status', 'exam_room_session_id']);
                $table->index('created_by');
                $table->index('updated_by');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exam_room_participants');
        Schema::dropIfExists('session_proctor_assignments');
        Schema::dropIfExists('exam_room_sessions');
    }
};
