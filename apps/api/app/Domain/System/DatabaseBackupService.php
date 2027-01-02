<?php

namespace App\Domain\System;

use App\Models\DatabaseBackup;
use App\Models\DatabaseMaintenanceLog;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class DatabaseBackupService
{
    public function __construct(
        private readonly DatabaseBackupCipher $cipher,
        private readonly DatabaseBackupProcessRunner $processRunner,
    ) {}

    public function index(): array
    {
        return [
            'backups' => DatabaseBackup::query()
                ->with('createdBy:id,name')
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (DatabaseBackup $backup): array => [
                    'id' => $backup->id,
                    'type' => $backup->type,
                    'status' => $backup->status,
                    'file_name' => $backup->file_name,
                    'database_driver' => $backup->database_driver,
                    'size_bytes' => $backup->size_bytes,
                    'sha256' => $backup->sha256,
                    'verified_at' => $backup->verified_at?->toIso8601String(),
                    'deleted_at' => $backup->deleted_at?->toIso8601String(),
                    'created_at' => $backup->created_at?->toIso8601String(),
                    'created_by' => $backup->createdBy ? [
                        'id' => $backup->createdBy->id,
                        'name' => $backup->createdBy->name,
                    ] : null,
                    'source_backup_id' => $backup->source_backup_id,
                ])
                ->all(),
            'history' => DatabaseMaintenanceLog::query()
                ->with('triggeredUser:id,name')
                ->whereIn('action', [
                    'database_backup.create',
                    'database_backup.download',
                    'database_backup.restore',
                    'database_backup.delete',
                ])
                ->latest()
                ->limit(50)
                ->get(),
            'engine' => $this->connection()->getDriverName(),
        ];
    }

    public function create(
        int $userId,
        string $type = 'manual',
        ?int $sourceBackupId = null,
        bool $acquireLock = true,
    ): DatabaseBackup {
        $connection = $this->connection();
        if ($connection->getDriverName() !== 'pgsql') {
            throw new DatabaseBackupException('Backup saat ini hanya mendukung PostgreSQL.', 422);
        }

        $key = $this->encryptionKey();
        $lock = Cache::lock('database-backup:operation', 21_600);
        if ($acquireLock && ! $lock->get()) {
            throw new DatabaseBackupException('Operasi backup database lain sedang berjalan.', 409);
        }

        $id = (string) Str::uuid();
        $objectKey = 'database-backups/'.now()->format('Y/m')."/{$id}.amsbackup";
        $diskName = (string) config('database-backups.disk');
        $startedAt = hrtime(true);
        $backup = null;
        $uploaded = false;
        $temporaryPaths = [];

        try {
            $backup = DatabaseBackup::create([
                'type' => $type,
                'status' => 'pending',
                'storage_disk' => $diskName,
                'object_key' => $objectKey,
                'file_name' => 'ams-database-'.$type.'-'.now()->format('Ymd-His').'-'.$id.'.amsbackup',
                'database_driver' => 'pgsql',
                'created_by' => $userId,
                'source_backup_id' => $sourceBackupId,
            ]);

            $dumpPath = $this->temporaryFile($temporaryPaths);
            $encryptedPath = $this->temporaryFile($temporaryPaths);
            $readbackPath = $this->temporaryFile($temporaryPaths);
            $verifiedDumpPath = $this->temporaryFile($temporaryPaths);
            $tocPath = $this->temporaryFile($temporaryPaths);

            $this->processRunner->run(
                $this->pgDumpCommand($connection, $dumpPath),
                $this->processEnvironment($connection),
                (int) config('database-backups.timeout_seconds', 3600),
            );
            $this->cipher->encryptFile($dumpPath, $encryptedPath, $key);
            $sizeBytes = filesize($encryptedPath);
            $checksum = hash_file('sha256', $encryptedPath);

            if ($sizeBytes === false || $sizeBytes === 0 || $checksum === false) {
                throw new \RuntimeException('Unable to calculate database backup integrity metadata.');
            }

            $disk = Storage::disk($diskName);
            $encryptedStream = fopen($encryptedPath, 'rb');
            if ($encryptedStream === false) {
                throw new \RuntimeException('Unable to read encrypted database backup.');
            }
            try {
                if (! $disk->put($objectKey, $encryptedStream)) {
                    throw new \RuntimeException('Unable to store encrypted database backup.');
                }
                $uploaded = true;
            } finally {
                fclose($encryptedStream);
            }

            $this->copyStoredFile($disk, $objectKey, $readbackPath);
            if (filesize($readbackPath) !== $sizeBytes || hash_file('sha256', $readbackPath) !== $checksum) {
                throw new \RuntimeException('Stored database backup failed its integrity check.');
            }

            $this->cipher->decryptFile($readbackPath, $verifiedDumpPath, $key);
            $this->processRunner->run([
                (string) config('database-backups.pg_restore_binary', 'pg_restore'),
                '--list',
                '--file='.$tocPath,
                $verifiedDumpPath,
            ], [], (int) config('database-backups.timeout_seconds', 3600));
            if (filesize($tocPath) === false || filesize($tocPath) === 0) {
                throw new \RuntimeException('Database backup archive validation returned no contents.');
            }

            $backup->update([
                'status' => 'verified',
                'size_bytes' => $sizeBytes,
                'sha256' => $checksum,
                'verified_at' => now(),
            ]);
            $this->recordHistory($backup, 'database_backup.create', 'success', $startedAt);

            return $backup->fresh('createdBy') ?? $backup;
        } catch (Throwable $exception) {
            if ($backup !== null && $uploaded) {
                $this->deleteStoredFile($backup->storage_disk, $backup->object_key);
            }

            if ($backup !== null) {
                $backup->update(['status' => 'failed']);
                $this->recordHistory($backup, 'database_backup.create', 'failed', $startedAt);
            }
            Log::error('Database backup creation failed.', [
                'backup_id' => $backup?->id,
                'exception' => $exception,
            ]);

            throw new DatabaseBackupException(
                'Backup gagal dibuat atau tidak lolos verifikasi. Detail dicatat di server.',
                500,
                $exception,
            );
        } finally {
            $this->removeTemporaryFiles($temporaryPaths);
            if ($acquireLock) {
                $lock->release();
            }
        }
    }

    public function prepareDownload(DatabaseBackup $backup, int $userId): string
    {
        $this->assertVerified($backup);
        $temporaryPaths = [];
        $path = $this->temporaryFile($temporaryPaths);

        try {
            $this->copyStoredFile(Storage::disk($backup->storage_disk), $backup->object_key, $path);
            if (
                filesize($path) !== $backup->size_bytes
                || hash_file('sha256', $path) !== $backup->sha256
            ) {
                throw new \RuntimeException('Stored database backup checksum does not match.');
            }

            $this->recordHistory($backup, 'database_backup.download', 'success', hrtime(true), [], $userId);

            return $path;
        } catch (Throwable $exception) {
            $this->removeTemporaryFiles($temporaryPaths);
            $this->recordHistory($backup, 'database_backup.download', 'failed', hrtime(true), [], $userId);
            Log::error('Database backup download verification failed.', [
                'backup_id' => $backup->id,
                'exception' => $exception,
            ]);

            throw new DatabaseBackupException(
                'Backup tidak tersedia atau gagal diverifikasi.',
                422,
                $exception,
            );
        }
    }

    public function delete(DatabaseBackup $backup, int $userId): void
    {
        if ($backup->deleted_at !== null) {
            throw new DatabaseBackupException('Backup ini sudah dihapus.', 404);
        }

        $lock = Cache::lock('database-backup:operation', 21_600);
        if (! $lock->get()) {
            throw new DatabaseBackupException('Operasi backup database lain sedang berjalan.', 409);
        }

        $startedAt = hrtime(true);
        try {
            if (! Storage::disk($backup->storage_disk)->delete($backup->object_key)) {
                throw new \RuntimeException('Unable to delete stored database backup.');
            }

            $backup->update([
                'status' => 'deleted',
                'deleted_at' => now(),
            ]);
            $this->recordHistory($backup, 'database_backup.delete', 'success', $startedAt, [
                'deleted_by' => $userId,
            ], $userId);
        } catch (Throwable $exception) {
            $this->recordHistory($backup, 'database_backup.delete', 'failed', $startedAt, [
                'deleted_by' => $userId,
            ], $userId);
            Log::error('Database backup deletion failed.', [
                'backup_id' => $backup->id,
                'exception' => $exception,
            ]);

            throw new DatabaseBackupException(
                'Backup gagal dihapus. Detail dicatat di server.',
                500,
                $exception,
            );
        } finally {
            $lock->release();
        }
    }

    public function restore(DatabaseBackup $backup, int $userId): array
    {
        $this->assertVerified($backup);
        $connection = $this->connection();
        if ($connection->getDriverName() !== 'pgsql') {
            throw new DatabaseBackupException('Pemulihan saat ini hanya mendukung PostgreSQL.', 422);
        }
        $key = $this->encryptionKey();

        $lock = Cache::lock('database-backup:operation', 21_600);
        if (! $lock->get()) {
            throw new DatabaseBackupException('Operasi backup database lain sedang berjalan.', 409);
        }

        $startedAt = hrtime(true);
        $temporaryPaths = [];
        $recoveryBackup = null;
        try {
            $recoveryBackup = $this->create($userId, 'pre_restore', $backup->id, false);
            $encryptedPath = $this->temporaryFile($temporaryPaths);
            $dumpPath = $this->temporaryFile($temporaryPaths);
            $tocPath = $this->temporaryFile($temporaryPaths);
            $this->copyStoredFile(Storage::disk($backup->storage_disk), $backup->object_key, $encryptedPath);

            if (
                filesize($encryptedPath) !== $backup->size_bytes
                || hash_file('sha256', $encryptedPath) !== $backup->sha256
            ) {
                throw new \RuntimeException('Selected database backup checksum does not match.');
            }

            $this->cipher->decryptFile($encryptedPath, $dumpPath, $key);
            $this->processRunner->run([
                (string) config('database-backups.pg_restore_binary', 'pg_restore'),
                '--list',
                '--file='.$tocPath,
                $dumpPath,
            ], [], (int) config('database-backups.timeout_seconds', 3600));
            if (filesize($tocPath) === false || filesize($tocPath) === 0) {
                throw new \RuntimeException('Selected database archive failed validation.');
            }

            $this->processRunner->run(
                $this->pgRestoreCommand($connection, $dumpPath),
                $this->processEnvironment($connection),
                (int) config('database-backups.timeout_seconds', 3600),
            );

            $this->recordHistory($backup, 'database_backup.restore', 'success', $startedAt, [
                'restored_by' => $userId,
                'recovery_backup_id' => $recoveryBackup->id,
            ], $userId);

            return [
                'backup_id' => $backup->id,
                'recovery_backup_id' => $recoveryBackup->id,
            ];
        } catch (Throwable $exception) {
            $this->recordHistory($backup, 'database_backup.restore', 'failed', $startedAt, [
                'restored_by' => $userId,
                'recovery_backup_id' => $recoveryBackup?->id,
            ], $userId);
            Log::error('Database backup restore failed.', [
                'backup_id' => $backup->id,
                'recovery_backup_id' => $recoveryBackup?->id,
                'exception' => $exception,
            ]);

            throw new DatabaseBackupException(
                'Restore gagal; perubahan PostgreSQL dibatalkan dan snapshot pra-restore tetap tersimpan.',
                500,
                $exception,
            );
        } finally {
            $this->removeTemporaryFiles($temporaryPaths);
            $lock->release();
        }
    }

    private function connection(): Connection
    {
        $connectionName = config('database-backups.connection');

        return DB::connection(is_string($connectionName) && $connectionName !== '' ? $connectionName : null);
    }

    private function encryptionKey(): string
    {
        $encodedKey = config('database-backups.encryption_key');
        $key = is_string($encodedKey) ? base64_decode($encodedKey, true) : false;

        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new DatabaseBackupException('Konfigurasi kunci enkripsi backup belum valid.', 503);
        }

        return $key;
    }

    private function pgDumpCommand(Connection $connection, string $dumpPath): array
    {
        $configuration = $connection->getConfig();
        $command = [
            (string) config('database-backups.pg_dump_binary', 'pg_dump'),
            '--format=custom',
            '--no-owner',
            '--no-acl',
            '--exclude-table=database_backups',
            '--exclude-table=database_maintenance_logs',
            '--file='.$dumpPath,
        ];

        foreach ([
            'host' => '--host',
            'port' => '--port',
            'username' => '--username',
            'database' => '--dbname',
        ] as $key => $option) {
            if (isset($configuration[$key]) && $configuration[$key] !== '') {
                $command[] = $option;
                $command[] = (string) $configuration[$key];
            }
        }

        return $command;
    }

    private function pgRestoreCommand(Connection $connection, string $dumpPath): array
    {
        $configuration = $connection->getConfig();
        $command = [
            (string) config('database-backups.pg_restore_binary', 'pg_restore'),
            '--clean',
            '--if-exists',
            '--no-owner',
            '--no-acl',
            '--single-transaction',
            '--exit-on-error',
        ];

        foreach ([
            'host' => '--host',
            'port' => '--port',
            'username' => '--username',
            'database' => '--dbname',
        ] as $key => $option) {
            if (isset($configuration[$key]) && $configuration[$key] !== '') {
                $command[] = $option;
                $command[] = (string) $configuration[$key];
            }
        }
        $command[] = $dumpPath;

        return $command;
    }

    private function processEnvironment(Connection $connection): array
    {
        $configuration = $connection->getConfig();

        return ['PGPASSWORD' => $configuration['password'] ?? null];
    }

    private function temporaryFile(array &$temporaryPaths): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ams-database-backup-');
        if ($path === false) {
            throw new \RuntimeException('Unable to create a temporary database backup file.');
        }

        $temporaryPaths[] = $path;

        return $path;
    }

    private function copyStoredFile(Filesystem $disk, string $objectKey, string $targetPath): void
    {
        $source = $disk->readStream($objectKey);
        if (! is_resource($source)) {
            throw new \RuntimeException('Unable to read stored database backup for verification.');
        }

        $target = fopen($targetPath, 'wb');
        if ($target === false) {
            fclose($source);
            throw new \RuntimeException('Unable to create backup verification file.');
        }

        try {
            if (stream_copy_to_stream($source, $target) === false) {
                throw new \RuntimeException('Unable to verify stored database backup.');
            }
        } finally {
            fclose($source);
            fclose($target);
        }
    }

    private function deleteStoredFile(string $diskName, string $objectKey): void
    {
        try {
            if (! Storage::disk($diskName)->delete($objectKey)) {
                Log::warning('Failed to remove an unverified database backup object.', [
                    'object_key' => $objectKey,
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('Failed to remove an unverified database backup object.', [
                'object_key' => $objectKey,
                'exception' => $exception,
            ]);
        }
    }

    private function removeTemporaryFiles(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_file($path) && ! unlink($path)) {
                Log::warning('Unable to remove a temporary database backup file.');
            }
        }
    }

    private function assertVerified(DatabaseBackup $backup): void
    {
        if ($backup->status !== 'verified' || $backup->deleted_at !== null || ! $backup->sha256) {
            throw new DatabaseBackupException('Hanya backup terverifikasi yang tersedia untuk aksi ini.', 422);
        }
    }

    private function recordHistory(
        DatabaseBackup $backup,
        string $action,
        string $status,
        int $startedAt,
        array $extraDetails = [],
        ?int $actorId = null,
    ): void {
        DatabaseMaintenanceLog::create([
            'action' => $action,
            'execution_time_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            'status' => $status,
            'output_details' => [
                'database_backup_id' => $backup->id,
                'file_name' => $backup->file_name,
                'size_bytes' => $backup->size_bytes,
                'sha256' => $backup->sha256,
                'message' => match ($action) {
                    'database_backup.create' => $status === 'success'
                        ? 'Database backup verified and stored.'
                        : 'Database backup creation failed.',
                    'database_backup.download' => $status === 'success'
                        ? 'Verified database backup downloaded.'
                        : 'Database backup download verification failed.',
                    'database_backup.restore' => $status === 'success'
                        ? 'Database backup restored.'
                        : 'Database backup restore failed.',
                    'database_backup.delete' => $status === 'success'
                        ? 'Database backup archive deleted.'
                        : 'Database backup archive deletion failed.',
                    default => 'Database backup operation recorded.',
                },
                ...$extraDetails,
            ],
            'triggered_by' => $actorId ?? $backup->created_by,
            'row_status' => 1,
        ]);
    }
}
