<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Seed roles and demo superadmin
        $this->call(RolesSeeder::class);
        $this->call(ComponentDefinitionSeeder::class);
        $this->call(ProgramSeeder::class);
        $this->call(CbtSeeder::class);
        $this->call(ColorPaletteSeeder::class);
        $this->call(MenuSeeder::class);
        $this->call(P0GamificationSeeder::class);
        $this->call(P1WorkspaceSeeder::class);

        // Example test user
        User::firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => bcrypt('password'),
            ]
        );

        $this->call(DemoDataSeeder::class);
        $this->call(ProgramWorkspaceSeeder::class);
    }
}
