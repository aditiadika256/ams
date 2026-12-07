<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_session_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->string('session_mode', 30)->default('offline_onsite'); // online_live, offline_onsite, hybrid
            $table->unsignedInteger('duration_minutes')->default(60);
            $table->unsignedInteger('total_meetings')->default(4);
            $table->decimal('min_attendance_percentage', 5, 2)->default(80.00);
            $table->unsignedInteger('reschedule_deadline_hours')->default(24);
            $table->unsignedInteger('max_reschedule_count')->default(1);
            $table->boolean('allow_dynamic_qr')->default(true);
            $table->boolean('allow_pin_checkin')->default(true);
            $table->smallInteger('row_status')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['row_status', 'created_at'], 'idx_program_session_def_status');
            $table->index('created_by', 'idx_program_session_def_creator');
            $table->index('updated_by', 'idx_program_session_def_editor');
        });

        Schema::create('scheduled_class_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('session_definition_id')->nullable()->constrained('program_session_definitions')->nullOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->cascadeOnDelete();
            $table->unsignedBigInteger('batch_id')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('physical_room_id')->nullable()->constrained('physical_rooms')->nullOnDelete();
            $table->foreignId('mentor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('mentor_schedule_id')->nullable()->constrained('mentor_schedules')->nullOnDelete();
            $table->string('title', 255);
            $table->unsignedInteger('meeting_number')->default(1);
            $table->timestampTz('scheduled_start');
            $table->timestampTz('scheduled_end');
            $table->timestampTz('actual_started_at')->nullable();
            $table->timestampTz('actual_ended_at')->nullable();
            $table->string('status', 30)->default('scheduled'); // scheduled, in_progress, completed, cancelled, rescheduled
            $table->string('session_token', 64)->nullable();
            $table->string('checkin_pin', 6)->nullable();
            $table->text('qr_payload')->nullable();
            $table->string('virtual_meeting_url', 500)->nullable();
            $table->string('documentation_photo_url', 500)->nullable();
            $table->text('mentor_notes')->nullable();
            $table->smallInteger('row_status')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['program_id', 'branch_id', 'status'], 'idx_class_sessions_program_branch');
            $table->index(['mentor_id', 'scheduled_start'], 'idx_class_sessions_mentor_time');
            $table->index(['row_status', 'created_at'], 'idx_class_sessions_status');
            $table->index('created_by', 'idx_class_sessions_creator');
            $table->index('updated_by', 'idx_class_sessions_editor');
        });

        Schema::create('session_attendance_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheduled_class_session_id')->constrained('scheduled_class_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('enrollment_id')->nullable();
            $table->string('attendance_status', 30)->default('absent'); // present, sick, permitted, absent, rescheduled
            $table->string('checkin_method', 30)->nullable(); // qr_scan, pin_input, manual_mentor, admin_override
            $table->timestampTz('checkin_at')->nullable();
            $table->text('override_reason')->nullable();
            $table->boolean('is_rescheduled')->default(false);
            $table->unsignedInteger('reschedule_count')->default(0);
            $table->timestampTz('reschedule_requested_at')->nullable();
            $table->text('reschedule_reason')->nullable();
            $table->unsignedTinyInteger('feedback_rating')->nullable(); // 1-10 Likert
            $table->json('feedback_criteria')->nullable(); // discipline, delivery, mastery, communication
            $table->text('feedback_notes')->nullable();
            $table->text('mentor_evaluation_notes')->nullable();
            $table->smallInteger('row_status')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['scheduled_class_session_id', 'student_id'], 'uq_session_student_attendance');
            $table->index(['student_id', 'attendance_status'], 'idx_attendance_records_student');
            $table->index(['row_status', 'created_at'], 'idx_attendance_records_status');
            $table->index('created_by', 'idx_attendance_records_creator');
            $table->index('updated_by', 'idx_attendance_records_editor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_attendance_records');
        Schema::dropIfExists('scheduled_class_sessions');
        Schema::dropIfExists('program_session_definitions');
    }
};
