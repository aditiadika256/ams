<?php

namespace App\Domain\System;

use App\Actions\Programs\RotateProgramCatalogCache;
use App\Models\ColorPalette;
use App\Models\DatabaseMaintenanceLog;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DatabaseManagerService
{
    private const POSTGRES_MAINTENANCE_LOCK = 2027010201;

    private const CORE_TABLES = [
        'users',
        'programs',
        'program_accesses',
        'questions',
        'exam_packages',
        'exam_attempts',
        'exam_item_responses',
        'wallets',
        'wallet_transactions',
        'wallet_holds',
        'point_wallets',
        'physical_rooms',
        'proctor_logs',
    ];

    public function __construct(
        private readonly RotateProgramCatalogCache $rotateProgramCatalogCache,
    ) {}

    public function metrics(): array
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $startedAt = hrtime(true);
        $connection->selectOne('SELECT 1 AS connected');

        $engine = match ($driver) {
            'pgsql' => 'PostgreSQL',
            'mysql' => 'MySQL',
            'sqlite' => 'SQLite',
            'sqlsrv' => 'SQL Server',
            default => 'Database',
        };

        $tables = $driver === 'pgsql'
            ? $this->postgresTableMetrics()
            : $this->coreTableMetrics();

        return [
            'engine' => $engine,
            'connection' => [
                'status' => 'connected',
                'latency_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            ],
            'maintenance_supported' => $driver === 'pgsql',
            'tables' => $tables,
            'recent_logs' => DatabaseMaintenanceLog::with('triggeredUser:id,name')
                ->latest()
                ->limit(10)
                ->get(),
            'timestamp' => now()->toIso8601String(),
        ];
    }

    public function execute(string $action, int $userId): array
    {
        $lock = Cache::lock('database-manager:maintenance', 3600);

        if (! $lock->get()) {
            return $this->recordResult(
                $action,
                $userId,
                'failed',
                ['error' => 'Another database maintenance action is already running.'],
                0,
                409,
            );
        }

        $startedAt = hrtime(true);

        try {
            if ($action === 'clear_cache') {
                $output = $this->clearApplicationCache();
            } else {
                $connection = DB::connection();

                if ($connection->getDriverName() !== 'pgsql') {
                    return $this->recordResult(
                        $action,
                        $userId,
                        'failed',
                        ['error' => 'This maintenance action requires PostgreSQL.'],
                        (int) round((hrtime(true) - $startedAt) / 1_000_000),
                        422,
                    );
                }

                if ((int) $connection->scalar(
                    'SELECT CASE WHEN pg_try_advisory_lock(?) THEN 1 ELSE 0 END',
                    [self::POSTGRES_MAINTENANCE_LOCK],
                ) !== 1) {
                    return $this->recordResult(
                        $action,
                        $userId,
                        'failed',
                        ['error' => 'Another PostgreSQL maintenance action is already running.'],
                        (int) round((hrtime(true) - $startedAt) / 1_000_000),
                        409,
                    );
                }

                try {
                    $output = match ($action) {
                        'reindex_transactions' => $this->runPostgresStatement(
                            $connection,
                            'REINDEX TABLE CONCURRENTLY "wallet_transactions"',
                            'Transaction table indexes were reindexed concurrently.',
                        ),
                        'vacuum_analyze' => $this->runPostgresStatement(
                            $connection,
                            'VACUUM (ANALYZE) "wallet_transactions"',
                            'Transaction table statistics were refreshed.',
                        ),
                    };
                } finally {
                    $released = (int) $connection->scalar(
                        'SELECT CASE WHEN pg_advisory_unlock(?) THEN 1 ELSE 0 END',
                        [self::POSTGRES_MAINTENANCE_LOCK],
                    );
                    if ($released !== 1) {
                        throw new RuntimeException('Unable to release PostgreSQL maintenance lock.');
                    }
                }
            }

            return $this->recordResult(
                $action,
                $userId,
                'success',
                $output,
                (int) round((hrtime(true) - $startedAt) / 1_000_000),
                200,
            );
        } catch (Throwable $exception) {
            Log::error('Database maintenance action failed.', [
                'action' => $action,
                'exception' => $exception,
            ]);

            return $this->recordResult(
                $action,
                $userId,
                'failed',
                ['error' => 'Aksi pemeliharaan gagal dijalankan.'],
                (int) round((hrtime(true) - $startedAt) / 1_000_000),
                500,
            );
        } finally {
            $lock->release();
        }
    }

    private function postgresTableMetrics(): array
    {
        $tables = DB::select(
            <<<'SQL'
                SELECT
                    stats.relname AS table_name,
                    GREATEST(stats.n_live_tup, 0)::bigint AS row_count,
                    pg_total_relation_size(class.oid)::bigint AS size_bytes,
                    GREATEST(stats.n_mod_since_analyze, 0)::bigint AS changes_since_analyze,
                    GREATEST(stats.last_analyze, stats.last_autoanalyze) AS last_analyzed_at
                FROM pg_stat_user_tables AS stats
                JOIN pg_class AS class ON class.relname = stats.relname
                JOIN pg_namespace AS namespace
                    ON namespace.oid = class.relnamespace
                    AND namespace.nspname = stats.schemaname
                WHERE stats.schemaname = current_schema()
                ORDER BY stats.relname
            SQL
        );

        return array_map(static fn (object $table): array => [
            'table_name' => (string) $table->table_name,
            'row_count' => (int) $table->row_count,
            'row_count_estimated' => true,
            'size_bytes' => (int) $table->size_bytes,
            'changes_since_analyze' => (int) $table->changes_since_analyze,
            'last_analyzed_at' => $table->last_analyzed_at,
            'status' => 'HEALTHY',
        ], $tables);
    }

    private function coreTableMetrics(): array
    {
        return collect(self::CORE_TABLES)
            ->map(function (string $table): array {
                if (! Schema::hasTable($table)) {
                    return [
                        'table_name' => $table,
                        'row_count' => null,
                        'row_count_estimated' => false,
                        'size_bytes' => null,
                        'status' => 'UNAVAILABLE',
                    ];
                }

                return [
                    'table_name' => $table,
                    'row_count' => DB::table($table)->count(),
                    'row_count_estimated' => false,
                    'size_bytes' => null,
                    'status' => 'HEALTHY',
                ];
            })
            ->all();
    }

    private function clearApplicationCache(): array
    {
        if (! Cache::forever('menus:cache_version', Str::uuid()->toString())) {
            throw new RuntimeException('Unable to invalidate the menu cache.');
        }
        if (! $this->rotateProgramCatalogCache->handle()) {
            throw new RuntimeException('Unable to invalidate the program catalog cache.');
        }
        if (! Cache::forever('mentors:index:version', (int) Cache::get('mentors:index:version', 1) + 1)) {
            throw new RuntimeException('Unable to invalidate the mentor cache.');
        }
        Cache::forget(ColorPalette::ACTIVE_CACHE_KEY);

        return [
            'message' => 'Application menu, program, mentor, and theme caches were invalidated.',
        ];
    }

    private function runPostgresStatement(Connection $connection, string $statement, string $message): array
    {
        $connection->statement($statement);

        return ['message' => $message];
    }

    private function recordResult(
        string $action,
        int $userId,
        string $status,
        array $output,
        int $durationMs,
        int $httpStatus,
    ): array {
        $log = DatabaseMaintenanceLog::create([
            'action' => $action,
            'execution_time_ms' => $durationMs,
            'status' => $status,
            'output_details' => $output,
            'triggered_by' => $userId,
            'row_status' => 1,
        ]);

        $succeeded = $status === 'success';

        return [
            'http_status' => $httpStatus,
            'success' => $succeeded,
            'message' => $succeeded
                ? "Maintenance action '{$action}' executed in {$durationMs} ms"
                : ($output['error'] ?? "Maintenance action '{$action}' failed."),
            'data' => $log,
        ];
    }
}
