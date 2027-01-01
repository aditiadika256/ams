<?php

use App\Models\Menu;
use Database\Seeders\MenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('orders admin navigation by setup dependencies and nests the component catalog under workspace', function (): void {
    $this->seed(MenuSeeder::class);

    $expectedRoots = [
        'admin.sidebar.dashboard' => [1, 'Dashboard'],
        'admin.sidebar.personal' => [2, 'Personal'],
        'admin.sidebar.materials' => [3, 'Material Tool'],
        'admin.sidebar.assessment' => [4, 'Assessment Tool'],
        'admin.sidebar.schedule' => [5, 'Schedule Tool'],
        'admin.sidebar.component' => [6, 'Component Tool'],
        'admin.sidebar.workspace' => [7, 'Workspace'],
        'admin.sidebar.monitor' => [8, 'Monitor'],
        'admin.sidebar.finance' => [9, 'Finance'],
        'admin.sidebar.landing-page' => [10, 'Landing Page'],
        'admin.sidebar.store' => [11, 'Store'],
        'admin.sidebar.system' => [12, 'System'],
        'admin.sidebar.database' => [13, 'Database'],
    ];

    foreach ($expectedRoots as $seedKey => [$order, $name]) {
        $menu = Menu::query()->where('seed_key', $seedKey)->firstOrFail();

        expect($menu->order)->toBe($order)
            ->and($menu->name)->toBe($name)
            ->and($menu->parent_id)->toBeNull();
    }

    $workspace = Menu::query()
        ->where('seed_key', 'admin.sidebar.workspace')
        ->firstOrFail();
    $componentCatalog = Menu::query()
        ->where('seed_key', 'admin.sidebar.workspace.component')
        ->firstOrFail();

    expect($componentCatalog->parent_id)->toBe($workspace->id)
        ->and($componentCatalog->name)->toBe('Component')
        ->and($componentCatalog->url)->toBe('admin://view/components')
        ->and($componentCatalog->order)->toBe(1);
});
