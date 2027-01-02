<?php

namespace App\Domain\System;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'System - Database Manager',
    description: 'Database metrics, allowlisted maintenance actions, and maintenance logs'
)]
class DatabaseManagerController extends Controller
{
    public function __construct(
        private readonly DatabaseManagerService $databaseManager,
    ) {}

    #[OA\Get(
        path: '/api/v1/admin/database/metrics',
        summary: 'Get database tables health metrics and size overview',
        tags: ['System - Database Manager'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Metrics retrieved successfully'),
        ]
    )]
    public function metrics(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Database metrics retrieved successfully',
            'data' => $this->databaseManager->metrics(),
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/database/execute',
        summary: 'Run an allowlisted database maintenance action',
        tags: ['System - Database Manager'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['action'],
                properties: [
                    new OA\Property(
                        property: 'action',
                        type: 'string',
                        enum: ['clear_cache', 'reindex_transactions', 'vacuum_analyze'],
                    ),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Maintenance action completed'),
            new OA\Response(response: 409, description: 'Another maintenance action is running'),
            new OA\Response(response: 422, description: 'Action is unsupported for the configured database'),
            new OA\Response(response: 500, description: 'Maintenance action failed'),
        ]
    )]
    public function executeAction(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => 'required|string|in:clear_cache,reindex_transactions,vacuum_analyze',
        ]);

        $result = $this->databaseManager->execute($validated['action'], $request->user()->id);
        $status = $result['http_status'];
        unset($result['http_status']);

        return response()->json($result, $status);
    }
}
