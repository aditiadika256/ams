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
        if (Schema::hasTable('program_accesses')
            && ! Schema::hasColumn('program_accesses', 'suspended_by_user_status')) {
            Schema::table('program_accesses', function (Blueprint $table) {
                $table->boolean('suspended_by_user_status')->default(false);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Preserve access restoration markers on application rollback.
    }
};
