<?php

use App\Models\Menu;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('syncs seeded admin menu permissions without changing custom menus', function (): void {
    $personal = Menu::query()->create([
        'seed_key' => 'admin.sidebar.personal',
        'name' => 'Personal',
        'url' => 'admin://view/users',
        'layout' => 'admin',
        'section' => 'sidebar',
        'required_permission' => 'manage_users_global|manage_roles',
    ]);
    $landingPage = Menu::query()->create([
        'seed_key' => 'admin.sidebar.landing-page',
        'name' => 'Landing Page',
        'url' => 'admin://view/cms-pages',
        'layout' => 'admin',
        'section' => 'sidebar',
        'required_permission' => null,
    ]);
    $store = Menu::query()->create([
        'seed_key' => 'admin.sidebar.store',
        'name' => 'Store',
        'url' => 'admin://view/store-catalog',
        'layout' => 'admin',
        'section' => 'sidebar',
        'required_permission' => 'store-catalog.view',
    ]);
    $storePoints = Menu::query()->create([
        'seed_key' => 'admin.sidebar.store.point',
        'name' => 'Point',
        'url' => 'admin://view/store-points',
        'layout' => 'admin',
        'section' => 'sidebar',
        'required_permission' => 'store-points.view',
    ]);
    $custom = Menu::query()->create([
        'name' => 'Custom Menu',
        'url' => 'admin://view/custom',
        'layout' => 'admin',
        'section' => 'sidebar',
        'required_permission' => null,
    ]);

    $migrationPath = database_path(
        'migrations/2026_12_29_000001_sync_seeded_admin_menu_permissions.php'
    );
    expect(is_file($migrationPath))->toBeTrue();

    $migration = require $migrationPath;
    $migration->up();

    expect($personal->fresh()->required_permission)
        ->toBe('manage_users_global|manage_roles|manage_branches|manage_mentors|manage_learning_content')
        ->and($landingPage->fresh()->required_permission)
        ->toBe('manage_cms_content|manage_landing_layout|manage_global_settings')
        ->and($store->fresh()->required_permission)
        ->toBe('store-catalog.view|store-points.view|store-points.manage|store-shipments.view|manage_global_settings')
        ->and($storePoints->fresh()->required_permission)
        ->toBe('store-points.view|store-points.manage|manage_global_settings')
        ->and($custom->fresh()->required_permission)
        ->toBeNull();
});
