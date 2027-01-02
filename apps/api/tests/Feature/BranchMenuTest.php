<?php

use App\Models\Branch;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

it('returns active branches publicly and hides inactive branch detail', function (): void {
    $active = Branch::create([
        'name' => 'Cabang Publik',
        'code' => 'PUB',
        'is_active' => true,
    ]);
    $inactive = Branch::create([
        'name' => 'Cabang Nonaktif',
        'code' => 'OFF',
        'is_active' => false,
    ]);

    $this->getJson('/api/v1/branches')
        ->assertOk()
        ->assertJsonFragment(['id' => $active->id])
        ->assertJsonMissing(['id' => $inactive->id]);

    $this->getJson("/api/v1/branches/{$active->id}")
        ->assertOk()
        ->assertJsonPath('data.id', $active->id);

    $this->getJson("/api/v1/branches/{$inactive->id}")
        ->assertNotFound();
});

it('requires branch permission and isolates branch admin mutations', function (): void {
    $branchA = Branch::create(['name' => 'Cabang A', 'code' => 'BRA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang B', 'code' => 'BRB', 'is_active' => true]);

    $member = User::factory()->create(['branch_id' => $branchA->id]);
    Sanctum::actingAs($member);
    $this->getJson('/api/v1/admin/branches')->assertForbidden();

    $permission = Permission::findOrCreate('manage_branches', 'web');
    $adminA = User::factory()->create(['branch_id' => $branchA->id]);
    $adminA->givePermissionTo($permission);
    Sanctum::actingAs($adminA);

    $this->getJson('/api/v1/admin/branches')
        ->assertOk()
        ->assertJsonFragment(['id' => $branchA->id])
        ->assertJsonMissing(['id' => $branchB->id]);

    $this->getJson("/api/v1/admin/branches/{$branchB->id}")
        ->assertForbidden();

    $this->putJson("/api/v1/admin/branches/{$branchA->id}", [
        'name' => 'Cabang A Updated',
        'is_active' => false,
    ])->assertOk()
        ->assertJsonPath('data.name', 'Cabang A Updated');

    $this->deleteJson("/api/v1/admin/branches/{$branchB->id}")
        ->assertForbidden();

    $global = User::factory()->create();
    $global->assignRole(Role::findOrCreate('superadmin', 'web'));
    $global->givePermissionTo(Permission::findOrCreate('manage_branches', 'web'));
    Sanctum::actingAs($global);

    $this->postJson('/api/v1/admin/branches', [
        'code' => 'BRC',
        'name' => 'Cabang C',
        'type' => 'Chapter',
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Cabang C');

    $this->getJson('/api/v1/admin/branches')
        ->assertOk()
        ->assertJsonFragment(['code' => 'BRB'])
        ->assertJsonFragment(['code' => 'BRC']);
});

it('does not expose private branch fields publicly and filters row status', function (): void {
    $active = Branch::create([
        'name' => 'Cabang Publik Aman',
        'code' => 'SAFE',
        'is_active' => true,
        'row_status' => 1,
        'pj_name' => 'Private Person',
        'pj_phone' => '081234567890',
        'expires_at' => now()->addYear(),
    ]);
    $inactiveRow = Branch::create([
        'name' => 'Cabang Row Nonaktif',
        'code' => 'ROWOFF',
        'is_active' => true,
        'row_status' => 0,
    ]);

    $this->getJson("/api/v1/branches/{$active->id}")
        ->assertOk()
        ->assertJsonMissing(['pj_name' => 'Private Person'])
        ->assertJsonMissing(['expires_at' => $active->expires_at]);

    $this->getJson("/api/v1/branches/{$inactiveRow->id}")
        ->assertNotFound();
});

it('prevents branch staff mutations across branches', function (): void {
    $branchA = Branch::create(['name' => 'Cabang Staff A', 'code' => 'STA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Staff B', 'code' => 'STB', 'is_active' => true]);

    $adminA = User::factory()->create(['branch_id' => $branchA->id]);
    $adminA->givePermissionTo(Permission::findOrCreate('manage_branches', 'web'));

    $foreignUser = User::factory()->create(['branch_id' => $branchB->id]);
    $foreignUser->assignRole(Role::findOrCreate('mentor_utama', 'web'));

    Sanctum::actingAs($adminA);

    $this->postJson("/api/v1/admin/branches/{$branchA->id}/staff", [
        'role' => 'mentor_utama',
        'user_id' => $foreignUser->id,
    ])->assertForbidden();

    $this->deleteJson(
        "/api/v1/admin/branches/{$branchA->id}/staff/{$foreignUser->id}?role=mentor_utama"
    )->assertForbidden();

    expect($foreignUser->fresh()->branch_id)->toBe($branchB->id)
        ->and($foreignUser->fresh()->hasRole('mentor_utama'))->toBeTrue();
});

test('example', function () {
    $response = $this->get('/');

    $response->assertStatus(200);
});
