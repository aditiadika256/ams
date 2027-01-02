<?php

use App\Domain\System\DatabaseBackupCipher;
use App\Domain\System\DatabaseBackupProcessRunner;
use App\Models\DatabaseBackup;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('requires backup view permission to inspect the backup index', function (): void {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson('/api/v1/admin/database/backups')->assertForbidden();
});

it('returns a simple backup index to an authorized viewer', function (): void {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findByName('database-backup.view', 'web'));
    Sanctum::actingAs($viewer);

    $this->getJson('/api/v1/admin/database/backups')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                'backups' => [],
                'history' => [],
            ],
        ]);
});

it('rejects backup creation when the configured database is not PostgreSQL', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-backup.create', 'web'));
    Sanctum::actingAs($operator);

    $this->postJson('/api/v1/admin/database/backups', [
        'confirmation' => 'CREATE BACKUP',
    ])->assertUnprocessable();
});

it('stores and verifies an encrypted PostgreSQL backup before reporting success', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-backup.create', 'web'));
    Sanctum::actingAs($operator);
    config([
        'database-backups.connection' => 'backup-test',
        'database-backups.disk' => 'cloudflare-r2-private',
        'database-backups.encryption_key' => base64_encode(random_bytes(32)),
        'database-backups.pg_dump_binary' => 'pg_dump',
        'database-backups.pg_restore_binary' => 'pg_restore',
        'database.connections.backup-test' => [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => 5432,
            'database' => 'ams_test',
            'username' => 'ams_test',
            'password' => 'private-test-password',
        ],
    ]);
    Storage::fake('cloudflare-r2-private');

    $runner = Mockery::mock(DatabaseBackupProcessRunner::class);
    $runner->shouldReceive('run')->twice()->andReturnUsing(
        function (array $command, array $environment): void {
            if (in_array('--list', $command, true)) {
                $fileArgument = collect($command)->first(fn (string $argument): bool => str_starts_with($argument, '--file='));
                file_put_contents(substr($fileArgument, strlen('--file=')), 'valid archive table of contents');

                return;
            }

            expect($command)->toContain('--exclude-table=database_backups')
                ->toContain('--exclude-table=database_maintenance_logs')
                ->not->toContain('private-test-password')
                ->and($environment['PGPASSWORD'])->toBe('private-test-password');
            $fileArgument = collect($command)->first(fn (string $argument): bool => str_starts_with($argument, '--file='));
            file_put_contents(substr($fileArgument, strlen('--file=')), 'postgres custom archive fixture');
        }
    );
    app()->instance(DatabaseBackupProcessRunner::class, $runner);

    $response = $this->postJson('/api/v1/admin/database/backups', [
        'confirmation' => 'CREATE BACKUP',
    ])->assertCreated()
        ->assertJsonPath('data.status', 'verified')
        ->assertJsonPath('data.database_driver', 'pgsql');

    $backup = $response->json('data');
    expect($backup['size_bytes'])->toBeGreaterThan(0)
        ->and($backup['sha256'])->toMatch('/^[a-f0-9]{64}$/')
        ->and($backup['verified_at'])->not->toBeNull();
    $storedBackup = DatabaseBackup::query()->findOrFail($backup['id']);
    Storage::disk('cloudflare-r2-private')->assertExists($storedBackup->object_key);
});

it('requires the exact backup identifier in the restore confirmation', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-backup.restore', 'web'));
    Sanctum::actingAs($operator);
    $backup = DatabaseBackup::create([
        'type' => 'manual',
        'status' => 'verified',
        'storage_disk' => 'cloudflare-r2-private',
        'object_key' => 'database-backups/test/restore-confirmation.amsbackup',
        'file_name' => 'restore-confirmation.amsbackup',
        'database_driver' => 'pgsql',
        'size_bytes' => 50,
        'sha256' => hash('sha256', 'archive'),
        'verified_at' => now(),
        'created_by' => $operator->id,
    ]);

    $this->postJson("/api/v1/admin/database/backups/{$backup->id}/restore", [
        'confirmation' => 'RESTORE wrong-id',
    ])->assertUnprocessable();
});

it('does not allow a backup viewer to download an archive without download permission', function (): void {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findByName('database-backup.view', 'web'));
    Sanctum::actingAs($viewer);
    $backup = DatabaseBackup::create([
        'type' => 'manual',
        'status' => 'verified',
        'storage_disk' => 'cloudflare-r2-private',
        'object_key' => 'database-backups/test/private-download.amsbackup',
        'file_name' => 'private-download.amsbackup',
        'database_driver' => 'pgsql',
        'size_bytes' => 50,
        'sha256' => hash('sha256', 'archive'),
        'verified_at' => now(),
        'created_by' => $viewer->id,
    ]);

    $this->getJson("/api/v1/admin/database/backups/{$backup->id}/download")->assertForbidden();
});

