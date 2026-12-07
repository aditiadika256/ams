<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mentor_schedules', function (Blueprint $table) {
            if (! Schema::hasColumn('mentor_schedules', 'branch_id')) {
                $table->foreignId('branch_id')->nullable()->after('mentor_id')->constrained('branches')->nullOnDelete();
            }
            if (! Schema::hasColumn('mentor_schedules', 'physical_room_id')) {
                $table->foreignId('physical_room_id')->nullable()->after('branch_id')->constrained('physical_rooms')->nullOnDelete();
            }
            if (! Schema::hasColumn('mentor_schedules', 'learning_topic')) {
                $table->string('learning_topic', 150)->nullable()->after('subject');
            }
            if (! Schema::hasColumn('mentor_schedules', 'slot_status')) {
                $table->string('slot_status', 30)->default('available')->after('status');
            }
            if (! Schema::hasColumn('mentor_schedules', 'duration_minutes')) {
                $table->unsignedInteger('duration_minutes')->default(60)->after('end_time');
            }
            if (! Schema::hasColumn('mentor_schedules', 'row_status')) {
                $table->smallInteger('row_status')->default(1)->after('is_active');
            }
            if (! Schema::hasColumn('mentor_schedules', 'created_by')) {
                $table->foreignId('created_by')->nullable()->after('row_status')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('mentor_schedules', 'updated_by')) {
                $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            }

            $table->index(['mentor_id', 'slot_status', 'start_time'], 'idx_mentor_schedules_slot_window');
            $table->index(['branch_id', 'slot_status'], 'idx_mentor_schedules_branch_slot');
            $table->index(['row_status', 'created_at'], 'idx_mentor_schedules_status_created');
            $table->index('created_by', 'idx_mentor_schedules_creator');
            $table->index('updated_by', 'idx_mentor_schedules_editor');
        });
    }

    public function down(): void
    {
        Schema::table('mentor_schedules', function (Blueprint $table) {
            $table->dropIndex('idx_mentor_schedules_slot_window');
            $table->dropIndex('idx_mentor_schedules_branch_slot');
            $table->dropIndex('idx_mentor_schedules_status_created');
            $table->dropIndex('idx_mentor_schedules_creator');
            $table->dropIndex('idx_mentor_schedules_editor');

            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('physical_room_id');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['learning_topic', 'slot_status', 'duration_minutes', 'row_status']);
        });
    }
};
