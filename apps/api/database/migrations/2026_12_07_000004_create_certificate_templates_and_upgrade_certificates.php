<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificate_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->string('name');
            $table->string('serial_prefix', 40)->default('ARK/PRG');
            $table->string('signer_name');
            $table->string('signer_title')->default('Direktur Akademik');
            $table->string('background_image_url', 500)->nullable();
            $table->json('layout_config')->nullable();
            $table->decimal('min_cbt_score', 5, 2)->default(60.00);
            $table->decimal('min_attendance_percentage', 5, 2)->default(80.00);
            $table->boolean('requires_manual_approval')->default(true);
            $table->boolean('is_active')->default(true);
            $table->smallInteger('row_status')->default(1);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['program_id', 'is_active', 'row_status'], 'idx_cert_templates_program_active');
            $table->index(['row_status', 'created_at'], 'idx_cert_templates_status_created');
            $table->index('created_by', 'idx_cert_templates_creator');
            $table->index('updated_by', 'idx_cert_templates_editor');
        });

        Schema::table('program_certificates', function (Blueprint $table) {
            $table->foreignId('certificate_template_id')
                ->nullable()
                ->after('program_access_id')
                ->constrained('certificate_templates')
                ->nullOnDelete();
            $table->string('approval_status', 20)->default('approved')->after('snapshot');
            $table->timestamp('approved_at')->nullable()->after('issued_at');
            $table->foreignId('approved_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            $table->string('revoked_reason', 500)->nullable()->after('revoked_at');
            $table->foreignId('created_by')->nullable()->after('created_at')->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable()->after('updated_by');

            $table->index(['approval_status', 'issued_at'], 'idx_program_certs_approval_status');
            $table->index('created_by', 'idx_program_certs_creator');
            $table->index('updated_by', 'idx_program_certs_editor');
        });
    }

    public function down(): void
    {
        Schema::table('program_certificates', function (Blueprint $table) {
            $table->dropIndex('idx_program_certs_approval_status');
            $table->dropIndex('idx_program_certs_creator');
            $table->dropIndex('idx_program_certs_editor');
            $table->dropConstrainedForeignId('updated_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('certificate_template_id');
            $table->dropColumn(['approval_status', 'approved_at', 'revoked_reason', 'updated_at']);
        });

        Schema::dropIfExists('certificate_templates');
    }
};
