<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_forum_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->text('whatsapp_group_link')->nullable();
            $table->string('status', 30)->default('pending_link');
            $table->smallInteger('row_status')->default(1);
            $table->foreignId('created_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['program_id', 'row_status']);
            $table->index(['student_id', 'row_status']);
            $table->index(['status', 'row_status']);
            $table->index(['row_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_forum_links');
    }
};
