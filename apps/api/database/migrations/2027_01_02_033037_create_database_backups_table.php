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
        Schema::create('database_backups', function (Blueprint $table) {
            $table->id();
            $table->string('type', 30)->default('manual');
            $table->string('status', 30)->default('pending');
            $table->string('storage_disk', 100);
            $table->string('object_key')->unique();
            $table->string('file_name');
            $table->string('database_driver', 30);
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('source_backup_id')->nullable()->constrained('database_backups')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'deleted_at', 'created_at'], 'db_backups_index');
            $table->index(['type', 'source_backup_id'], 'db_backups_type_source');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('database_backups');
    }
};
