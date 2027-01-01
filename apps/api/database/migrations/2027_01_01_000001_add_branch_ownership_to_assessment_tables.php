<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'assessment_contexts',
            'question_banks',
            'questions',
            'exam_packages',
            'exam_sessions',
            'exam_attempts',
            'exam_session_tokens',
        ] as $tableName) {
            if (Schema::hasColumn($tableName, 'branch_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
                $table->index('branch_id', "{$tableName}_branch_id_index");
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'assessment_contexts',
            'question_banks',
            'questions',
            'exam_packages',
            'exam_sessions',
            'exam_attempts',
            'exam_session_tokens',
        ] as $tableName) {
            if (! Schema::hasColumn($tableName, 'branch_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropIndex("{$tableName}_branch_id_index");
                $table->dropConstrainedForeignId('branch_id');
            });
        }
    }
};
