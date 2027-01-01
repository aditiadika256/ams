<?php

namespace App\Domain\Learning;

use App\Http\Controllers\Controller;
use App\Models\Mentor;
use App\Models\MentorSchedule;
use App\Models\PhysicalRoom;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Learning - Available Time & Schedules',
    description: 'Endpoints for mentor availability slots, bulk slot generation, and branch-isolated matching'
)]
class ScheduleController extends Controller
{
    #[OA\Get(
        path: '/api/v1/learning/available-times',
        summary: 'Admin list of all mentor available time slots with filters',
        tags: ['Learning - Available Time & Schedules'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'mentor_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'branch_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'slot_status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['available', 'booked', 'blocked'])),
            new OA\Parameter(name: 'learning_topic', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'start_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'end_date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20)),
        ],
        responses: [new OA\Response(response: 200, description: 'Available time slots retrieved successfully')]
    )]
    public function adminIndex(Request $request): JsonResponse
    {
        $query = MentorSchedule::with([
            'mentor.user:id,name,email,branch_id',
            'branch:id,name,code',
            'physicalRoom:id,room_name,room_number,capacity',
        ])->where('row_status', 1);

        if ($request->filled('mentor_id')) {
            $query->where('mentor_id', $request->query('mentor_id'));
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->query('branch_id'));
        }

        if ($request->filled('slot_status')) {
            $query->where('slot_status', $request->query('slot_status'));
        }

        if ($request->filled('learning_topic')) {
            $topic = $request->query('learning_topic');
            $query->where(function ($q) use ($topic) {
                $q->where('learning_topic', 'like', "%{$topic}%")
                    ->orWhere('subject', 'like', "%{$topic}%")
                    ->orWhere('title', 'like', "%{$topic}%");
            });
        }

        if ($request->filled('start_date')) {
            $query->whereDate('start_time', '>=', $request->query('start_date'));
        }

        if ($request->filled('end_date')) {
            $query->whereDate('start_time', '<=', $request->query('end_date'));
        }

        $slots = $query->orderBy('start_time')->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'success' => true,
            'message' => 'Available time slots retrieved successfully',
            'data' => $slots->items(),
            'meta' => [
                'current_page' => $slots->currentPage(),
                'last_page' => $slots->lastPage(),
                'per_page' => $slots->perPage(),
                'total' => $slots->total(),
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/learning/available-times/bulk-generate',
        summary: 'Bulk generate mentor available time slots with strict overlap & same-branch validation',
        tags: ['Learning - Available Time & Schedules'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['mentor_id', 'learning_topic', 'start_date', 'end_date', 'days_of_week', 'start_time', 'end_time', 'duration_minutes'],
                properties: [
                    new OA\Property(property: 'mentor_id', type: 'integer'),
                    new OA\Property(property: 'branch_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'physical_room_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'learning_topic', type: 'string', example: 'Matematika UTBK'),
                    new OA\Property(property: 'start_date', type: 'string', format: 'date'),
                    new OA\Property(property: 'end_date', type: 'string', format: 'date'),
                    new OA\Property(property: 'days_of_week', type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'start_time', type: 'string', example: '09:00'),
                    new OA\Property(property: 'end_time', type: 'string', example: '15:00'),
                    new OA\Property(property: 'duration_minutes', type: 'integer', example: 60),
                    new OA\Property(property: 'break_minutes', type: 'integer', example: 15),
                    new OA\Property(property: 'location', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Bulk slots generated successfully'),
            new OA\Response(response: 422, description: 'Same-branch or validation error'),
        ]
    )]
    public function bulkGenerate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mentor_id' => 'required|integer|exists:mentors,id',
            'branch_id' => 'nullable|integer|exists:branches,id',
            'physical_room_id' => 'nullable|integer|exists:physical_rooms,id',
            'learning_topic' => 'required|string|max:150',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'days_of_week' => 'required|array|min:1',
            'days_of_week.*' => 'integer|between:0,6',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i|after:start_time',
            'duration_minutes' => 'required|integer|min:15|max:360',
            'break_minutes' => 'nullable|integer|min:0|max:120',
            'location' => 'nullable|string|max:255',
            'slot_status' => 'nullable|string|in:available,blocked',
        ]);

        $mentor = Mentor::with('user')->findOrFail($validated['mentor_id']);
        $guard = $this->resolveBranchAndRoom(
            $mentor,
            $validated['branch_id'] ?? null,
            $validated['physical_room_id'] ?? null
        );
        if ($guard instanceof JsonResponse) {
            return $guard;
        }
        [$branchId, $room] = $guard;

        $period = CarbonPeriod::create($validated['start_date'], $validated['end_date']);
        $daysOfWeek = array_map('intval', $validated['days_of_week']);
        $duration = (int) $validated['duration_minutes'];
        $break = (int) ($validated['break_minutes'] ?? 0);
        $slotStatus = $validated['slot_status'] ?? 'available';

        $createdSlots = [];
        $skippedConflicts = 0;

        DB::transaction(function () use (
            $period,
            $daysOfWeek,
            $validated,
            $mentor,
            $branchId,
            $room,
            $duration,
            $break,
            $slotStatus,
            &$createdSlots,
            &$skippedConflicts
        ) {
            foreach ($period as $date) {
                if (! in_array($date->dayOfWeek, $daysOfWeek, true)) {
                    continue;
                }

                $cursor = Carbon::parse($date->format('Y-m-d').' '.$validated['start_time']);
                $dayEnd = Carbon::parse($date->format('Y-m-d').' '.$validated['end_time']);

                while ($cursor->copy()->addMinutes($duration)->lte($dayEnd)) {
                    $slotStart = $cursor->copy();
                    $slotEnd = $cursor->copy()->addMinutes($duration);

                    $mentorOverlap = MentorSchedule::where('mentor_id', $mentor->id)
                        ->where('row_status', 1)
                        ->where('slot_status', '!=', 'cancelled')
                        ->where('start_time', '<', $slotEnd)
                        ->where('end_time', '>', $slotStart)
                        ->exists();

                    $roomOverlap = false;
                    if ($room) {
                        $roomOverlap = MentorSchedule::where('physical_room_id', $room->id)
                            ->where('row_status', 1)
                            ->where('slot_status', '!=', 'cancelled')
                            ->where('start_time', '<', $slotEnd)
                            ->where('end_time', '>', $slotStart)
                            ->exists();
                    }

                    if ($mentorOverlap || $roomOverlap) {
                        $skippedConflicts++;
                    } else {
                        $createdSlots[] = MentorSchedule::create([
                            'mentor_id' => $mentor->id,
                            'branch_id' => $branchId,
                            'physical_room_id' => $room?->id,
                            'title' => $validated['learning_topic'],
                            'subject' => $validated['learning_topic'],
                            'learning_topic' => $validated['learning_topic'],
                            'location' => $validated['location'] ?? ($room ? $room->room_name : 'Online / Branch'),
                            'status' => 'scheduled',
                            'slot_status' => $slotStatus,
                            'start_time' => $slotStart,
                            'end_time' => $slotEnd,
                            'duration_minutes' => $duration,
                            'is_active' => true,
                            'row_status' => 1,
                        ]);
                    }

                    $cursor->addMinutes($duration + $break);
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => sprintf('Berhasil membuat %d slot jadwal (%d bentrok dilewati).', count($createdSlots), $skippedConflicts),
            'data' => [
                'created_count' => count($createdSlots),
                'skipped_conflicts' => $skippedConflicts,
                'slots' => $createdSlots,
            ],
        ], 201);
    }

    #[OA\Patch(
        path: '/api/v1/learning/available-times/{id}',
        summary: 'Update status or metadata of an available time slot',
        tags: ['Learning - Available Time & Schedules'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Slot updated successfully')]
    )]
    public function updateAdmin(Request $request, int $id): JsonResponse
    {
        $slot = MentorSchedule::with('mentor.user')->where('row_status', 1)->findOrFail($id);

        $validated = $request->validate([
            'slot_status' => 'sometimes|string|in:available,booked,blocked',
            'learning_topic' => 'sometimes|string|max:150',
            'location' => 'sometimes|nullable|string|max:255',
            'branch_id' => 'sometimes|nullable|integer|exists:branches,id',
            'physical_room_id' => 'sometimes|nullable|integer|exists:physical_rooms,id',
        ]);

        if (array_key_exists('branch_id', $validated) || array_key_exists('physical_room_id', $validated)) {
            $targetBranch = array_key_exists('branch_id', $validated) ? $validated['branch_id'] : $slot->branch_id;
            $targetRoom = array_key_exists('physical_room_id', $validated) ? $validated['physical_room_id'] : $slot->physical_room_id;

            $guard = $this->resolveBranchAndRoom($slot->mentor, $targetBranch, $targetRoom);
            if ($guard instanceof JsonResponse) {
                return $guard;
            }
            $validated['branch_id'] = $guard[0];
        }

        if (isset($validated['learning_topic'])) {
            $validated['subject'] = $validated['learning_topic'];
            $validated['title'] = $validated['learning_topic'];
        }

        $slot->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Slot ketersediaan berhasil diperbarui.',
            'data' => $slot->fresh(['mentor.user:id,name,email', 'branch:id,name,code', 'physicalRoom:id,room_name,room_number']),
        ]);
    }

    /**
     * Enforce strict same-branch parity across mentor, target branch, and physical room.
     *
     * @return array{0: ?int, 1: ?PhysicalRoom}|JsonResponse
     */
    private function resolveBranchAndRoom(?Mentor $mentor, ?int $requestedBranchId, ?int $roomId): array|JsonResponse
    {
        $mentorBranchId = $mentor?->branch_id ?? $mentor?->user?->branch_id;
        $branchId = $requestedBranchId ?? $mentorBranchId;

        if ($mentorBranchId && $branchId && (int) $mentorBranchId !== (int) $branchId) {
            return response()->json([
                'success' => false,
                'message' => 'Same-branch validation failed: Mentor terdaftar di cabang yang berbeda.',
            ], 422);
        }

        $room = null;
        if ($roomId) {
            $room = PhysicalRoom::findOrFail($roomId);
            if ($branchId && (int) $room->branch_id !== (int) $branchId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Same-branch validation failed: Ruangan fisik tidak berada pada cabang yang dipilih.',
                ], 422);
            }
            $branchId = $room->branch_id;
        }

        return [$branchId, $room];
    }

    #[OA\Delete(
        path: '/api/v1/learning/available-times/{id}',
        summary: 'Soft delete an available time slot',
        tags: ['Learning - Available Time & Schedules'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Slot deleted successfully')]
    )]
    public function destroyAdmin(int $id): JsonResponse
    {
        $slot = MentorSchedule::where('row_status', 1)->findOrFail($id);
        $slot->update(['row_status' => -1, 'is_active' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Slot ketersediaan berhasil dihapus.',
        ]);
    }

    /**
     * @OA\Get(
     *     path="/api/v1/learning/mentors/{mentor}/schedules",
     *     summary="Get mentor schedules",
     *     tags={"Learning"},
     *
     *     @OA\Parameter(
     *         name="start_date",
     *         in="query",
     *         description="Filter schedules starting from this date (Y-m-d)",
     *         required=false,
     *
     *         @OA\Schema(type="string", format="date")
     *     ),
     *
     *     @OA\Parameter(
     *         name="end_date",
     *         in="query",
     *         description="Filter schedules up to this date (Y-m-d)",
     *         required=false,
     *
     *         @OA\Schema(type="string", format="date")
     *     ),
     *
     *     @OA\Response(response=200, description="List of schedules")
     * )
     */
    public function index(Request $request, Mentor $mentor)
    {
        $query = $mentor->schedules()->where('row_status', 1);

        if ($request->has('start_date')) {
            $query->whereDate('start_time', '>=', $request->start_date);
        }

        if ($request->has('end_date')) {
            $query->whereDate('start_time', '<=', $request->end_date);
        }

        $schedules = $query->orderBy('start_time')->get();

        return response()->json($schedules);
    }

    /**
     * @OA\Post(
     *     path="/api/v1/learning/mentors/{mentor}/schedules",
     *     summary="Create a new mentor schedule session",
     *     tags={"Learning"},
     *
     *     @OA\Response(response=201, description="Schedule created")
     * )
     */
    public function store(Request $request, Mentor $mentor)
    {
        $validated = $request->validate([
            'branch_id' => 'nullable|integer|exists:branches,id',
            'physical_room_id' => 'nullable|integer|exists:physical_rooms,id',
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'subject' => 'nullable|string|max:100',
            'learning_topic' => 'nullable|string|max:150',
            'location' => 'nullable|string|max:255',
            'status' => 'nullable|string|in:scheduled,done,rescheduled,cancelled',
            'slot_status' => 'nullable|string|in:available,booked,blocked',
            'guest_email' => 'nullable|email|max:255',
            'color_hex' => 'nullable|string|max:7',
            'start_time' => 'required|date',
            'end_time' => 'required|date|after:start_time',
        ]);

        $guard = $this->resolveBranchAndRoom(
            $mentor,
            $validated['branch_id'] ?? null,
            $validated['physical_room_id'] ?? null
        );
        if ($guard instanceof JsonResponse) {
            return $guard;
        }
        [$validated['branch_id'], $room] = $guard;

        $start = Carbon::parse($validated['start_time']);
        $end = Carbon::parse($validated['end_time']);
        $validated['duration_minutes'] = $start->diffInMinutes($end);
        $validated['row_status'] = 1;
        $validated['physical_room_id'] = $room?->id;

        $schedule = $mentor->schedules()->create($validated);

        return response()->json($schedule, 201);
    }

    /**
     * @OA\Put(
     *     path="/api/v1/learning/mentors/{mentor}/schedules/{schedule}",
     *     summary="Update a mentor schedule session",
     *     tags={"Learning"},
     *
     *     @OA\Parameter(name="schedule", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="Schedule updated")
     * )
     */
    public function update(Request $request, Mentor $mentor, MentorSchedule $schedule)
    {
        if ($schedule->mentor_id !== $mentor->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'title' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'subject' => 'nullable|string|max:100',
            'learning_topic' => 'nullable|string|max:150',
            'location' => 'nullable|string|max:255',
            'status' => 'nullable|string|in:scheduled,done,rescheduled,cancelled',
            'slot_status' => 'nullable|string|in:available,booked,blocked',
            'guest_email' => 'nullable|email|max:255',
            'color_hex' => 'nullable|string|max:7',
            'start_time' => 'sometimes|required|date',
            'end_time' => 'sometimes|required|date|after:start_time',
        ]);

        $schedule->update($validated);

        return response()->json($schedule);
    }

    /**
     * @OA\Delete(
     *     path="/api/v1/learning/mentors/{mentor}/schedules/{schedule}",
     *     summary="Delete a mentor schedule session",
     *     tags={"Learning"},
     *
     *     @OA\Parameter(name="schedule", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=204, description="Schedule deleted")
     * )
     */
    public function destroy(Mentor $mentor, MentorSchedule $schedule)
    {
        if ($schedule->mentor_id !== $mentor->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $schedule->update(['row_status' => -1, 'is_active' => false]);

        return response()->noContent();
    }

    /**
     * @OA\Get(
     *     path="/api/v1/learning/schedules",
     *     summary="Get student schedules",
     *     tags={"Learning"},
     *
     *     @OA\Response(response=200, description="List of schedules for the student")
     * )
     */
    public function studentSchedules(Request $request)
    {
        $user = $request->user();
        $schedules = MentorSchedule::where('guest_email', $user->email)
            ->where('row_status', 1)
            ->with('mentor.user')
            ->orderBy('start_time')
            ->get();

        return response()->json($schedules);
    }
}