it('downloads a verified archive only after checking its stored size and checksum', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-backup.download', 'web'));
    Sanctum::actingAs($operator);
    Storage::fake('cloudflare-r2-private');
    $objectKey = 'database-backups/test/download.amsbackup';
    $contents = 'encrypted database backup';
    Storage::disk('cloudflare-r2-private')->put($objectKey, $contents);
    $backup = DatabaseBackup::create([
        'type' => 'manual',
        'status' => 'verified',
        'storage_disk' => 'cloudflare-r2-private',
        'object_key' => $objectKey,
        'file_name' => 'download.amsbackup',
        'database_driver' => 'pgsql',
        'size_bytes' => strlen($contents),
        'sha256' => hash('sha256', $contents),
        'verified_at' => now(),
        'created_by' => $operator->id,
    ]);

    $response = $this->get("/api/v1/admin/database/backups/{$backup->id}/download")
        ->assertOk()
        ->assertHeader('content-type', 'application/octet-stream');

    expect($response->streamedContent())->toBe($contents);
    $this->assertDatabaseHas('database_maintenance_logs', [
        'action' => 'database_backup.download',
        'status' => 'success',
        'triggered_by' => $operator->id,
    ]);
});

it('removes a backup archive manually while preserving its index and history', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo([
        Permission::findByName('database-backup.delete', 'web'),
        Permission::findByName('database-backup.view', 'web'),
    ]);
    Sanctum::actingAs($operator);
    Storage::fake('cloudflare-r2-private');
    $objectKey = 'database-backups/test/delete.amsbackup';
    Storage::disk('cloudflare-r2-private')->put($objectKey, 'encrypted database backup');
    $backup = DatabaseBackup::create([
        'type' => 'manual',
        'status' => 'verified',
        'storage_disk' => 'cloudflare-r2-private',
        'object_key' => $objectKey,
        'file_name' => 'delete.amsbackup',
        'database_driver' => 'pgsql',
        'size_bytes' => 25,
        'sha256' => hash('sha256', 'encrypted database backup'),
        'verified_at' => now(),
        'created_by' => $operator->id,
    ]);

    $this->deleteJson("/api/v1/admin/database/backups/{$backup->id}", [
        'confirmation' => "DELETE {$backup->id}",
    ])->assertOk();

    Storage::disk('cloudflare-r2-private')->assertMissing($objectKey);
    expect($backup->fresh()->status)->toBe('deleted')
        ->and($backup->fresh()->deleted_at)->not->toBeNull();
    $this->getJson('/api/v1/admin/database/backups')
        ->assertOk()
        ->assertJsonPath('data.backups.0.id', $backup->id)
        ->assertJsonPath('data.backups.0.status', 'deleted')
        ->assertJsonPath('data.history.0.action', 'database_backup.delete');
});

it('creates a verified recovery point before an atomic PostgreSQL restore', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-backup.restore', 'web'));
    Sanctum::actingAs($operator);
    $key = random_bytes(32);
    $encodedKey = base64_encode($key);
    config([
        'database-backups.connection' => 'backup-test',
        'database-backups.disk' => 'cloudflare-r2-private',
        'database-backups.encryption_key' => $encodedKey,
        'database-backups.pg_dump_binary' => 'pg_dump',
        'database-backups.pg_restore_binary' => 'pg_restore',
        'database.connections.backup-test' => [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => 5432,
            'database' => 'ams_test',
            'username' => 'ams_test',
            'password' => 'private-test-password',
        ],
    ]);
    Storage::fake('cloudflare-r2-private');

    $plainPath = tempnam(sys_get_temp_dir(), 'ams-backup-fixture-');
    $encryptedPath = tempnam(sys_get_temp_dir(), 'ams-backup-fixture-encrypted-');
    file_put_contents($plainPath, 'selected PostgreSQL archive fixture');
    app(DatabaseBackupCipher::class)->encryptFile($plainPath, $encryptedPath, $key);
    $objectKey = 'database-backups/test/source.amsbackup';
    $stream = fopen($encryptedPath, 'rb');
    Storage::disk('cloudflare-r2-private')->put($objectKey, $stream);
    fclose($stream);
    $backup = DatabaseBackup::create([
        'type' => 'manual',
        'status' => 'verified',
        'storage_disk' => 'cloudflare-r2-private',
        'object_key' => $objectKey,
        'file_name' => 'source.amsbackup',
        'database_driver' => 'pgsql',
        'size_bytes' => filesize($encryptedPath),
        'sha256' => hash_file('sha256', $encryptedPath),
        'verified_at' => now(),
        'created_by' => $operator->id,
    ]);
    unlink($plainPath);
    unlink($encryptedPath);

    $runner = Mockery::mock(DatabaseBackupProcessRunner::class);
    $runner->shouldReceive('run')->times(4)->andReturnUsing(
        function (array $command): void {
            if (in_array('--list', $command, true)) {
                $fileArgument = collect($command)->first(fn (string $argument): bool => str_starts_with($argument, '--file='));
                file_put_contents(substr($fileArgument, strlen('--file=')), 'valid archive table of contents');

                return;
            }

            if (in_array('--single-transaction', $command, true)) {
                expect($command)->toContain('--exit-on-error');

                return;
            }

            $fileArgument = collect($command)->first(fn (string $argument): bool => str_starts_with($argument, '--file='));
            file_put_contents(substr($fileArgument, strlen('--file=')), 'pre-restore archive fixture');
        }
    );
    app()->instance(DatabaseBackupProcessRunner::class, $runner);

    $response = $this->postJson("/api/v1/admin/database/backups/{$backup->id}/restore", [
        'confirmation' => "RESTORE {$backup->id}",
    ])->assertOk()->assertJsonPath('data.backup_id', $backup->id);

    $recoveryBackup = DatabaseBackup::query()->findOrFail($response->json('data.recovery_backup_id'));
    expect($recoveryBackup->type)->toBe('pre_restore')
        ->and($recoveryBackup->source_backup_id)->toBe($backup->id)
        ->and($recoveryBackup->status)->toBe('verified');
});

