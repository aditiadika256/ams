<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspace_booking_requests', function (Blueprint $table): void {
            $table->string('source_flow', 30)->nullable();
            $table->foreignId('program_access_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('available_time_id')->nullable()->constrained('mentor_schedules')->nullOnDelete();
            $table->date('requested_date')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('mode', 20)->nullable();
            $table->string('location')->nullable();
            $table->string('topic')->nullable();
            $table->decimal('student_offered_fee', 12, 2)->nullable();
            $table->decimal('admin_approved_student_fee', 12, 2)->nullable();
            $table->decimal('mentor_fee', 12, 2)->nullable();
            $table->decimal('platform_margin', 12, 2)->nullable();
            $table->foreignId('wallet_hold_id')->nullable()->constrained('wallet_holds')->nullOnDelete();
            $table->text('student_note')->nullable();
            $table->foreignId('admin_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('mentor_responded_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['program_access_id', 'status'], 'workspace_booking_access_status_index');
            $table->index(['available_time_id', 'status'], 'workspace_booking_slot_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('workspace_booking_requests', function (Blueprint $table): void {
            $table->dropIndex('workspace_booking_access_status_index');
            $table->dropIndex('workspace_booking_slot_status_index');
            $table->dropConstrainedForeignId('program_access_id');
            $table->dropConstrainedForeignId('available_time_id');
            $table->dropConstrainedForeignId('wallet_hold_id');
            $table->dropConstrainedForeignId('admin_reviewed_by');
            $table->dropConstrainedForeignId('completed_by');
            $table->dropColumn([
                'source_flow',
                'requested_date',
                'start_time',
                'end_time',
                'mode',
                'location',
                'topic',
                'student_offered_fee',
                'admin_approved_student_fee',
                'mentor_fee',
                'platform_margin',
                'student_note',
                'mentor_responded_at',
                'completed_at',
            ]);
        });
    }
};
