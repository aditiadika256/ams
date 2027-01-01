<?php

namespace App\Domain\Workspace;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkspaceBookingRequest;
use App\Models\WorkspaceScheduleNote;
use App\Models\WorkspaceSchedulePreference;
use App\Models\WorkspaceScheduleQuota;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class WorkspaceScheduleBookingController extends Controller
{
    public function preferences(Request $request): JsonResponse
    {
        $preference = WorkspaceSchedulePreference::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['week_start' => null, 'hidden_program_ids' => [], 'program_colors' => []]
        );

        return $this->successResponse([
            'week_start' => $preference->week_start?->toDateString(),
            'hidden_program_ids' => $preference->hidden_program_ids ?? [],
            'program_colors' => $preference->program_colors ?? [],
            'updated_at' => $preference->updated_at?->toIso8601String(),
        ], 'Schedule preferences retrieved successfully');
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'week_start' => 'nullable|date',
            'hidden_program_ids' => 'sometimes|array',
            'hidden_program_ids.*' => 'integer',
            'program_colors' => 'sometimes|array',
        ]);

        $preference = WorkspaceSchedulePreference::updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'week_start' => $validated['week_start'] ?? null,
                'hidden_program_ids' => $validated['hidden_program_ids'] ?? [],
                'program_colors' => $validated['program_colors'] ?? [],
            ]
        );

        return $this->successResponse([
            'week_start' => $preference->week_start?->toDateString(),
            'hidden_program_ids' => $preference->hidden_program_ids ?? [],
            'program_colors' => $preference->program_colors ?? [],
            'updated_at' => $preference->updated_at?->toIso8601String(),
        ], 'Schedule preferences updated successfully');
    }

    public function note(Request $request): JsonResponse
    {
        $note = WorkspaceScheduleNote::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['items' => []]
        );

        return $this->successResponse([
            'action' => 'save',
            'items' => $note->items ?? [],
            'updated_at' => $note->updated_at?->toIso8601String(),
        ], 'Schedule note retrieved successfully');
    }

    public function updateNote(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => 'required|in:save,undo,redo',
            'items' => 'sometimes|array',
            'items.*.id' => 'required_with:items|string',
            'items.*.text' => 'required_with:items|string|max:500',
            'items.*.checked' => 'required_with:items|boolean',
        ]);

        $note = WorkspaceScheduleNote::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['items' => []]
        );

        if ($validated['action'] === 'save' && array_key_exists('items', $validated)) {
            $note->update(['items' => $validated['items']]);
        }

        return $this->successResponse([
            'action' => $validated['action'],
            'items' => $note->items ?? [],
            'updated_at' => $note->updated_at?->toIso8601String(),
        ], 'Schedule note updated successfully');
    }

    public function quotas(Request $request): JsonResponse
    {
        $quota = WorkspaceScheduleQuota::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['total' => 4, 'used' => 0]
        );

        return $this->successResponse([
            'total' => $quota->total,
            'used' => $quota->used,
            'remaining' => max(0, $quota->total - $quota->used),
        ], 'Schedule quotas retrieved successfully');
    }

    public function availableMentorSlots(Request $request): JsonResponse
    {
        $query = \App\Models\MentorSchedule::query()
            ->where('row_status', 1)
            ->where('slot_status', 'available')
            ->where('start_time', '>', now())
            ->with(['mentor.user:id,name']);

        if ($request->filled('search')) {
            $search = mb_strtolower(trim((string) $request->query('search')));
            $query->whereRaw('LOWER(title) LIKE ?', ["%{$search}%"]);
        }

        $slots = $query->orderBy('start_time')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $slots->items(),
            'meta' => [
                'current_page' => $slots->currentPage(),
                'last_page' => $slots->lastPage(),
                'per_page' => $slots->perPage(),
                'total' => $slots->total(),
            ],
        ]);
    }

    public function bookingRequests(Request $request): JsonResponse
    {
        $requests = WorkspaceBookingRequest::query()
            ->where('user_id', $request->user()->id)
            ->with(['mentor:id,name'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $requests->items(),
            'meta' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
        ]);
    }

    public function createBookingRequest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'subject' => 'required|string|max:150',
            'mentor_id' => 'nullable|integer|exists:users,id',
            'notes' => 'nullable|string|max:2000',
            'scheduled_start' => 'nullable|date',
            'scheduled_end' => 'nullable|date|after_or_equal:scheduled_start',
            'payload' => 'sometimes|array',
        ]);
        $this->ensureMentorUser(isset($validated['mentor_id']) ? (int) $validated['mentor_id'] : null);

        $booking = WorkspaceBookingRequest::create([
            'user_id' => $request->user()->id,
            'mentor_id' => $validated['mentor_id'] ?? null,
            'subject' => $validated['subject'],
            'notes' => $validated['notes'] ?? null,
            'status' => 'pending',
            'scheduled_start' => $validated['scheduled_start'] ?? null,
            'scheduled_end' => $validated['scheduled_end'] ?? null,
            'payload' => $validated['payload'] ?? [],
        ]);

        return $this->successResponse(
            $booking->load('mentor:id,name'),
            'Booking request created successfully',
            201
        );
    }

    public function cancelBookingRequest(Request $request, int $id): JsonResponse
    {
        $booking = WorkspaceBookingRequest::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        if ($booking->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Booking request cannot be cancelled.',
                'data' => null,
            ], 409);
        }

        $booking->update([
            'status' => 'cancelled',
            'cancelled_at' => now(),
        ]);

        return $this->successResponse(
            $booking->fresh('mentor:id,name'),
            'Booking request cancelled successfully'
        );
    }

    public function mentorRequests(Request $request): JsonResponse
    {
        $requests = WorkspaceBookingRequest::query()
            ->where('mentor_id', $request->user()->id)
            ->with(['user:id,name,email'])
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $requests->items(),
            'meta' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
        ]);
    }

    public function respondMentor(Request $request, int $id): JsonResponse
    {
        $booking = WorkspaceBookingRequest::query()
            ->where('mentor_id', $request->user()->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'decision' => 'required|in:approve,reject',
            'mentor_note' => 'nullable|string|max:2000',
        ]);

        if ($booking->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Booking request already reviewed.',
                'data' => null,
            ], 409);
        }

        $booking->update([
            'status' => $validated['decision'] === 'approve' ? 'approved' : 'rejected',
            'mentor_note' => $validated['mentor_note'] ?? null,
            'reviewed_at' => now(),
        ]);

        return $this->successResponse($booking->fresh(['user:id,name,email']), 'Booking request reviewed successfully');
    }

    public function adminRequests(Request $request): JsonResponse
    {
        $query = WorkspaceBookingRequest::query()->with(['user:id,name,email', 'mentor:id,name,email']);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('search')) {
            $search = mb_strtolower(trim((string) $request->query('search')));
            $query->whereRaw('LOWER(subject) LIKE ?', ["%{$search}%"]);
        }

        $requests = $query->latest()->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $requests->items(),
            'meta' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
        ]);
    }

    public function adminReview(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'decision' => 'required|in:approve,reject',
            'mentor_id' => 'nullable|integer|exists:users,id',
            'mentor_fee' => 'nullable|numeric|min:0',
            'admin_note' => 'nullable|string|max:2000',
        ]);
        $this->ensureMentorUser(isset($validated['mentor_id']) ? (int) $validated['mentor_id'] : null);

        $booking = WorkspaceBookingRequest::findOrFail($id);
        if ($booking->status !== 'pending') {
            return response()->json([
                'success' => false,
                'message' => 'Booking request already reviewed.',
                'data' => null,
            ], 409);
        }

        $payload = $booking->payload ?? [];
        $payload['mentor_fee'] = $validated['mentor_fee'] ?? null;

        $booking->update([
            'mentor_id' => $validated['mentor_id'] ?? $booking->mentor_id,
            'status' => $validated['decision'] === 'approve' ? 'approved' : 'rejected',
            'admin_note' => $validated['admin_note'] ?? null,
            'payload' => $payload,
            'reviewed_at' => now(),
        ]);

        return $this->successResponse($booking->fresh(['user:id,name,email', 'mentor:id,name,email']), 'Booking request reviewed successfully');
    }

    private function ensureMentorUser(?int $mentorId): void
    {
        if ($mentorId === null) {
            return;
        }

        $isMentor = User::query()
            ->whereKey($mentorId)
            ->whereHas('roles', fn ($query) => $query->where('name', 'mentor_utama'))
            ->exists();

        if (! $isMentor) {
            throw ValidationException::withMessages([
                'mentor_id' => ['The selected user is not a mentor.'],
            ]);
        }
    }
}