it('keeps the verified recovery point and reports a sanitized error when restore fails', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('database-backup.restore', 'web'));
    Sanctum::actingAs($operator);
    $key = random_bytes(32);
    config([
        'database-backups.connection' => 'backup-test',
        'database-backups.disk' => 'cloudflare-r2-private',
        'database-backups.encryption_key' => base64_encode($key),
        'database-backups.pg_dump_binary' => 'pg_dump',
        'database-backups.pg_restore_binary' => 'pg_restore',
        'database.connections.backup-test' => [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => 5432,
            'database' => 'ams_test',
            'username' => 'ams_test',
            'password' => 'private-test-password',
        ],
    ]);
    Storage::fake('cloudflare-r2-private');
    $plainPath = tempnam(sys_get_temp_dir(), 'ams-backup-fixture-');
    $encryptedPath = tempnam(sys_get_temp_dir(), 'ams-backup-fixture-encrypted-');
    file_put_contents($plainPath, 'selected PostgreSQL archive fixture');
    app(DatabaseBackupCipher::class)->encryptFile($plainPath, $encryptedPath, $key);
    $objectKey = 'database-backups/test/source-failure.amsbackup';
    $stream = fopen($encryptedPath, 'rb');
    Storage::disk('cloudflare-r2-private')->put($objectKey, $stream);
    fclose($stream);
    $backup = DatabaseBackup::create([
        'type' => 'manual',
        'status' => 'verified',
        'storage_disk' => 'cloudflare-r2-private',
        'object_key' => $objectKey,
        'file_name' => 'source-failure.amsbackup',
        'database_driver' => 'pgsql',
        'size_bytes' => filesize($encryptedPath),
        'sha256' => hash_file('sha256', $encryptedPath),
        'verified_at' => now(),
        'created_by' => $operator->id,
    ]);
    unlink($plainPath);
    unlink($encryptedPath);

    $runner = Mockery::mock(DatabaseBackupProcessRunner::class);
    $runner->shouldReceive('run')->times(4)->andReturnUsing(
        function (array $command): void {
            if (in_array('--single-transaction', $command, true)) {
                throw new RuntimeException('private database connection detail');
            }
            if (in_array('--list', $command, true)) {
                $fileArgument = collect($command)->first(fn (string $argument): bool => str_starts_with($argument, '--file='));
                file_put_contents(substr($fileArgument, strlen('--file=')), 'valid archive table of contents');

                return;
            }
            $fileArgument = collect($command)->first(fn (string $argument): bool => str_starts_with($argument, '--file='));
            file_put_contents(substr($fileArgument, strlen('--file=')), 'pre-restore archive fixture');
        }
    );
    app()->instance(DatabaseBackupProcessRunner::class, $runner);

    $this->postJson("/api/v1/admin/database/backups/{$backup->id}/restore", [
        'confirmation' => "RESTORE {$backup->id}",
    ])->assertServerError()
        ->assertJsonMissing(['message' => 'private database connection detail']);

    $recoveryBackup = DatabaseBackup::query()
        ->where('type', 'pre_restore')
        ->where('source_backup_id', $backup->id)
        ->sole();
    expect($recoveryBackup->type)->toBe('pre_restore')
        ->and($recoveryBackup->status)->toBe('verified');
    $this->assertDatabaseHas('database_maintenance_logs', [
        'action' => 'database_backup.restore',
        'status' => 'failed',
        'triggered_by' => $operator->id,
    ]);
});
