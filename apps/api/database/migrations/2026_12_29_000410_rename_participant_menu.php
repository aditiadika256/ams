<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SEED_KEY = 'admin.sidebar.component.participant';

    public function up(): void
    {
        DB::table('menus')
            ->where('seed_key', self::SEED_KEY)
            ->update(['name' => 'Participant Rules']);
    }

    public function down(): void
    {
        DB::table('menus')
            ->where('seed_key', self::SEED_KEY)
            ->where('name', 'Participant Rules')
            ->update(['name' => 'Participant']);
    }
};
