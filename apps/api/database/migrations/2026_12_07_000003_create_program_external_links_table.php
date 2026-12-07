<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_external_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->nullable()->constrained('programs')->cascadeOnDelete();
            $table->unsignedBigInteger('program_section_id')->nullable();
            $table->string('title', 255);
            $table->text('target_url');
            $table->text('description')->nullable();
            $table->boolean('is_open_new_tab')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_locked_by_installment')->default(false);
            $table->smallInteger('row_status')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['program_id', 'program_section_id', 'row_status'], 'idx_external_links_program');
            $table->index(['row_status', 'created_at'], 'idx_external_links_status');
            $table->index('created_by', 'idx_external_links_creator');
            $table->index('updated_by', 'idx_external_links_editor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_external_links');
    }
};
