<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_packages', function (Blueprint $table): void {
            $table->decimal('passing_grade', 5, 2)->default(60)->after('duration_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('exam_packages', function (Blueprint $table): void {
            $table->dropColumn('passing_grade');
        });
    }
};
