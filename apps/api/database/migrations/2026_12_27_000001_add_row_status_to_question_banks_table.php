<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_banks', function (Blueprint $table): void {
            $table->smallInteger('row_status')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('question_banks', function (Blueprint $table): void {
            $table->dropColumn('row_status');
        });
    }
};
