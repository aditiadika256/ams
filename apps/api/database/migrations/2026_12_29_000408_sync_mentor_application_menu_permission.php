<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SEED_KEY = 'admin.sidebar.personal.mentor';

    private const PREVIOUS_PERMISSION = 'manage_mentors|manage_learning_content';

    private const REQUIRED_PERMISSION = 'manage_mentors|manage_learning_content|manage_mentor_applications';

    public function up(): void
    {
        DB::table('menus')
            ->where('seed_key', self::SEED_KEY)
            ->update(['required_permission' => self::REQUIRED_PERMISSION]);
    }

    public function down(): void
    {
        DB::table('menus')
            ->where('seed_key', self::SEED_KEY)
            ->where('required_permission', self::REQUIRED_PERMISSION)
            ->update(['required_permission' => self::PREVIOUS_PERMISSION]);
    }
};
