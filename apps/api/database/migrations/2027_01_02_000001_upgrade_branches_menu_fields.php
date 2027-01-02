<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            if (! Schema::hasColumn('branches', 'type')) {
                $table->string('type', 30)->default('Chapter')->after('code');
            }
            if (! Schema::hasColumn('branches', 'province')) {
                $table->string('province')->nullable()->after('type');
            }
            if (! Schema::hasColumn('branches', 'city')) {
                $table->string('city')->nullable()->after('province');
            }
            if (! Schema::hasColumn('branches', 'maps_url')) {
                $table->text('maps_url')->nullable()->after('address');
            }
            if (! Schema::hasColumn('branches', 'front_photo_url')) {
                $table->text('front_photo_url')->nullable()->after('maps_url');
            }
            if (! Schema::hasColumn('branches', 'operational_whatsapp')) {
                $table->string('operational_whatsapp')->nullable();
            }
            if (! Schema::hasColumn('branches', 'operational_email')) {
                $table->string('operational_email')->nullable();
            }
            if (! Schema::hasColumn('branches', 'pj_name')) {
                $table->string('pj_name')->nullable();
            }
            if (! Schema::hasColumn('branches', 'pj_phone')) {
                $table->string('pj_phone')->nullable();
            }
            if (! Schema::hasColumn('branches', 'pj_email')) {
                $table->string('pj_email')->nullable();
            }
            if (! Schema::hasColumn('branches', 'expires_at')) {
                $table->timestamp('expires_at')->nullable();
            }
            if (! Schema::hasColumn('branches', 'manager_id')) {
                $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('branches', 'row_status')) {
                $table->smallInteger('row_status')->default(1);
            }
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table): void {
            if (Schema::hasColumn('branches', 'manager_id')) {
                $table->dropConstrainedForeignId('manager_id');
            }
            $table->dropColumn([
                'type',
                'province',
                'city',
                'maps_url',
                'front_photo_url',
                'operational_whatsapp',
                'operational_email',
                'pj_name',
                'pj_phone',
                'pj_email',
                'expires_at',
                'row_status',
            ]);
        });
    }
};
