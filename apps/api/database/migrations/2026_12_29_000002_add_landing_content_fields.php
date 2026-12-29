<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table): void {
            $table->text('excerpt')->nullable()->after('content');
            $table->string('editor_mode', 20)->default('visual')->after('excerpt');
            $table->string('content_format', 20)->default('auto')->after('editor_mode');
            $table->string('template', 20)->default('centered')->after('content_format');
            $table->boolean('show_in_footer')->default(false)->after('template');
            $table->unsignedBigInteger('author_id')->nullable()->after('show_in_footer');
        });

        Schema::create('landing_sections', function (Blueprint $table): void {
            $table->id();
            $table->string('section_key', 80)->unique();
            $table->string('type', 64);
            $table->string('name', 120);
            $table->string('column_span', 20)->default('full');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_enabled')->default(true);
            $table->json('data')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('landing_layout_settings', function (Blueprint $table): void {
            $table->id();
            $table->json('announcement_bar')->nullable();
            $table->json('popups')->nullable();
            $table->json('branding')->nullable();
            $table->json('footer')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('landing_layout_settings');
        Schema::dropIfExists('landing_sections');

        Schema::table('pages', function (Blueprint $table): void {
            $table->dropColumn([
                'excerpt',
                'editor_mode',
                'content_format',
                'template',
                'show_in_footer',
                'author_id',
            ]);
        });
    }
};
