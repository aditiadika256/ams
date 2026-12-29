<?php

use App\Domain\Gamification\PointService;
use App\Models\PointWallet;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('allows viewing but not changing point expiry policy with view permission only', function (): void {
    $this->seed(RolesSeeder::class);
    $user = User::factory()->create();
    $user->givePermissionTo('store-points.view');
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/admin/store/point-policy')
        ->assertSuccessful()
        ->assertJsonPath('data.expiry_days', 180);

    $this->putJson('/api/v1/admin/store/point-policy', ['expiry_days' => 240])
        ->assertForbidden();
});

it('allows changing point expiry policy with manage permission', function (): void {
    $this->seed(RolesSeeder::class);
    $this->travelTo(Carbon::parse('2026-01-01 10:00:00'));

    $student = User::factory()->create();
    $wallet = PointWallet::create([
        'user_id' => $student->id,
        'balance' => 0,
        'total_earned' => 0,
        'total_spent' => 0,
    ]);
    $pointService = app(PointService::class);
    $existingEarn = $pointService->earn($wallet, 10, 'test');

    $manager = User::factory()->create();
    $manager->givePermissionTo('store-points.manage');
    Sanctum::actingAs($manager);

    $this->putJson('/api/v1/admin/store/point-policy', ['expiry_days' => 240])
        ->assertSuccessful()
        ->assertJsonPath('data.expiry_days', 240);

    $newEarn = $pointService->earn($wallet, 10, 'test');

    expect($existingEarn->expires_at->toDateTimeString())->toBe('2026-06-30 10:00:00')
        ->and($newEarn->expires_at->toDateTimeString())->toBe('2026-08-29 10:00:00');
});
