<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('participant_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_batch_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('max_group_size');
            $table->smallInteger('row_status')->default(1)->index();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['row_status', 'created_at']);
        });

        Schema::create('cohort_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_rule_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->foreignId('leader_program_access_id')->nullable()->index()->constrained('program_accesses')->restrictOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->smallInteger('row_status')->default(1)->index();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['participant_rule_id', 'name']);
            $table->index(['participant_rule_id', 'sort_order']);
            $table->index(['row_status', 'created_at']);
        });

        Schema::create('cohort_group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cohort_group_id')->constrained()->restrictOnDelete();
            $table->foreignId('program_access_id')->unique()->constrained()->restrictOnDelete();
            $table->smallInteger('row_status')->default(1)->index();
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['cohort_group_id', 'created_at']);
            $table->index(['row_status', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE participant_rules ADD CONSTRAINT participant_rules_group_size_positive CHECK (max_group_size > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cohort_group_members');
        Schema::dropIfExists('cohort_groups');
        Schema::dropIfExists('participant_rules');
    }
};
