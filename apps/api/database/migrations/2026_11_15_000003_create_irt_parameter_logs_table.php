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
        if (! Schema::hasTable('irt_parameter_logs')) {
            Schema::create('irt_parameter_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('exam_package_id')->constrained('exam_packages')->cascadeOnDelete();
                $table->foreignId('question_id')->constrained('questions')->cascadeOnDelete();
                $table->string('calculation_batch_id', 64);
                $table->decimal('difficulty_b', 6, 3)->nullable();
                $table->decimal('discrimination_a', 6, 3)->nullable();
                $table->decimal('pseudo_guessing_c', 6, 3)->nullable();
                $table->json('distractor_efficiency')->nullable();
                $table->string('fit_status', 30)->default('fit'); // fit, unfit, dropped
                $table->string('drop_policy', 30)->nullable(); // exclude, bonus_credit
                $table->integer('affected_attempts_count')->default(0);
                $table->text('notes')->nullable();
                $table->smallInteger('row_status')->default(1);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampsTz();

                $table->index(['exam_package_id', 'calculation_batch_id']);
                $table->index('question_id');
                $table->index('created_by');
                $table->index('updated_by');
                $table->index(['row_status', 'created_at']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('irt_parameter_logs');
    }
};
