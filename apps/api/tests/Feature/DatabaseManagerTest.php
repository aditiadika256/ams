<?php

use App\Models\ColorPalette;
use App\Models\DatabaseMaintenanceLog;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('allows a database viewer to inspect metrics but not execute maintenance', function (): void {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findByName('database-manager.view', 'web'));
    Sanctum::actingAs($viewer);

    $this->getJson('/api/v1/admin/database/metrics')
        ->assertOk()
        ->assertJsonPath('data.engine', 'SQLite')
        ->assertJsonPath('data.maintenance_supported', false)
        ->assertJsonStructure([
            'data' => ['engine', 'connection', 'tables', 'recent_logs'],
        ])
        ->assertJsonPath('data.tables.0.row_count_estimated', false);

    $this->postJson('/api/v1/admin/database/execute', ['action' => 'clear_cache'])
        ->assertForbidden();
});

it('invalidates application cache without flushing authentication and session keys', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-manager.execute', 'web'));
    Sanctum::actingAs($operator);

    Cache::forever('menus:cache_version', 'old-menu-version');
    Cache::forever('programs:cache_version', 'old-program-version');
    Cache::forever('mentors:index:version', 4);
    Cache::put(ColorPalette::ACTIVE_CACHE_KEY, ['primary' => '#000000']);
    Cache::put('otp_change:1:phone', ['code' => '123456']);
    Cache::put('cbt_token:test', ['user_id' => 1]);
    Cache::put('unrelated:application:key', 'preserve');

    $this->postJson('/api/v1/admin/database/execute', ['action' => 'clear_cache'])
        ->assertOk()
        ->assertJsonPath('success', true);

    expect(Cache::get('menus:cache_version'))->not->toBe('old-menu-version')
        ->and(Cache::get('programs:cache_version'))->not->toBe('old-program-version')
        ->and(Cache::get('mentors:index:version'))->not->toBe(4)
        ->and(Cache::has(ColorPalette::ACTIVE_CACHE_KEY))->toBeFalse()
        ->and(Cache::get('otp_change:1:phone'))->toBe(['code' => '123456'])
        ->and(Cache::get('cbt_token:test'))->toBe(['user_id' => 1])
        ->and(Cache::get('unrelated:application:key'))->toBe('preserve');

    $this->assertDatabaseHas('database_maintenance_logs', [
        'action' => 'clear_cache',
        'status' => 'success',
        'triggered_by' => $operator->id,
    ]);
});

it('runs only the allowlisted concurrent transaction table reindex on PostgreSQL', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-manager.execute', 'web'));
    Sanctum::actingAs($operator);

    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('getDriverName')->once()->andReturn('pgsql');
    $connection->shouldReceive('scalar')
        ->once()
        ->with('SELECT CASE WHEN pg_try_advisory_lock(?) THEN 1 ELSE 0 END', [2027010201])
        ->andReturn(1);
    $connection->shouldReceive('statement')
        ->once()
        ->with('REINDEX TABLE CONCURRENTLY "wallet_transactions"')
        ->andReturnTrue();
    $connection->shouldReceive('scalar')
        ->once()
        ->with('SELECT CASE WHEN pg_advisory_unlock(?) THEN 1 ELSE 0 END', [2027010201])
        ->andReturn(1);
    DB::shouldReceive('connection')->once()->andReturn($connection);

    $this->postJson('/api/v1/admin/database/execute', [
        'action' => 'reindex_transactions',
        'table' => 'users',
    ])->assertOk()->assertJsonPath('success', true);

    expect(DatabaseMaintenanceLog::query()
        ->where('action', 'reindex_transactions')
        ->where('status', 'success')
        ->where('triggered_by', $operator->id)
        ->exists())->toBeTrue();
});

it('rejects PostgreSQL-only maintenance on other database drivers', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-manager.execute', 'web'));
    Sanctum::actingAs($operator);

    $this->postJson('/api/v1/admin/database/execute', ['action' => 'vacuum_analyze'])
        ->assertUnprocessable();

    $this->assertDatabaseHas('database_maintenance_logs', [
        'action' => 'vacuum_analyze',
        'status' => 'failed',
        'triggered_by' => $operator->id,
    ]);
});

it('rejects and audits a maintenance action while another action holds the lock', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-manager.execute', 'web'));
    Sanctum::actingAs($operator);
    $lock = Cache::lock('database-manager:maintenance', 3600);
    expect($lock->get())->toBeTrue();

    $this->postJson('/api/v1/admin/database/execute', ['action' => 'clear_cache'])
        ->assertStatus(409)
        ->assertJsonPath('success', false);

    $this->assertDatabaseHas('database_maintenance_logs', [
        'action' => 'clear_cache',
        'status' => 'failed',
        'triggered_by' => $operator->id,
    ]);

    $lock->release();
});

it('returns a sanitized failure and records it when PostgreSQL maintenance fails', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-manager.execute', 'web'));
    Sanctum::actingAs($operator);

    $connection = Mockery::mock(Connection::class);
    $connection->shouldReceive('getDriverName')->once()->andReturn('pgsql');
    $connection->shouldReceive('scalar')
        ->once()
        ->with('SELECT CASE WHEN pg_try_advisory_lock(?) THEN 1 ELSE 0 END', [2027010201])
        ->andReturn(1);
    $connection->shouldReceive('statement')
        ->once()
        ->with('VACUUM (ANALYZE) "wallet_transactions"')
        ->andThrow(new RuntimeException('private database connection detail'));
    $connection->shouldReceive('scalar')
        ->once()
        ->with('SELECT CASE WHEN pg_advisory_unlock(?) THEN 1 ELSE 0 END', [2027010201])
        ->andReturn(1);
    DB::shouldReceive('connection')->once()->andReturn($connection);

    $this->postJson('/api/v1/admin/database/execute', ['action' => 'vacuum_analyze'])
        ->assertServerError()
        ->assertJsonMissing(['message' => 'private database connection detail']);

    $log = DatabaseMaintenanceLog::query()->where('action', 'vacuum_analyze')->sole();
    expect($log->status)->toBe('failed')
        ->and($log->output_details)->not->toContain('private database connection detail');
});
