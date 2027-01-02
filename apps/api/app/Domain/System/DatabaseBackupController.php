<?php

namespace App\Domain\System;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DatabaseSpreadsheetImportRequest;
use App\Models\DatabaseBackup;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[OA\Tag(
    name: 'System - Database Backup',
    description: 'Private database backup archives, restore points, and editable spreadsheet transfers'
)]
class DatabaseBackupController extends Controller
{
    public function __construct(
        private readonly DatabaseBackupService $databaseBackup,
        private readonly DatabaseSpreadsheetService $databaseSpreadsheet,
    ) {}

    #[OA\Get(
        path: '/api/v1/admin/database/backups',
        summary: 'List backup index and recent backup history',
        tags: ['System - Database Backup'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Backup index retrieved'),
            new OA\Response(response: 403, description: 'Backup view permission required'),
        ]
    )]
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Database backup index retrieved successfully',
            'data' => $this->databaseBackup->index(),
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/database/backups',
        summary: 'Create and verify an encrypted PostgreSQL database backup',
        tags: ['System - Database Backup'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['confirmation'],
                properties: [
                    new OA\Property(property: 'confirmation', type: 'string', example: 'CREATE BACKUP'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Backup created and verified'),
            new OA\Response(response: 409, description: 'Another backup operation is running'),
            new OA\Response(response: 422, description: 'Configured database is unsupported'),
            new OA\Response(response: 503, description: 'Backup encryption is not configured'),
        ]
    )]
    public function create(Request $request): JsonResponse
    {
        $request->validate([
            'confirmation' => ['required', 'in:CREATE BACKUP'],
        ]);

        try {
            $backup = $this->databaseBackup->create((int) $request->user()->id);
        } catch (DatabaseBackupException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->httpStatus);
        }

        return response()->json([
            'success' => true,
            'message' => 'Database backup berhasil dibuat dan diverifikasi.',
            'data' => [
                'id' => $backup->id,
                'type' => $backup->type,
                'status' => $backup->status,
                'file_name' => $backup->file_name,
                'database_driver' => $backup->database_driver,
                'size_bytes' => $backup->size_bytes,
                'sha256' => $backup->sha256,
                'verified_at' => $backup->verified_at?->toIso8601String(),
                'created_at' => $backup->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    #[OA\Get(
        path: '/api/v1/admin/database/backups/{backup}/download',
        summary: 'Download a private backup after checksum verification',
        tags: ['System - Database Backup'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'backup', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Verified encrypted backup stream'),
            new OA\Response(response: 403, description: 'Backup download permission required'),
            new OA\Response(response: 422, description: 'Backup integrity verification failed'),
        ]
    )]
    public function download(Request $request, DatabaseBackup $backup): StreamedResponse|JsonResponse
    {
        try {
            $path = $this->databaseBackup->prepareDownload($backup, (int) $request->user()->id);
        } catch (DatabaseBackupException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->httpStatus);
        }

        return response()->streamDownload(function () use ($path): void {
            $stream = fopen($path, 'rb');
            if ($stream === false) {
                throw new \RuntimeException('Verified database backup temporary file is unavailable.');
            }

            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
                if (is_file($path) && ! unlink($path)) {
                    \Illuminate\Support\Facades\Log::warning('Unable to remove a temporary backup download file.');
                }
            }
        }, $backup->file_name, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/database/backups/{backup}/restore',
        summary: 'Restore a verified backup after creating a pre-restore snapshot',
        tags: ['System - Database Backup'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'backup', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['confirmation'],
                properties: [
                    new OA\Property(property: 'confirmation', type: 'string', example: 'RESTORE 42'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Database restored; recovery snapshot retained'),
            new OA\Response(response: 403, description: 'Restore permission required'),
            new OA\Response(response: 409, description: 'Another backup operation is running'),
        ]
    )]
    public function restore(Request $request, DatabaseBackup $backup): JsonResponse
    {
        $request->validate([
            'confirmation' => ['required', Rule::in(["RESTORE {$backup->id}"])],
        ]);

        try {
            $result = $this->databaseBackup->restore($backup, (int) $request->user()->id);
        } catch (DatabaseBackupException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->httpStatus);
        }

        return response()->json([
            'success' => true,
            'message' => 'Backup berhasil dipulihkan. Snapshot pra-restore tersimpan.',
            'data' => $result,
        ]);
    }

    #[OA\Delete(
        path: '/api/v1/admin/database/backups/{backup}',
        summary: 'Delete a private archive while retaining its index and history',
        tags: ['System - Database Backup'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'backup', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['confirmation'],
                properties: [
                    new OA\Property(property: 'confirmation', type: 'string', example: 'DELETE 42'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Private archive deleted; history retained'),
            new OA\Response(response: 403, description: 'Delete permission required'),
            new OA\Response(response: 409, description: 'Another backup operation is running'),
        ]
    )]
    public function destroy(Request $request, DatabaseBackup $backup): JsonResponse
    {
        $request->validate([
            'confirmation' => ['required', Rule::in(["DELETE {$backup->id}"])],
        ]);

        try {
            $this->databaseBackup->delete($backup, (int) $request->user()->id);
        } catch (DatabaseBackupException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->httpStatus);
        }

        return response()->json([
            'success' => true,
            'message' => 'File backup dihapus; indeks dan riwayat tetap dipertahankan.',
        ]);
    }

    #[OA\Get(
        path: '/api/v1/admin/database/spreadsheets/{entity}/export',
        summary: 'Export allowlisted Users or Branches data as CSV',
        tags: ['System - Database Backup'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'entity',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', enum: ['users', 'branches']),
            ),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Excel-compatible CSV download'),
            new OA\Response(response: 403, description: 'Entity management permission required'),
        ]
    )]
    public function exportSpreadsheet(Request $request, string $entity): StreamedResponse
    {
        abort_unless(in_array($entity, ['users', 'branches'], true), 404);
        $this->authorizeSpreadsheet($request->user(), $entity);
        $this->databaseSpreadsheet->recordExport($entity, (int) $request->user()->id);

        return response()->streamDownload(function () use ($entity): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                throw new \RuntimeException('Unable to open spreadsheet download stream.');
            }

            try {
                $this->databaseSpreadsheet->writeCsv($entity, $stream);
            } finally {
                fclose($stream);
            }
        }, "ams-{$entity}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/database/spreadsheets/{entity}/preview',
        summary: 'Validate a CSV and return a change preview without applying rows',
        tags: ['System - Database Backup'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'entity',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', enum: ['users', 'branches']),
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        type: 'object',
                        required: ['file'],
                        properties: [
                            new OA\Property(property: 'file', type: 'string', format: 'binary'),
                        ],
                    ),
                ),
            ],
        ),
        responses: [
            new OA\Response(response: 200, description: 'CSV preview, validation errors, checksum, and preview token'),
            new OA\Response(response: 403, description: 'Entity management permission required'),
            new OA\Response(response: 422, description: 'Invalid CSV or unsupported columns'),
        ]
    )]
    public function previewSpreadsheet(
        DatabaseSpreadsheetImportRequest $request,
        string $entity,
    ): JsonResponse {
        try {
            $result = $this->databaseSpreadsheet->preview(
                $entity,
                $request->file('file'),
                (int) $request->user()->id,
            );
        } catch (DatabaseSpreadsheetException $exception) {
            $this->databaseSpreadsheet->recordImportFailure($entity, (int) $request->user()->id, 'import_preview');

            return $this->spreadsheetError($exception);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pratinjau spreadsheet selesai.',
            'data' => $result,
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/database/spreadsheets/{entity}/apply',
        summary: 'Apply an unchanged, error-free CSV preview after confirmation',
        tags: ['System - Database Backup'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'entity',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'string', enum: ['users', 'branches']),
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: [
                new OA\MediaType(
                    mediaType: 'multipart/form-data',
                    schema: new OA\Schema(
                        type: 'object',
                        required: ['file', 'file_sha256', 'preview_token', 'confirmation'],
                        properties: [
                            new OA\Property(property: 'file', type: 'string', format: 'binary'),
                            new OA\Property(property: 'file_sha256', type: 'string', example: '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef'),
                            new OA\Property(property: 'preview_token', type: 'string', example: 'abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789'),
                            new OA\Property(property: 'confirmation', type: 'string', example: 'APPLY IMPORT'),
                        ],
                    ),
                ),
            ],
        ),
        responses: [
            new OA\Response(response: 200, description: 'Import applied to existing rows'),
            new OA\Response(response: 403, description: 'Entity management permission required'),
            new OA\Response(response: 409, description: 'File or source data changed after preview'),
            new OA\Response(response: 422, description: 'Preview has validation errors'),
        ]
    )]
    public function applySpreadsheet(
        DatabaseSpreadsheetImportRequest $request,
        string $entity,
    ): JsonResponse {
        $validated = $request->validate([
            'file_sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'preview_token' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'confirmation' => ['required', 'in:APPLY IMPORT'],
        ]);

        try {
            $result = $this->databaseSpreadsheet->apply(
                $entity,
                $request->file('file'),
                $validated['file_sha256'],
                $validated['preview_token'],
                (int) $request->user()->id,
            );
        } catch (DatabaseSpreadsheetException $exception) {
            $this->databaseSpreadsheet->recordImportFailure($entity, (int) $request->user()->id, 'import_apply', $exception->details);

            return $this->spreadsheetError($exception);
        }

        return response()->json([
            'success' => true,
            'message' => 'Impor spreadsheet berhasil diterapkan.',
            'data' => $result,
        ]);
    }

    private function authorizeSpreadsheet(User $user, string $entity): void
    {
        $permission = match ($entity) {
            'users' => 'manage_users_global',
            'branches' => 'manage_branches',
            default => null,
        };

        abort_unless(
            $user->checkPermissionTo('manage_global_settings', 'web')
                || ($permission !== null && $user->checkPermissionTo($permission, 'web')),
            403,
        );
    }

    private function spreadsheetError(DatabaseSpreadsheetException $exception): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $exception->getMessage(),
            'errors' => $exception->details,
        ], $exception->httpStatus);
    }
}
