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
        Schema::table('questions', function (Blueprint $table): void {
            if (! Schema::hasColumn('questions', 'review_notes')) {
                $table->text('review_notes')->nullable()->after('status');
            }
            if (! Schema::hasColumn('questions', 'reviewed_by')) {
                $table->foreignId('reviewed_by')->nullable()->after('review_notes')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('questions', 'reviewed_at')) {
                $table->timestampTz('reviewed_at')->nullable()->after('reviewed_by');
            }
            if (! Schema::hasColumn('questions', 'points_rewarded')) {
                $table->integer('points_rewarded')->default(0)->after('reviewed_at');
            }
            if (! Schema::hasColumn('questions', 'points_awarded_at')) {
                $table->timestampTz('points_awarded_at')->nullable()->after('points_rewarded');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('questions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['review_notes', 'reviewed_at', 'points_rewarded', 'points_awarded_at']);
        });
    }
};
