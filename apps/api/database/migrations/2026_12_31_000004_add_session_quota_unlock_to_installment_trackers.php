<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollment_installment_trackers', function (Blueprint $table): void {
            $table->unsignedInteger('session_quota_unlock')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('enrollment_installment_trackers', function (Blueprint $table): void {
            $table->dropColumn('session_quota_unlock');
        });
    }
};
