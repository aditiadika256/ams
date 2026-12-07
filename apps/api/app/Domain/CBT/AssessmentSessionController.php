<?php

namespace App\Domain\CBT;

use App\Http\Controllers\Controller;
use App\Models\ExamPackage;
use App\Models\ExamRoomParticipant;
use App\Models\ExamRoomSession;
use App\Models\PhysicalRoom;
use App\Models\ProgramAccess;
use App\Models\SessionProctorAssignment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Assessment Sessions',
    description: 'Layer 4 CBT: Scheduled Physical & Online Exam Sessions, Proctor Assignments & Hybrid Roster'
)]
class AssessmentSessionController extends Controller
{
    /**
     * List scheduled assessment sessions with filters.
     */
    #[OA\Get(
        path: '/api/v1/assessment/sessions',
        summary: 'List assessment sessions',
        description: 'Retrieves a paginated list of scheduled online/offline exam sessions with branch and proctor details.',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'branch_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'package_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['all', 'scheduled', 'in_progress', 'completed', 'cancelled'])),
            new OA\Parameter(name: 'delivery_type', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['all', 'online', 'offline_branch', 'hybrid'])),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Sessions retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $query = ExamRoomSession::query()
            ->active()
            ->with([
                'package:id,name,visual_mode,duration_minutes,scoring_mode',
                'program:id,name,slug',
                'batch:id,name',
                'branch:id,name,code',
                'physicalRoom:id,room_name,room_number,capacity',
                'proctorAssignments.user:id,name,email',
            ])
            ->withCount('participants');

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('title', 'ilike', "%{$search}%")
                  ->orWhere('session_token', 'ilike', "%{$search}%");
            });
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->query('branch_id'));
        }

        if ($request->filled('package_id')) {
            $query->where('exam_package_id', $request->query('package_id'));
        }

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('delivery_type') && $request->query('delivery_type') !== 'all') {
            $query->where('delivery_type', $request->query('delivery_type'));
        }

        $perPage = (int) $request->query('per_page', 15);
        $sessions = $query->orderByDesc('session_date')->orderByDesc('start_time')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Sessions retrieved successfully',
            'data' => $sessions->items(),
            'meta' => [
                'current_page' => $sessions->currentPage(),
                'last_page' => $sessions->lastPage(),
                'per_page' => $sessions->perPage(),
                'total' => $sessions->total(),
            ],
        ]);
    }

    /**
     * Create a new assessment session.
     */
    #[OA\Post(
        path: '/api/v1/assessment/sessions',
        summary: 'Create a new assessment session',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['exam_package_id', 'title', 'session_date', 'start_time', 'end_time', 'duration_minutes'],
                properties: [
                    new OA\Property(property: 'exam_package_id', type: 'integer', example: 1),
                    new OA\Property(property: 'program_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'batch_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'branch_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'physical_room_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'title', type: 'string', example: 'TryOut Akbar CPNS 2026 - Gelombang 1'),
                    new OA\Property(property: 'delivery_type', type: 'string', enum: ['online', 'offline_branch', 'hybrid'], default: 'online'),
                    new OA\Property(property: 'session_date', type: 'string', format: 'date', example: '2026-12-01'),
                    new OA\Property(property: 'start_time', type: 'string', example: '09:00:00'),
                    new OA\Property(property: 'end_time', type: 'string', example: '10:40:00'),
                    new OA\Property(property: 'duration_minutes', type: 'integer', example: 100),
                    new OA\Property(property: 'max_capacity', type: 'integer', default: 50),
                    new OA\Property(property: 'allow_late_entry', type: 'boolean', default: true),
                    new OA\Property(property: 'late_entry_limit_minutes', type: 'integer', default: 15),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Session created successfully'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'exam_package_id' => 'required|integer|exists:exam_packages,id',
            'program_id' => 'nullable|integer|exists:programs,id',
            'batch_id' => 'nullable|integer|exists:program_batches,id',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'physical_room_id' => 'nullable|integer|exists:physical_rooms,id',
            'title' => 'required|string|max:255',
            'delivery_type' => 'nullable|string|in:online,offline_branch,hybrid',
            'session_date' => 'required|date',
            'start_time' => 'required|string',
            'end_time' => 'required|string',
            'duration_minutes' => 'required|integer|min:1',
            'max_capacity' => 'nullable|integer|min:1|max:1000',
            'allow_late_entry' => 'nullable|boolean',
            'late_entry_limit_minutes' => 'nullable|integer|min:0|max:120',
        ]);

        if (! empty($validated['physical_room_id'])) {
            $room = PhysicalRoom::find($validated['physical_room_id']);
            if ($room && isset($validated['max_capacity']) && $validated['max_capacity'] > $room->capacity) {
                return response()->json([
                    'success' => false,
                    'message' => "Kapasitas sesi ({$validated['max_capacity']}) melebihi daya tampung fisik ruangan ({$room->capacity} kursi).",
                ], 422);
            }
        }

        $validated['session_token'] = Str::upper(Str::random(6));
        $validated['token_generated_at'] = now();
        $validated['status'] = 'scheduled';
        $validated['max_capacity'] = $validated['max_capacity'] ?? 50;

        $session = ExamRoomSession::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Assessment session created successfully',
            'data' => $session->load(['package', 'branch', 'physicalRoom']),
        ], 201);
    }

    /**
     * Get details of a single assessment session.
     */
    #[OA\Get(
        path: '/api/v1/assessment/sessions/{id}',
        summary: 'Get assessment session details',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Session details retrieved'),
            new OA\Response(response: 404, description: 'Session not found'),
        ]
    )]
    public function show(int $id): JsonResponse
    {
        $session = ExamRoomSession::query()
            ->active()
            ->with([
                'package',
                'program',
                'batch',
                'branch',
                'physicalRoom',
                'proctorAssignments.user:id,name,email',
            ])
            ->withCount('participants')
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Session details retrieved successfully',
            'data' => $session,
        ]);
    }

    /**
     * Update an assessment session.
     */
    #[OA\Put(
        path: '/api/v1/assessment/sessions/{id}',
        summary: 'Update assessment session',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Session updated successfully'),
            new OA\Response(response: 404, description: 'Session not found'),
        ]
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $session = ExamRoomSession::query()->active()->findOrFail($id);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'session_date' => 'sometimes|required|date',
            'start_time' => 'sometimes|required|string',
            'end_time' => 'sometimes|required|string',
            'duration_minutes' => 'sometimes|required|integer|min:1',
            'max_capacity' => 'nullable|integer|min:1',
            'status' => 'nullable|string|in:scheduled,in_progress,completed,cancelled',
            'allow_late_entry' => 'nullable|boolean',
            'late_entry_limit_minutes' => 'nullable|integer|min:0|max:120',
        ]);

        $session->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Session updated successfully',
            'data' => $session->fresh(['package', 'branch', 'physicalRoom', 'proctorAssignments.user']),
        ]);
    }

    /**
     * Delete an assessment session.
     */
    #[OA\Delete(
        path: '/api/v1/assessment/sessions/{id}',
        summary: 'Delete assessment session',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Session deleted successfully'),
            new OA\Response(response: 400, description: 'Cannot delete in-progress session'),
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $session = ExamRoomSession::query()->active()->findOrFail($id);

        if ($session->status === 'in_progress') {
            return response()->json([
                'success' => false,
                'message' => 'Tidak dapat menghapus sesi ujian yang sedang berjalan (in_progress).',
            ], 400);
        }

        $session->update(['row_status' => -1]);

        return response()->json([
            'success' => true,
            'message' => 'Session deleted successfully',
        ]);
    }

    /**
     * Assign a proctor to the session.
     */
    #[OA\Post(
        path: '/api/v1/assessment/sessions/{id}/proctors',
        summary: 'Assign a proctor/invigilator to session',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['user_id'],
                properties: [
                    new OA\Property(property: 'user_id', type: 'integer'),
                    new OA\Property(property: 'role', type: 'string', enum: ['chief_proctor', 'assistant_proctor', 'technical_support'], default: 'chief_proctor'),
                    new OA\Property(property: 'assigned_notes', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Proctor assigned successfully'),
        ]
    )]
    public function assignProctor(Request $request, int $id): JsonResponse
    {
        $session = ExamRoomSession::query()->active()->findOrFail($id);

        $validated = $request->validate([
            'user_id' => 'required|integer|exists:users,id',
            'role' => 'nullable|string|in:chief_proctor,assistant_proctor,technical_support',
            'assigned_notes' => 'nullable|string',
        ]);

        $assignment = SessionProctorAssignment::updateOrCreate(
            ['exam_room_session_id' => $session->id, 'user_id' => $validated['user_id']],
            [
                'role' => $validated['role'] ?? 'chief_proctor',
                'assigned_notes' => $validated['assigned_notes'] ?? null,
                'row_status' => 1,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Proctor assigned successfully',
            'data' => $assignment->load('user:id,name,email'),
        ]);
    }

    /**
     * Remove a proctor from session.
     */
    #[OA\Delete(
        path: '/api/v1/assessment/sessions/{id}/proctors/{assignmentId}',
        summary: 'Remove proctor assignment',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Proctor removed successfully'),
        ]
    )]
    public function removeProctor(int $id, int $assignmentId): JsonResponse
    {
        $assignment = SessionProctorAssignment::where('exam_room_session_id', $id)
            ->findOrFail($assignmentId);

        $assignment->delete();

        return response()->json([
            'success' => true,
            'message' => 'Proctor assignment removed successfully',
        ]);
    }

    /**
     * Bulk register participants from a program / batch to the session roster.
     */
    #[OA\Post(
        path: '/api/v1/assessment/sessions/{id}/roster/bulk-assign',
        summary: 'Bulk register program participants to session roster',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'program_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'batch_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'user_ids', type: 'array', items: new OA\Items(type: 'integer'), nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Participants rostered successfully'),
        ]
    )]
    public function bulkRosterAssign(Request $request, int $id): JsonResponse
    {
        $session = ExamRoomSession::query()->active()->findOrFail($id);

        $validated = $request->validate([
            'program_id' => 'nullable|integer|exists:programs,id',
            'batch_id' => 'nullable|integer|exists:program_batches,id',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer|exists:users,id',
        ]);

        $enrolledUserIds = collect();

        if (! empty($validated['user_ids'])) {
            $enrolledUserIds = collect($validated['user_ids']);
        } elseif (! empty($validated['program_id']) || ! empty($session->program_id)) {
            $progId = $validated['program_id'] ?? $session->program_id;
            $enrolledUserIds = ProgramAccess::where('program_id', $progId)
                ->where('status', 'ACTIVE')
                ->pluck('user_id');
        }

        $enrolledUserIds = $enrolledUserIds->unique();
        $rosteredCount = 0;

        DB::transaction(function () use ($session, $enrolledUserIds, &$rosteredCount) {
            foreach ($enrolledUserIds as $index => $userId) {
                // Check capacity
                if ($session->participants()->count() >= $session->max_capacity) {
                    break;
                }

                $access = ProgramAccess::where('user_id', $userId)
                    ->where('program_id', $session->program_id)
                    ->first();

                ExamRoomParticipant::firstOrCreate(
                    [
                        'exam_room_session_id' => $session->id,
                        'user_id' => $userId,
                    ],
                    [
                        'program_access_id' => $access?->id,
                        'seat_number' => $session->delivery_type !== 'online' ? sprintf('MEJA-%03d', $index + 1) : null,
                        'attendance_status' => 'registered',
                        'row_status' => 1,
                    ]
                );
                $rosteredCount++;
            }

            $session->update([
                'current_participants_count' => $session->participants()->count(),
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => "Successfully rostered {$rosteredCount} participants to session",
            'total_participants' => $session->fresh()->current_participants_count,
        ]);
    }

    /**
     * List all rostered participants for a session.
     */
    #[OA\Get(
        path: '/api/v1/assessment/sessions/{id}/roster',
        summary: 'List roster participants for a session',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'attendance_status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['all', 'registered', 'checked_in', 'in_progress', 'completed', 'absent'])),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 25)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Roster retrieved successfully'),
        ]
    )]
    public function roster(Request $request, int $id): JsonResponse
    {
        $session = ExamRoomSession::query()->active()->findOrFail($id);

        $query = ExamRoomParticipant::where('exam_room_session_id', $session->id)
            ->with(['user:id,name,email', 'programAccess:id,status']);

        if ($request->filled('attendance_status') && $request->query('attendance_status') !== 'all') {
            $query->where('attendance_status', $request->query('attendance_status'));
        }

        $participants = $query->orderBy('seat_number')->paginate($request->query('per_page', 25));

        return response()->json([
            'success' => true,
            'message' => 'Session roster retrieved successfully',
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
                'session_date' => $session->session_date->format('Y-m-d'),
                'start_time' => $session->start_time,
                'end_time' => $session->end_time,
                'token' => $session->session_token,
            ],
            'data' => $participants->items(),
            'meta' => [
                'current_page' => $participants->currentPage(),
                'last_page' => $participants->lastPage(),
                'per_page' => $participants->perPage(),
                'total' => $participants->total(),
            ],
        ]);
    }

    /**
     * Generate or refresh the 6-character dynamic session token.
     */
    #[OA\Post(
        path: '/api/v1/assessment/sessions/{id}/token/generate',
        summary: 'Generate or refresh dynamic session token',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Token generated successfully'),
        ]
    )]
    public function generateToken(Request $request, int $id): JsonResponse
    {
        $session = ExamRoomSession::query()->active()->findOrFail($id);

        $token = Str::upper(Str::random(6));
        $session->update([
            'session_token' => $token,
            'token_generated_at' => now(),
            'status' => 'in_progress',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Dynamic session token generated successfully',
            'token' => $token,
            'generated_at' => $session->token_generated_at,
        ]);
    }

    /**
     * Check in student using the dynamic proctor token.
     */
    #[OA\Post(
        path: '/api/v1/assessment/sessions/{id}/check-in',
        summary: 'Check in participant to session using token',
        tags: ['Assessment Sessions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['token'],
                properties: [
                    new OA\Property(property: 'token', type: 'string', example: 'ARK789'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Check-in successful'),
            new OA\Response(response: 422, description: 'Invalid token or not rostered'),
        ]
    )]
    public function checkIn(Request $request, int $id): JsonResponse
    {
        $session = ExamRoomSession::query()->active()->findOrFail($id);
        $user = $request->user();

        $validated = $request->validate([
            'token' => 'required|string',
        ]);

        if (strtoupper($validated['token']) !== strtoupper($session->session_token)) {
            return response()->json([
                'success' => false,
                'message' => 'Token ujian tidak valid atau telah kedaluwarsa.',
            ], 422);
        }

        $participant = ExamRoomParticipant::where('exam_room_session_id', $session->id)
            ->where('user_id', $user->id)
            ->first();

        if (! $participant) {
            // Auto roster if user has active program access
            if ($session->program_id) {
                $access = ProgramAccess::where('user_id', $user->id)
                    ->where('program_id', $session->program_id)
                    ->where('status', 'ACTIVE')
                    ->first();

                if (! $access) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Anda tidak terdaftar dalam roster sesi ujian ini dan tidak memiliki akses program yang aktif.',
                    ], 403);
                }

                $participant = ExamRoomParticipant::create([
                    'exam_room_session_id' => $session->id,
                    'user_id' => $user->id,
                    'program_access_id' => $access->id,
                    'attendance_status' => 'checked_in',
                    'checked_in_at' => now(),
                    'row_status' => 1,
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda belum terdaftar dalam roster sesi ujian ini. Hubungi pengawas ujian.',
                ], 403);
            }
        } else {
            $participant->update([
                'attendance_status' => 'checked_in',
                'checked_in_at' => now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Check-in berhasil. Selamat menempuh ujian.',
            'participant' => [
                'user_id' => $user->id,
                'seat_number' => $participant->seat_number,
                'checked_in_at' => $participant->checked_in_at,
            ],
            'session' => [
                'id' => $session->id,
                'title' => $session->title,
                'duration_minutes' => $session->duration_minutes,
                'package_id' => $session->exam_package_id,
            ],
        ]);
    }
}
