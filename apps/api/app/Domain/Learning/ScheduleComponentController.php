<?php

namespace App\Domain\Learning;

use App\Http\Controllers\Controller;
use App\Models\Mentor;
use App\Models\MentorSchedule;
use App\Models\PhysicalRoom;
use App\Models\ProgramSessionDefinition;
use App\Models\ScheduledClassSession;
use App\Models\SessionAttendanceRecord;
use App\Models\User;
use App\Support\Media\CloudflareMediaService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Learning - Schedule Component & Evaluations',
    description: 'Endpoints for Schedule Component templates, class sessions (QR/PIN), reschedule policies, R2 photo docs, and 2-way evaluations'
)]
class ScheduleComponentController extends Controller
{
    public function __construct(
        private readonly CloudflareMediaService $mediaService,
    ) {}

    // =========================================================================
    // 1. MASTER DEFINITIONS (Component Tool > Schedule Component)
    // =========================================================================

    #[OA\Get(
        path: '/api/v1/learning/components/schedules',
        summary: 'List schedule component template definitions',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'session_mode', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['online_live', 'offline_onsite', 'hybrid'])),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [new OA\Response(response: 200, description: 'Schedule definitions retrieved successfully')]
    )]
    public function index(Request $request): JsonResponse
    {
        $query = ProgramSessionDefinition::withCount(['scheduledSessions' => fn ($q) => $q->where('row_status', 1)])
            ->where('row_status', 1);

        if ($request->filled('session_mode')) {
            $query->where('session_mode', $request->query('session_mode'));
        }

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $items = $query->latest()->paginate((int) $request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'message' => 'Schedule component definitions retrieved successfully',
            'data' => $items->items(),
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/learning/components/schedules',
        summary: 'Create a schedule component definition template',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'session_mode'],
                properties: [
                    new OA\Property(property: 'title', type: 'string', example: 'Bimbingan Intensif Tatap Muka 8x'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'session_mode', type: 'string', enum: ['online_live', 'offline_onsite', 'hybrid']),
                    new OA\Property(property: 'duration_minutes', type: 'integer', example: 90),
                    new OA\Property(property: 'total_meetings', type: 'integer', example: 8),
                    new OA\Property(property: 'min_attendance_percentage', type: 'number', example: 80),
                    new OA\Property(property: 'reschedule_deadline_hours', type: 'integer', example: 24),
                    new OA\Property(property: 'max_reschedule_count', type: 'integer', example: 1),
                    new OA\Property(property: 'allow_dynamic_qr', type: 'boolean', example: true),
                    new OA\Property(property: 'allow_pin_checkin', type: 'boolean', example: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 201, description: 'Schedule definition created successfully')]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'session_mode' => 'required|string|in:online_live,offline_onsite,hybrid',
            'duration_minutes' => 'nullable|integer|min:15|max:480',
            'total_meetings' => 'nullable|integer|min:1|max:200',
            'min_attendance_percentage' => 'nullable|numeric|min:0|max:100',
            'reschedule_deadline_hours' => 'nullable|integer|min:0|max:168',
            'max_reschedule_count' => 'nullable|integer|min:0|max:10',
            'allow_dynamic_qr' => 'nullable|boolean',
            'allow_pin_checkin' => 'nullable|boolean',
        ]);

        $definition = ProgramSessionDefinition::create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'session_mode' => $validated['session_mode'],
            'duration_minutes' => $validated['duration_minutes'] ?? 60,
            'total_meetings' => $validated['total_meetings'] ?? 4,
            'min_attendance_percentage' => $validated['min_attendance_percentage'] ?? 80.00,
            'reschedule_deadline_hours' => $validated['reschedule_deadline_hours'] ?? 24,
            'max_reschedule_count' => $validated['max_reschedule_count'] ?? 1,
            'allow_dynamic_qr' => $validated['allow_dynamic_qr'] ?? true,
            'allow_pin_checkin' => $validated['allow_pin_checkin'] ?? true,
            'row_status' => 1,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Template komponen jadwal berhasil dibuat.',
            'data' => $definition,
        ], 201);
    }

    #[OA\Get(
        path: '/api/v1/learning/components/schedules/{id}',
        summary: 'Show single schedule component definition',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Definition details')]
    )]
    public function show(int $id): JsonResponse
    {
        $definition = ProgramSessionDefinition::with(['scheduledSessions' => fn ($q) => $q->where('row_status', 1)->latest()])
            ->where('row_status', 1)
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Schedule definition details retrieved',
            'data' => $definition,
        ]);
    }

    #[OA\Put(
        path: '/api/v1/learning/components/schedules/{id}',
        summary: 'Update a schedule component definition',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Updated successfully')]
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $definition = ProgramSessionDefinition::where('row_status', 1)->findOrFail($id);

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string',
            'session_mode' => 'sometimes|string|in:online_live,offline_onsite,hybrid',
            'duration_minutes' => 'sometimes|integer|min:15|max:480',
            'total_meetings' => 'sometimes|integer|min:1|max:200',
            'min_attendance_percentage' => 'sometimes|numeric|min:0|max:100',
            'reschedule_deadline_hours' => 'sometimes|integer|min:0|max:168',
            'max_reschedule_count' => 'sometimes|integer|min:0|max:10',
            'allow_dynamic_qr' => 'sometimes|boolean',
            'allow_pin_checkin' => 'sometimes|boolean',
        ]);

        $definition->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Template komponen jadwal berhasil diperbarui.',
            'data' => $definition->fresh(),
        ]);
    }

    #[OA\Delete(
        path: '/api/v1/learning/components/schedules/{id}',
        summary: 'Soft delete a schedule component definition',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Deleted successfully')]
    )]
    public function destroy(int $id): JsonResponse
    {
        $definition = ProgramSessionDefinition::where('row_status', 1)->findOrFail($id);
        $definition->update(['row_status' => -1]);

        return response()->json([
            'success' => true,
            'message' => 'Template komponen jadwal berhasil dihapus.',
        ]);
    }

    // =========================================================================
    // 2. SCHEDULED CLASS SESSIONS, QR/PIN CHECK-IN & RESCHEDULE ENGINE
    // =========================================================================

    #[OA\Get(
        path: '/api/v1/learning/class-sessions',
        summary: 'List scheduled class sessions with attendance summary',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'program_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'branch_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [new OA\Response(response: 200, description: 'Class sessions retrieved successfully')]
    )]
    public function sessionsIndex(Request $request): JsonResponse
    {
        $query = ScheduledClassSession::with([
            'sessionDefinition:id,title,session_mode,min_attendance_percentage,reschedule_deadline_hours,max_reschedule_count,allow_dynamic_qr,allow_pin_checkin',
            'program:id,name',
            'branch:id,name,code',
            'physicalRoom:id,room_name,room_number,capacity',
            'mentor:id,name,email,branch_id',
            'attendanceRecords.student:id,name,email',
        ])->where('row_status', 1);

        if ($request->filled('program_id')) {
            $query->where('program_id', $request->query('program_id'));
        }
        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->query('branch_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $sessions = $query->orderByDesc('scheduled_start')->paginate((int) $request->query('per_page', 15));

        return response()->json([
            'success' => true,
            'message' => 'Scheduled class sessions retrieved successfully',
            'data' => $sessions->items(),
            'meta' => [
                'current_page' => $sessions->currentPage(),
                'last_page' => $sessions->lastPage(),
                'per_page' => $sessions->perPage(),
                'total' => $sessions->total(),
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/learning/class-sessions',
        summary: 'Create a scheduled class session with strict same-branch and overlap validation',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 201, description: 'Session created successfully'),
            new OA\Response(response: 422, description: 'Same-branch or schedule conflict detected'),
        ]
    )]
    public function createSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_definition_id' => 'nullable|integer|exists:program_session_definitions,id',
            'program_id' => 'nullable|integer|exists:programs,id',
            'batch_id' => 'nullable|integer',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'physical_room_id' => 'nullable|integer|exists:physical_rooms,id',
            'mentor_id' => 'required|integer|exists:users,id',
            'mentor_schedule_id' => 'nullable|integer|exists:mentor_schedules,id',
            'title' => 'required|string|max:255',
            'meeting_number' => 'nullable|integer|min:1',
            'scheduled_start' => 'required|date',
            'scheduled_end' => 'required|date|after:scheduled_start',
            'virtual_meeting_url' => 'nullable|url:http,https|max:500',
            'student_ids' => 'nullable|array',
            'student_ids.*' => 'integer|exists:users,id',
        ]);

        $mentorUser = User::findOrFail($validated['mentor_id']);
        $mentorBranchId = Mentor::where('user_id', $mentorUser->id)->value('branch_id') ?? $mentorUser->branch_id;
        $branchId = $validated['branch_id'] ?? $mentorBranchId;
        $roomId = $validated['physical_room_id'] ?? null;
        $start = Carbon::parse($validated['scheduled_start']);
        $end = Carbon::parse($validated['scheduled_end']);

        // Strict Same-Branch Guard
        if ($mentorBranchId && $branchId && (int) $mentorBranchId !== (int) $branchId) {
            return response()->json([
                'success' => false,
                'message' => 'Same-branch violation: Mentor terdaftar pada cabang yang berbeda dengan sesi kelas.',
            ], 422);
        }

        if ($roomId) {
            $room = PhysicalRoom::findOrFail($roomId);
            if ($branchId && (int) $room->branch_id !== (int) $branchId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Same-branch violation: Ruangan fisik berada pada cabang yang berbeda.',
                ], 422);
            }
            $branchId = $room->branch_id;

            $roomOverlap = ScheduledClassSession::where('physical_room_id', $roomId)
                ->where('row_status', 1)
                ->whereNotIn('status', ['cancelled', 'rescheduled'])
                ->where('scheduled_start', '<', $end)
                ->where('scheduled_end', '>', $start)
                ->exists();

            if ($roomOverlap) {
                return response()->json([
                    'success' => false,
                    'message' => 'Schedule conflict: Ruangan fisik sudah digunakan oleh sesi lain pada rentang waktu ini.',
                ], 422);
            }
        }

        $mentorOverlap = ScheduledClassSession::where('mentor_id', $mentorUser->id)
            ->where('row_status', 1)
            ->whereNotIn('status', ['cancelled', 'rescheduled'])
            ->where('scheduled_start', '<', $end)
            ->where('scheduled_end', '>', $start)
            ->exists();

        if ($mentorOverlap) {
            return response()->json([
                'success' => false,
                'message' => 'Schedule conflict: Mentor sudah terjadwal pada sesi lain di waktu yang beririsan.',
            ], 422);
        }

        $session = DB::transaction(function () use ($validated, $branchId, $roomId, $mentorUser, $start, $end) {
            $session = ScheduledClassSession::create([
                'session_definition_id' => $validated['session_definition_id'] ?? null,
                'program_id' => $validated['program_id'] ?? null,
                'batch_id' => $validated['batch_id'] ?? null,
                'branch_id' => $branchId,
                'physical_room_id' => $roomId,
                'mentor_id' => $mentorUser->id,
                'mentor_schedule_id' => $validated['mentor_schedule_id'] ?? null,
                'title' => $validated['title'],
                'meeting_number' => $validated['meeting_number'] ?? 1,
                'scheduled_start' => $start,
                'scheduled_end' => $end,
                'status' => 'scheduled',
                'virtual_meeting_url' => $validated['virtual_meeting_url'] ?? null,
                'row_status' => 1,
            ]);

            if (! empty($validated['mentor_schedule_id'])) {
                MentorSchedule::where('id', $validated['mentor_schedule_id'])->update([
                    'slot_status' => 'booked',
                ]);
            }

            if (! empty($validated['student_ids'])) {
                foreach (array_unique($validated['student_ids']) as $studentId) {
                    SessionAttendanceRecord::firstOrCreate(
                        [
                            'scheduled_class_session_id' => $session->id,
                            'student_id' => $studentId,
                        ],
                        [
                            'attendance_status' => 'absent',
                            'row_status' => 1,
                        ]
                    );
                }
            }

            return $session;
        });

        return response()->json([
            'success' => true,
            'message' => 'Sesi kelas berhasil dijadwalkan.',
            'data' => $session->load(['sessionDefinition', 'program:id,name', 'branch:id,name,code', 'physicalRoom:id,room_name,room_number', 'mentor:id,name,email', 'attendanceRecords.student:id,name,email']),
        ], 201);
    }

    #[OA\Post(
        path: '/api/v1/learning/sessions/{sessionId}/start',
        summary: 'Start class session and generate dynamic QR payload & 6-digit PIN',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'sessionId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Session started with QR and PIN')]
    )]
    public function startSession(int $sessionId): JsonResponse
    {
        $session = ScheduledClassSession::where('row_status', 1)->findOrFail($sessionId);

        $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $token = strtoupper(Str::random(16));
        $payload = json_encode([
            'session_id' => $session->id,
            'token' => $token,
            'pin' => $pin,
            'issued_at' => now()->toIso8601String(),
        ]);

        $session->update([
            'status' => 'in_progress',
            'actual_started_at' => $session->actual_started_at ?? now(),
            'session_token' => $token,
            'checkin_pin' => $pin,
            'qr_payload' => $payload,
        ]);

        Cache::put("class_session_checkin_{$session->id}", [
            'pin' => $pin,
            'token' => $token,
        ], now()->addHours(4));

        return response()->json([
            'success' => true,
            'message' => 'Sesi kelas dibuka. QR Code & 6-digit PIN siap digunakan.',
            'data' => [
                'session_id' => $session->id,
                'status' => $session->status,
                'checkin_pin' => $pin,
                'session_token' => $token,
                'qr_payload' => $payload,
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/learning/sessions/{sessionId}/check-in',
        summary: 'Student check-in via 6-digit PIN or QR token scan',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'sessionId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Check-in successful'),
            new OA\Response(response: 422, description: 'Invalid PIN/token or inactive session'),
        ]
    )]
    public function checkIn(Request $request, int $sessionId): JsonResponse
    {
        $session = ScheduledClassSession::where('row_status', 1)->findOrFail($sessionId);

        if ($session->status !== 'in_progress') {
            return response()->json([
                'success' => false,
                'message' => 'Sesi belum dibuka oleh mentor.',
            ], 422);
        }

        $validated = $request->validate([
            'pin' => 'nullable|string|size:6',
            'token' => 'nullable|string',
            'student_id' => 'nullable|integer|exists:users,id',
        ]);

        if (empty($validated['pin']) && empty($validated['token'])) {
            return response()->json([
                'success' => false,
                'message' => 'PIN 6-digit atau token QR wajib diisi.',
            ], 422);
        }

        $pinMatches = ! empty($validated['pin']) && hash_equals((string) $session->checkin_pin, $validated['pin']);
        $tokenMatches = ! empty($validated['token']) && hash_equals((string) $session->session_token, $validated['token']);

        if (! $pinMatches && ! $tokenMatches) {
            return response()->json([
                'success' => false,
                'message' => 'Kode PIN atau QR tidak valid untuk sesi ini.',
            ], 422);
        }

        $user = $request->user();
        $isStaff = $this->isLearningStaff($user);
        $studentId = $isStaff && ! empty($validated['student_id'])
            ? (int) $validated['student_id']
            : (int) $user->id;
        $method = $tokenMatches ? 'qr_scan' : 'pin_input';

        $record = SessionAttendanceRecord::updateOrCreate(
            [
                'scheduled_class_session_id' => $session->id,
                'student_id' => $studentId,
            ],
            [
                'attendance_status' => 'present',
                'checkin_method' => $method,
                'checkin_at' => now(),
                'row_status' => 1,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Presensi berhasil dicatat.',
            'data' => $record->load('student:id,name,email'),
        ]);
    }

    #[OA\Post(
        path: '/api/v1/learning/sessions/{sessionId}/reschedule',
        summary: 'Request student reschedule enforcing H-1 (24h) and max 1x limit unless admin_override is true',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'sessionId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Reschedule recorded'),
            new OA\Response(response: 422, description: 'Reschedule blocked by H-1 or quota policy'),
        ]
    )]
    public function reschedule(Request $request, int $sessionId): JsonResponse
    {
        $session = ScheduledClassSession::with('sessionDefinition')->where('row_status', 1)->findOrFail($sessionId);

        $validated = $request->validate([
            'student_id' => 'required|integer|exists:users,id',
            'reason' => 'required|string|min:5|max:1000',
            'new_start' => 'nullable|date',
            'new_end' => 'nullable|date|after:new_start',
            'admin_override' => 'nullable|boolean',
        ]);

        $user = $request->user();
        $isStaff = $this->isLearningStaff($user);
        $adminOverride = (bool) ($validated['admin_override'] ?? false);

        if ($adminOverride && ! $isStaff) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Hanya admin atau mentor berwenang yang dapat melakukan Admin Override.',
            ], 403);
        }

        $targetStudentId = $isStaff ? (int) $validated['student_id'] : (int) $user->id;
        if (! $isStaff && (int) $validated['student_id'] !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Anda hanya dapat mengajukan reschedule untuk akun Anda sendiri.',
            ], 403);
        }

        $deadlineHours = $session->sessionDefinition?->reschedule_deadline_hours ?? 24;
        $maxReschedules = $session->sessionDefinition?->max_reschedule_count ?? 1;

        $record = SessionAttendanceRecord::firstOrNew([
            'scheduled_class_session_id' => $session->id,
            'student_id' => $targetStudentId,
        ]);

        if (! $adminOverride) {
            if ($session->scheduled_start->isPast()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Reschedule ditolak: Sesi kelas sudah melewati waktu mulai.',
                ], 422);
            }

            $hoursRemaining = now()->diffInHours($session->scheduled_start, false);
            if ($hoursRemaining < $deadlineHours) {
                return response()->json([
                    'success' => false,
                    'message' => "Reschedule ditolak: Pengajuan harus dilakukan minimal H-1 ({$deadlineHours} jam sebelum sesi dimulai). Gunakan Admin Override untuk keadaan darurat.",
                ], 422);
            }

            if (($record->reschedule_count ?? 0) >= $maxReschedules) {
                return response()->json([
                    'success' => false,
                    'message' => "Reschedule ditolak: Batas maksimal reschedule mandiri ({$maxReschedules}x) telah habis.",
                ], 422);
            }
        }

        $record->fill([
            'attendance_status' => 'rescheduled',
            'is_rescheduled' => true,
            'reschedule_count' => ($record->reschedule_count ?? 0) + 1,
            'reschedule_requested_at' => now(),
            'reschedule_reason' => $validated['reason'],
            'override_reason' => $adminOverride ? ('Admin Override: '.$validated['reason']) : $record->override_reason,
            'row_status' => 1,
        ])->save();

        if (! empty($validated['new_start']) && ! empty($validated['new_end']) && $adminOverride) {
            $session->update([
                'scheduled_start' => Carbon::parse($validated['new_start']),
                'scheduled_end' => Carbon::parse($validated['new_end']),
                'status' => 'rescheduled',
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => $adminOverride ? 'Reschedule (Admin Override) berhasil dicatat.' : 'Permintaan reschedule berhasil dicatat.',
            'data' => $record->fresh('student:id,name,email'),
        ]);
    }

    #[OA\Post(
        path: '/api/v1/learning/sessions/{sessionId}/override-attendance',
        summary: 'Admin or mentor manual attendance override',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'sessionId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Attendance updated manually')]
    )]
    public function overrideAttendance(Request $request, int $sessionId): JsonResponse
    {
        $session = ScheduledClassSession::where('row_status', 1)->findOrFail($sessionId);

        $validated = $request->validate([
            'student_id' => 'required|integer|exists:users,id',
            'attendance_status' => 'required|string|in:present,sick,permitted,absent,rescheduled',
            'override_reason' => 'required|string|min:3|max:1000',
        ]);

        $record = SessionAttendanceRecord::updateOrCreate(
            [
                'scheduled_class_session_id' => $session->id,
                'student_id' => $validated['student_id'],
            ],
            [
                'attendance_status' => $validated['attendance_status'],
                'checkin_method' => 'admin_override',
                'checkin_at' => $validated['attendance_status'] === 'present' ? now() : null,
                'override_reason' => $validated['override_reason'],
                'row_status' => 1,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Status presensi berhasil diperbarui.',
            'data' => $record->load('student:id,name,email'),
        ]);
    }

    #[OA\Post(
        path: '/api/v1/learning/sessions/{sessionId}/documentation',
        summary: 'Upload documentation photo (R2/CDN) or set photo URL & complete session',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'sessionId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Session documentation saved')]
    )]
    public function uploadDocumentation(Request $request, int $sessionId): JsonResponse
    {
        $session = ScheduledClassSession::where('row_status', 1)->findOrFail($sessionId);

        $validated = $request->validate([
            'photo' => 'nullable|image|max:10240',
            'documentation_photo_url' => 'nullable|url:http,https|max:500',
            'mentor_notes' => 'nullable|string|max:5000',
            'mark_completed' => 'nullable|boolean',
        ]);

        $photoUrl = $validated['documentation_photo_url'] ?? $session->documentation_photo_url;

        if ($request->hasFile('photo')) {
            $uploaded = $this->mediaService->uploadPublic($request->file('photo'), "class-sessions/{$session->id}");
            $photoUrl = $uploaded['cdn_url'] ?? ("/storage/{$uploaded['object_key']}");
        }

        $updates = [
            'documentation_photo_url' => $photoUrl,
            'mentor_notes' => $validated['mentor_notes'] ?? $session->mentor_notes,
        ];

        if (! empty($validated['mark_completed'])) {
            $updates['status'] = 'completed';
            $updates['actual_ended_at'] = $session->actual_ended_at ?? now();
        }

        $session->update($updates);

        return response()->json([
            'success' => true,
            'message' => 'Dokumentasi sesi berhasil disimpan.',
            'data' => $session->fresh(),
        ]);
    }

    #[OA\Post(
        path: '/api/v1/learning/sessions/{sessionId}/feedback',
        summary: 'Submit 2-way Likert (1-10) student feedback & mentor evaluation notes',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'sessionId', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Feedback saved')]
    )]
    public function submitFeedback(Request $request, int $sessionId): JsonResponse
    {
        $session = ScheduledClassSession::where('row_status', 1)->findOrFail($sessionId);

        $validated = $request->validate([
            'student_id' => 'required|integer|exists:users,id',
            'feedback_rating' => 'nullable|integer|min:1|max:10',
            'feedback_criteria' => 'nullable|array',
            'feedback_criteria.discipline' => 'nullable|integer|min:1|max:5',
            'feedback_criteria.delivery' => 'nullable|integer|min:1|max:5',
            'feedback_criteria.mastery' => 'nullable|integer|min:1|max:5',
            'feedback_criteria.communication' => 'nullable|integer|min:1|max:5',
            'feedback_notes' => 'nullable|string|max:2000',
            'mentor_evaluation_notes' => 'nullable|string|max:2000',
        ]);

        $user = $request->user();
        $isStaff = $this->isLearningStaff($user);
        $targetStudentId = $isStaff ? (int) $validated['student_id'] : (int) $user->id;

        if (! $isStaff && (int) $validated['student_id'] !== (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Anda hanya dapat mengirim ulasan atas nama akun Anda sendiri.',
            ], 403);
        }

        $record = SessionAttendanceRecord::firstOrNew([
            'scheduled_class_session_id' => $session->id,
            'student_id' => $targetStudentId,
        ]);

        if (isset($validated['feedback_rating'])) {
            $record->feedback_rating = $validated['feedback_rating'];
        }
        if (isset($validated['feedback_criteria'])) {
            $record->feedback_criteria = $validated['feedback_criteria'];
        }
        if (array_key_exists('feedback_notes', $validated)) {
            $record->feedback_notes = $validated['feedback_notes'];
        }
        if ($isStaff && array_key_exists('mentor_evaluation_notes', $validated)) {
            $record->mentor_evaluation_notes = $validated['mentor_evaluation_notes'];
        }
        $record->row_status = 1;
        $record->save();

        return response()->json([
            'success' => true,
            'message' => 'Ulasan & evaluasi 2 arah berhasil disimpan.',
            'data' => $record->fresh('student:id,name,email'),
        ]);
    }

    // =========================================================================
    // 3. MONITOR > SCHEDULE EVALUATION RECAP
    // =========================================================================

    #[OA\Get(
        path: '/api/v1/learning/schedule-evaluations',
        summary: 'Consolidated attendance & 2-way feedback evaluation recap for Monitor > Schedule Evaluation',
        tags: ['Learning - Schedule Component & Evaluations'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'branch_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'program_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
        ],
        responses: [new OA\Response(response: 200, description: 'Schedule evaluations recap retrieved')]
    )]
    public function evaluationsIndex(Request $request): JsonResponse
    {
        $query = ScheduledClassSession::with([
            'program:id,name',
            'branch:id,name,code',
            'physicalRoom:id,room_name,room_number',
            'mentor:id,name,email',
            'attendanceRecords' => fn ($q) => $q->where('row_status', 1)->with('student:id,name,email'),
        ])->where('row_status', 1);

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->query('branch_id'));
        }
        if ($request->filled('program_id')) {
            $query->where('program_id', $request->query('program_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        // Compute summary totals via SQL aggregates before paginating sessions
        $sessionIdsSubquery = (clone $query)->select('id');
        $totalSessions = (clone $query)->count();
        $completedSessions = (clone $query)->where('status', 'completed')->count();

        $attendanceStats = SessionAttendanceRecord::whereIn('scheduled_class_session_id', $sessionIdsSubquery)
            ->where('row_status', 1)
            ->selectRaw('COUNT(*) as total_rows')
            ->selectRaw("SUM(CASE WHEN attendance_status = 'present' THEN 1 ELSE 0 END) as present_rows")
            ->selectRaw('COUNT(feedback_rating) as rated_rows')
            ->selectRaw('AVG(feedback_rating) as avg_rating')
            ->first();

        $totalAttendanceRows = (int) ($attendanceStats->total_rows ?? 0);
        $presentCount = (int) ($attendanceStats->present_rows ?? 0);
        $ratedCount = (int) ($attendanceStats->rated_rows ?? 0);
        $avgRating = $ratedCount > 0 ? round((float) $attendanceStats->avg_rating, 2) : 0;

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $sessions = $query->orderByDesc('scheduled_start')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Schedule evaluations recap retrieved successfully',
            'data' => [
                'summary' => [
                    'total_sessions' => $totalSessions,
                    'completed_sessions' => $completedSessions,
                    'total_attendance_records' => $totalAttendanceRows,
                    'present_count' => $presentCount,
                    'attendance_rate' => $totalAttendanceRows > 0 ? round(($presentCount / $totalAttendanceRows) * 100, 1) : 0,
                    'average_mentor_rating' => $avgRating,
                    'rated_responses' => $ratedCount,
                ],
                'sessions' => $sessions->items(),
                'meta' => [
                    'current_page' => $sessions->currentPage(),
                    'last_page' => $sessions->lastPage(),
                    'per_page' => $sessions->perPage(),
                    'total' => $sessions->total(),
                ],
            ],
        ]);
    }

    /**
     * Check whether the authenticated user holds staff-level learning management privileges.
     */
    private function isLearningStaff(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->hasRole('superadmin') || $user->hasRole('superadmin', 'web') || $user->hasRole('direktur') || $user->hasRole('direktur', 'web')) {
            return true;
        }

        return collect([
            'component-schedule.manage',
            'schedule-evaluation.manage',
            'program-session.manage',
            'manage_learning_content',
        ])->contains(fn (string $perm): bool => $user->checkPermissionTo($perm, 'web'));
    }
}
