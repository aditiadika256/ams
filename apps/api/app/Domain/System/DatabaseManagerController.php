<?php

namespace App\Domain\System;

use App\Http\Controllers\Controller;
use App\Models\DatabaseMaintenanceLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'System - Database Manager',
    description: 'Endpoints for database health checks, maintenance actions, cache purges, and snapshot logs'
)]
class DatabaseManagerController extends Controller
{
    #[OA\Get(
        path: '/api/v1/admin/database/metrics',
        summary: 'Get database tables health metrics and size overview',
        tags: ['System - Database Manager'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Metrics retrieved successfully'),
        ]
    )]
    public function metrics(Request $request): JsonResponse
    {
        $connectionName = config('database.default');
        $engine = match (config("database.connections.{$connectionName}.driver")) {
            'pgsql' => 'PostgreSQL',
            'mysql' => 'MySQL',
            'sqlite' => 'SQLite',
            'sqlsrv' => 'SQL Server',
            default => 'Database',
        };

        $tables = [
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

        $tableStats = [];
        foreach ($tables as $t) {
            try {
                $count = DB::table($t)->count();
                $tableStats[] = [
                    'table_name' => $t,
                    'row_count' => $count,
                    'status' => 'HEALTHY',
                ];
            } catch (\Exception $e) {
                $tableStats[] = [
                    'table_name' => $t,
                    'row_count' => 0,
                    'status' => 'UNAVAILABLE',
                ];
            }
        }

        $logs = DatabaseMaintenanceLog::with('triggeredUser:id,name')
            ->latest()
            ->limit(10)
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Database metrics retrieved successfully',
            'data' => [
                'engine' => $engine,
                'tables' => $tableStats,
                'recent_logs' => $logs,
                'timestamp' => now()->toIso8601String(),
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/database/execute',
        summary: 'Clear application cache',
        tags: ['System - Database Manager'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['action'],
                properties: [
                    new OA\Property(property: 'action', type: 'string', enum: ['clear_cache']),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Application cache cleared'),
            new OA\Response(response: 500, description: 'Maintenance action failed'),
        ]
    )]
    public function executeAction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => 'required|string|in:clear_cache',
        ]);

        $action = $validated['action'];

        $startTime = microtime(true);
        $output = [];
        $status = 'success';

        try {
            switch ($action) {
                case 'clear_cache':
                    Cache::flush();
                    $output = ['message' => 'Application and Redis cache flushed successfully.'];
                    break;
            }
        } catch (\Exception $e) {
            $status = 'failed';
            $output = ['error' => 'Aksi pemeliharaan gagal dijalankan.'];
            Log::error('Database maintenance action failed.', [
                'action' => $action,
                'exception' => $e,
            ]);
        }

        $durationMs = (int) round((microtime(true) - $startTime) * 1000);

        $log = DatabaseMaintenanceLog::create([
            'action' => $action,
            'execution_time_ms' => $durationMs,
            'status' => $status,
            'output_details' => $output,
            'triggered_by' => $request->user()->id,
            'row_status' => 1,
        ]);

        $succeeded = $status === 'success';

        return response()->json([
            'success' => $succeeded,
            'message' => $succeeded
                ? "Maintenance action '{$action}' executed in {$durationMs} ms"
                : "Maintenance action '{$action}' failed.",
            'data' => $log,
        ], $succeeded ? 200 : 500);
    }
}
