<?php

use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('adds mentor application management permission to the seeded mentor menu', function (): void {
    $mentorMenu = Menu::query()->create([
        'seed_key' => 'admin.sidebar.personal.mentor',
        'name' => 'Mentor',
        'url' => 'admin://view/mentors',
        'layout' => 'admin',
        'section' => 'sidebar',
        'required_permission' => 'manage_mentors|manage_learning_content',
    ]);

    $migrationPath = database_path(
        'migrations/2026_12_29_000408_sync_mentor_application_menu_permission.php'
    );
    expect(is_file($migrationPath))->toBeTrue();

    $migration = require $migrationPath;
    $migration->up();

    expect($mentorMenu->fresh()->required_permission)
        ->toBe('manage_mentors|manage_learning_content|manage_mentor_applications');
});
