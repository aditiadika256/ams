<?php

use App\Models\Branch;
use App\Models\Order;
use App\Models\PhysicalRoom;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('requires view or manage permission for physical room routes', function (): void {
    $member = User::factory()->create();
    Sanctum::actingAs($member);

    $this->getJson('/api/v1/admin/physical-rooms')->assertForbidden();
    $this->postJson('/api/v1/admin/physical-rooms', [])->assertForbidden();

    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findByName('schedule-physical-room.view', 'web'));
    Sanctum::actingAs($viewer);

    $this->getJson('/api/v1/admin/physical-rooms')->assertOk();
    $this->postJson('/api/v1/admin/physical-rooms', [])->assertForbidden();

    $manager = User::factory()->create();
    $manager->givePermissionTo(Permission::findByName('schedule-physical-room.manage', 'web'));
    Sanctum::actingAs($manager);

    $this->postJson('/api/v1/admin/physical-rooms', [])->assertUnprocessable();
});

it('restricts physical room reads and mutations to the assigned branch', function (): void {
    $branchA = Branch::create(['name' => 'Cabang A', 'code' => 'A', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang B', 'code' => 'B', 'is_active' => true]);
    $roomB = PhysicalRoom::query()->create([
        'branch_id' => $branchB->id,
        'room_number' => 'B-01',
        'room_name' => 'Ruang Cabang B',
        'capacity' => 20,
        'is_active' => true,
        'row_status' => 1,
    ]);

    $branchAdmin = User::factory()->create(['branch_id' => $branchA->id]);
    $branchAdmin->assignRole(Role::findByName('admin_cabang', 'web'));
    $branchAdmin->assignRole(Role::findByName('admin_cabang', 'sanctum'));
    $branchAdmin->givePermissionTo(Permission::findByName('schedule-physical-room.manage', 'web'));
    Sanctum::actingAs($branchAdmin);

    $this->getJson("/api/v1/admin/physical-rooms?branch_id={$branchB->id}")
        ->assertOk()
        ->assertJsonPath('meta.total', 0);
    $this->postJson('/api/v1/admin/physical-rooms', [
        'branch_id' => $branchB->id,
        'room_number' => 'B-02',
        'room_name' => 'Ruang Baru',
        'capacity' => 15,
    ])->assertForbidden();

    $roomAId = $this->postJson('/api/v1/admin/physical-rooms', [
        'room_number' => 'A-01',
        'room_name' => 'Ruang Cabang A',
        'capacity' => 15,
    ])->assertCreated()
        ->assertJsonPath('data.branch_id', $branchA->id)
        ->json('data.id');

    $this->putJson("/api/v1/admin/physical-rooms/{$roomAId}", [
        'branch_id' => null,
        'room_number' => 'A-01',
        'room_name' => 'Ruang Cabang A',
        'capacity' => 15,
    ])->assertForbidden();

    $this->putJson("/api/v1/admin/physical-rooms/{$roomB->id}", [
        'branch_id' => $branchA->id,
        'room_number' => 'B-01',
        'room_name' => 'Ruang Diubah',
        'capacity' => 20,
    ])->assertNotFound();
    $this->deleteJson("/api/v1/admin/physical-rooms/{$roomB->id}")->assertNotFound();

    $director = User::factory()->create(['branch_id' => null]);
    $director->assignRole(Role::findByName('direktur', 'web'));
    $director->assignRole(Role::findByName('direktur', 'sanctum'));
    Sanctum::actingAs($director);

    $this->getJson("/api/v1/admin/physical-rooms?branch_id={$branchB->id}")
        ->assertOk()
        ->assertJsonPath('meta.total', 1);
});

it('denies attendance changes to authenticated users without session management permission', function (): void {
    $member = User::factory()->create();
    Sanctum::actingAs($member);

    $this->postJson('/api/v1/admin/sessions/999999/attendances')->assertForbidden();

    $operator = User::factory()->create();
    $operator->assignRole(Role::findByName('admin_operasional', 'web'));
    Sanctum::actingAs($operator);

    $this->postJson('/api/v1/admin/sessions/999999/attendances')->assertNotFound();
});

it('requires user or branch management permission to list administrative branches', function (): void {
    $member = User::factory()->create();
    Sanctum::actingAs($member);

    $this->getJson('/api/v1/admin/branches')->assertForbidden();

    $branchManager = User::factory()->create();
    $branchManager->givePermissionTo(Permission::findByName('manage_users_branch', 'web'));
    Sanctum::actingAs($branchManager);

    $this->getJson('/api/v1/admin/branches')->assertOk();
});

it('protects mentor assignment options with the matching administrative permission', function (): void {
    $this->getJson('/api/v1/admin/mentor-options')->assertUnauthorized();

    $member = User::factory()->create();
    $member->assignRole(Role::findByName('member', 'web'));
    $member->assignRole(Role::findByName('member', 'sanctum'));
    Sanctum::actingAs($member);

    $this->getJson('/api/v1/admin/mentor-options')->assertForbidden();

    $operator = User::factory()->create();
    $operator->assignRole(Role::findByName('admin_operasional', 'web'));
    $operator->assignRole(Role::findByName('admin_operasional', 'sanctum'));
    Sanctum::actingAs($operator);

    $this->getJson('/api/v1/admin/mentor-options')->assertOk();
});

it('does not allow users without the superadmin role into global consolidation when unassigned to a branch', function (): void {
    $member = User::factory()->create(['branch_id' => null]);
    $member->assignRole('member');
    Sanctum::actingAs($member);

    $this->getJson('/api/v1/admin/ams/consolidation')->assertForbidden();
});

it('protects admin user verification and password reset routes', function (): void {
    $target = User::factory()->create();

    $this->postJson("/api/v1/admin/users/{$target->id}/verify", ['is_verified' => true])
        ->assertUnauthorized();

    $member = User::factory()->create();
    Sanctum::actingAs($member);

    $this->postJson("/api/v1/admin/users/{$target->id}/verify", ['is_verified' => true])
        ->assertForbidden();
    $this->postJson("/api/v1/admin/users/{$target->id}/reset-password")
        ->assertForbidden();

    $manager = User::factory()->create();
    $manager->givePermissionTo(Permission::findByName('manage_users_global', 'web'));
    Sanctum::actingAs($manager);

    $this->postJson("/api/v1/admin/users/{$target->id}/verify", ['is_verified' => true])
        ->assertOk()
        ->assertJsonPath('data.is_verified', true);
    $this->postJson("/api/v1/admin/users/{$target->id}/reset-password", [
        'use_default' => false,
        'password' => 'NewPassword123!',
    ])->assertOk();

    $this->assertTrue(Hash::check('NewPassword123!', $target->refresh()->password));
});

it('returns the global monthly revenue trend on the configured database driver', function (): void {
    $branch = Branch::create(['name' => 'Cabang Konsolidasi', 'code' => 'CK', 'is_active' => true]);
    $student = User::factory()->create(['branch_id' => $branch->id]);
    Order::withoutGlobalScopes()->create([
        'branch_id' => $branch->id,
        'user_id' => $student->id,
        'status' => 'paid',
        'total' => '2500.00',
        'currency' => 'IDR',
        'created_at' => now(),
    ]);

    $admin = User::factory()->create();
    $admin->assignRole(Role::findByName('superadmin', 'web'));
    $admin->assignRole(Role::findByName('superadmin', 'sanctum'));
    Sanctum::actingAs($admin);

    $this->getJson('/api/v1/admin/ams/consolidation')
        ->assertOk()
        ->assertJsonPath('data.monthly_trend.0.month', now()->format('Y-m'))
        ->assertJsonPath('data.monthly_trend.0.revenue', 2500)
        ->assertJsonPath('data.monthly_trend.0.orders_count', 1);
});

it('requires finance-specific permissions for withdrawal and transaction administration', function (): void {
    $financeRole = Role::findByName('admin_keuangan', 'web');
    expect($financeRole->hasPermissionTo('finance-withdrawal.view'))->toBeTrue();
    expect($financeRole->hasPermissionTo('finance-transaction.manage'))->toBeTrue();
    expect($financeRole->hasPermissionTo('finance-invoice.manage'))->toBeTrue();

    $financeAdmin = User::factory()->create();
    $financeAdmin->assignRole('admin_keuangan');
    expect($financeAdmin->hasPermissionTo('finance-withdrawal.view'))->toBeTrue();
    expect($financeAdmin->checkPermissionTo('finance-withdrawal.view', 'web'))->toBeTrue();

    $member = User::factory()->create();
    Sanctum::actingAs($member);

    $this->getJson('/api/v1/admin/withdrawals')->assertForbidden();
    $this->postJson('/api/v1/admin/transactions/999999/approve')->assertForbidden();

    $financeViewer = User::factory()->create();
    $financeViewer->givePermissionTo(Permission::findByName('view_finance_analytics', 'web'));
    Sanctum::actingAs($financeViewer);

    $this->getJson('/api/v1/finance/withdrawals')->assertForbidden();
    $this->getJson('/api/v1/finance/transactions')->assertForbidden();
    $this->postJson('/api/v1/finance/transactions', [])->assertForbidden();
    $this->getJson('/api/v1/finance/transactions/stats/summary')->assertForbidden();
    $this->getJson('/api/v1/finance/invoices')->assertForbidden();
    $this->postJson('/api/v1/finance/invoices', [])->assertForbidden();
    $this->postJson('/api/v1/finance/transactions/999999/approve')->assertForbidden();
    $this->postJson('/api/v1/finance/withdrawals/999999/approve', [
        'transfer_reference' => 'TRF-001',
    ])->assertForbidden();

    $this->getJson('/api/v1/finance/holds')->assertForbidden();
    $this->postJson('/api/v1/finance/holds', [])->assertForbidden();
    $this->postJson('/api/v1/finance/holds/999999/release')->assertForbidden();
    $this->postJson('/api/v1/finance/holds/999999/forfeit')->assertForbidden();

    Sanctum::actingAs($financeAdmin);

    $this->getJson('/api/v1/admin/withdrawals')->assertOk();
    $this->getJson('/api/v1/finance/withdrawals')->assertOk();
    $this->getJson('/api/v1/finance/holds')->assertOk();
    $this->getJson('/api/v1/finance/transactions')->assertOk();
    $this->getJson('/api/v1/finance/transactions/stats/summary')->assertOk();
    $this->getJson('/api/v1/finance/invoices')->assertOk();
    $this->postJson('/api/v1/finance/transactions', [])->assertUnprocessable();
    $this->postJson('/api/v1/finance/invoices', [])->assertUnprocessable();
    $this->postJson('/api/v1/finance/holds', [])->assertUnprocessable();
    $this->postJson('/api/v1/finance/holds/999999/release')->assertNotFound();
    $this->postJson('/api/v1/finance/holds/999999/forfeit')->assertNotFound();
    $this->postJson('/api/v1/admin/transactions/999999/approve')->assertNotFound();
});

it('grants the new transaction management permission without resetting existing finance role grants', function (): void {
    $financeRole = Role::findByName('admin_keuangan', 'web');
    $financeRole->revokePermissionTo('finance-transaction.manage');

    $migration = require database_path('migrations/2026_12_31_000001_sync_finance_transaction_manage_permission.php');
    $migration->up();

    $financeRole = $financeRole->fresh();
    expect($financeRole->hasPermissionTo('finance-transaction.manage'))->toBeTrue()
        ->and($financeRole->hasPermissionTo('finance-order.view'))->toBeTrue();
});
