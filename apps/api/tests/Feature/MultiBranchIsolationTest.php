<?php

use App\Models\Branch;
use App\Models\Mentor;
use App\Models\MentorSchedule;
use App\Models\Order;
use App\Models\ScheduledClassSession;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('isolates orders and batches across different branches', function () {
    // 1. Setup Branches
    $branchA = Branch::create(['name' => 'Cabang Jakarta', 'code' => 'JKT', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Surabaya', 'code' => 'SBY', 'is_active' => true]);

    // 2. Setup Users
    $staffRole = Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
    $superadminRole = Role::firstOrCreate(['name' => 'superadmin', 'guard_name' => 'web']);

    $staffA = User::factory()->create(['branch_id' => $branchA->id]);
    $staffA->assignRole($staffRole);

    $staffB = User::factory()->create(['branch_id' => $branchB->id]);
    $staffB->assignRole($staffRole);

    $superAdmin = User::factory()->create(['branch_id' => null]);
    $superAdmin->assignRole($superadminRole);

    // 3. Create records for Branch A and Branch B
    $orderA = Order::withoutGlobalScopes()->create([
        'branch_id' => $branchA->id,
        'user_id' => $staffA->id,
        'status' => 'paid',
        'total' => 150000.00,
        'currency' => 'IDR',
    ]);

    $orderB = Order::withoutGlobalScopes()->create([
        'branch_id' => $branchB->id,
        'user_id' => $staffB->id,
        'status' => 'paid',
        'total' => 250000.00,
        'currency' => 'IDR',
    ]);

    // 4. Test Staff A perspective
    Sanctum::actingAs($staffA);
    $ordersSeenByStaffA = Order::all();
    expect($ordersSeenByStaffA->pluck('id'))->toContain($orderA->id)
        ->and($ordersSeenByStaffA->pluck('id'))->not->toContain($orderB->id);

    // 5. Test Staff B perspective
    Sanctum::actingAs($staffB);
    $ordersSeenByStaffB = Order::all();
    expect($ordersSeenByStaffB->pluck('id'))->toContain($orderB->id)
        ->and($ordersSeenByStaffB->pluck('id'))->not->toContain($orderA->id);

    // 6. Test Super Admin perspective (sees all branches)
    Sanctum::actingAs($superAdmin);
    $ordersSeenBySuperAdmin = Order::all();
    expect($ordersSeenBySuperAdmin->pluck('id'))->toContain($orderA->id)
        ->and($ordersSeenBySuperAdmin->pluck('id'))->toContain($orderB->id);
});

it('automatically attaches the active user branch_id when creating models', function () {
    $branch = Branch::create(['name' => 'Cabang Bandung', 'code' => 'BDG', 'is_active' => true]);
    $staff = User::factory()->create(['branch_id' => $branch->id]);

    Sanctum::actingAs($staff);

    $order = Order::create([
        'user_id' => $staff->id,
        'status' => 'pending',
        'total' => 50000.00,
        'currency' => 'IDR',
    ]);

    expect($order->branch_id)->toBe($branch->id);
});

it('limits branchless global access to central administrative roles', function () {
    $branchA = Branch::create(['name' => 'Cabang Jakarta', 'code' => 'JKT', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Surabaya', 'code' => 'SBY', 'is_active' => true]);
    $ownerA = User::factory()->create(['branch_id' => $branchA->id]);
    $ownerB = User::factory()->create(['branch_id' => $branchB->id]);

    $orderA = Order::withoutGlobalScopes()->create([
        'branch_id' => $branchA->id,
        'user_id' => $ownerA->id,
        'status' => 'paid',
        'total' => 150000.00,
        'currency' => 'IDR',
    ]);
    $orderB = Order::withoutGlobalScopes()->create([
        'branch_id' => $branchB->id,
        'user_id' => $ownerB->id,
        'status' => 'paid',
        'total' => 250000.00,
        'currency' => 'IDR',
    ]);

    $memberRole = Role::firstOrCreate(['name' => 'member', 'guard_name' => 'web']);
    $branchlessMember = User::factory()->create(['branch_id' => null]);
    $branchlessMember->assignRole($memberRole);
    $branchlessOrder = Order::withoutGlobalScopes()->create([
        'branch_id' => null,
        'user_id' => $branchlessMember->id,
        'status' => 'paid',
        'total' => 50000.00,
        'currency' => 'IDR',
    ]);

    Sanctum::actingAs($branchlessMember);
    expect(Order::query()->whereIn('id', [$orderA->id, $orderB->id])->pluck('id'))->toBeEmpty()
        ->and(Order::query()->forUser($branchlessMember->id)->pluck('id'))->toContain($branchlessOrder->id);

    $directorRole = Role::firstOrCreate(['name' => 'direktur', 'guard_name' => 'web']);
    $director = User::factory()->create(['branch_id' => null]);
    $director->assignRole($directorRole);

    Sanctum::actingAs($director);
    expect(Order::query()->pluck('id'))->toContain($orderA->id, $orderB->id);
});

it('isolates mentor availability and scheduled classes by branch', function (): void {
    $branchA = Branch::create(['name' => 'Cabang Jadwal A', 'code' => 'CJA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Jadwal B', 'code' => 'CJB', 'is_active' => true]);
    $mentorUser = User::factory()->create(['branch_id' => $branchB->id]);
    $mentor = Mentor::query()->create([
        'user_id' => $mentorUser->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);
    $schedule = MentorSchedule::withoutGlobalScopes()->create([
        'mentor_id' => $mentor->id,
        'branch_id' => $branchB->id,
        'title' => 'Slot Cabang B',
        'start_time' => now()->addDay(),
        'end_time' => now()->addDay()->addHour(),
        'status' => 'scheduled',
        'slot_status' => 'available',
        'row_status' => 1,
    ]);
    $classSession = ScheduledClassSession::withoutGlobalScopes()->create([
        'branch_id' => $branchB->id,
        'mentor_id' => $mentorUser->id,
        'title' => 'Kelas Cabang B',
        'scheduled_start' => now()->addDay(),
        'scheduled_end' => now()->addDay()->addHour(),
        'status' => 'scheduled',
        'row_status' => 1,
    ]);

    $branchOperator = User::factory()->create(['branch_id' => $branchA->id]);
    Sanctum::actingAs($branchOperator);

    expect(MentorSchedule::query()->pluck('id'))->not->toContain($schedule->id)
        ->and(ScheduledClassSession::query()->pluck('id'))->not->toContain($classSession->id);
});

it('prevents branch operators from assigning schedule records to another branch', function (): void {
    $branchA = Branch::create(['name' => 'Cabang Operator A', 'code' => 'COA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Operator B', 'code' => 'COB', 'is_active' => true]);
    $mentorUser = User::factory()->create(['branch_id' => $branchA->id]);
    $mentor = Mentor::query()->create([
        'user_id' => $mentorUser->id,
        'specialization' => 'Matematika',
        'is_active' => true,
    ]);
    $schedule = MentorSchedule::withoutGlobalScopes()->create([
        'mentor_id' => $mentor->id,
        'branch_id' => $branchA->id,
        'title' => 'Slot cabang A',
        'start_time' => now()->addDay(),
        'end_time' => now()->addDay()->addHour(),
        'status' => 'scheduled',
        'slot_status' => 'available',
        'row_status' => 1,
    ]);
    $classSession = ScheduledClassSession::withoutGlobalScopes()->create([
        'branch_id' => $branchA->id,
        'mentor_id' => $mentorUser->id,
        'title' => 'Kelas cabang A',
        'scheduled_start' => now()->addDay(),
        'scheduled_end' => now()->addDay()->addHour(),
        'status' => 'scheduled',
        'row_status' => 1,
    ]);
    $operator = User::factory()->create(['branch_id' => $branchA->id]);
    Sanctum::actingAs($operator);

    expect(fn () => $schedule->update(['branch_id' => $branchB->id]))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $classSession->update(['branch_id' => $branchB->id]))
        ->toThrow(AuthorizationException::class);
});
