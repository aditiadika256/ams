<?php

namespace App\Domain\Workspace;

use App\Enums\WalletType;
use App\Http\Controllers\Controller;
use App\Models\Mentor;
use App\Models\MentorSchedule;
use App\Models\User;
use App\Models\WorkspaceBookingRequest;
use App\Models\WorkspaceScheduleNote;
use App\Models\WorkspaceSchedulePreference;
use App\Models\WorkspaceScheduleQuota;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class WorkspaceScheduleBookingController extends Controller
{
    public function __construct(
        private readonly WorkspaceBookingService $bookingService,
        private readonly \App\Domain\Finance\WalletService $walletService,
    ) {}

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
        $studentWallet = $this->walletService->getOrCreateWallet($request->user(), WalletType::Student);
        $mentors = $this->mentorOptions();

        return $this->successResponse([
            'total' => $quota->total,
            'used' => $quota->used,
            'remaining' => max(0, $quota->total - $quota->used),
            'quotas' => $this->bookingService->quotaSummaries($request->user()),
            'mentors' => $mentors,
            'wallet_balance' => (float) $studentWallet->balance,
            'wallet_pending' => (float) $studentWallet->pending_balance,
        ], 'Schedule quotas retrieved successfully');
    }

    public function availableMentorSlots(Request $request): JsonResponse
    {
        $query = MentorSchedule::query()
            ->where('row_status', 1)
            ->where('slot_status', 'available')
            ->where('start_time', '>', now())
            ->with(['mentor.user:id,name', 'physicalRoom:id,room_name']);

        if ($request->filled('search')) {
            $search = mb_strtolower(trim((string) $request->query('search')));
            $like = "%{$search}%";
            $query->where(function (Builder $slots) use ($like): void {
                $slots->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(learning_topic) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(location) LIKE ?', [$like])
                    ->orWhereHas('mentor.user', fn (Builder $user) => $user->whereRaw('LOWER(name) LIKE ?', [$like]));
            });
        }

        $slots = $query->orderBy('start_time')->paginate(20);

        return response()->json([
            'success' => true,
            'data' => collect($slots->items())->map(fn (MentorSchedule $slot): array => [
                'id' => $slot->id,
                'mentor_id' => $slot->mentor?->user_id,
                'date' => $slot->start_time?->toDateString(),
                'start_time' => $slot->start_time?->format('H:i'),
                'end_time' => $slot->end_time?->format('H:i'),
                'duration_minutes' => $slot->duration_minutes,
                'teaching_mode' => $slot->physical_room_id ? 'OFFLINE' : 'ONLINE',
                'slot_status' => $slot->slot_status,
                'location' => $slot->location ?? $slot->physicalRoom?->room_name,
                'learning_topic' => $slot->learning_topic ?? $slot->subject ?? $slot->title,
                'mentor' => $slot->mentor?->user ? [
                    'id' => $slot->mentor->user_id,
                    'name' => $slot->mentor->user->name,
                    'specialization' => $slot->mentor->specialization,
                ] : null,
            ])->values(),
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
            ->with([
                'user:id,name,email',
                'mentor:id,name,email',
                'mentorProfile:user_id,specialization,is_active',
                'programAccess.program:id,name,slug',
                'walletHold:id,amount,status,reason',
            ])
            ->latest('id')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => collect($requests->items())->map(fn (WorkspaceBookingRequest $booking): array => $this->bookingData($booking))->values(),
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
        if (! $request->has('source_flow')) {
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

        $validated = $request->validate([
            'source_flow' => 'required|in:STUDENT_REQUEST,MENTOR_SLOT',
            'program_access_id' => 'required|integer|exists:program_accesses,id',
            'available_time_id' => 'required_if:source_flow,MENTOR_SLOT|nullable|integer|exists:mentor_schedules,id',
            'mentor_id' => 'nullable|integer|exists:users,id',
            'topic' => 'required|string|max:255',
            'requested_date' => 'required_if:source_flow,STUDENT_REQUEST|nullable|date|after_or_equal:today',
            'start_time' => 'required_if:source_flow,STUDENT_REQUEST|nullable|date_format:H:i',
            'end_time' => 'required_if:source_flow,STUDENT_REQUEST|nullable|date_format:H:i',
            'mode' => 'required_if:source_flow,STUDENT_REQUEST|nullable|in:ONLINE,OFFLINE',
            'location' => 'nullable|string|max:255',
            'student_offered_fee' => 'required|numeric|min:1000|max:9999999999.99',
            'student_note' => 'nullable|string|max:2000',
            'pin' => 'required|digits:6',
        ]);
        $this->ensureMentorUser(isset($validated['mentor_id']) ? (int) $validated['mentor_id'] : null);

        $booking = $this->bookingService->create($request->user(), $validated);

        return $this->successResponse(
            $this->bookingData($booking),
            'Booking request created successfully',
            201
        );
    }

    public function cancelBookingRequest(Request $request, int $id): JsonResponse
    {
        $booking = $this->bookingService->cancel($request->user(), $id);

        return $this->successResponse(
            $booking->source_flow ? $this->bookingData($booking) : $booking,
            'Booking request cancelled successfully'
        );
    }

    public function mentorRequests(Request $request): JsonResponse
    {
        $requests = WorkspaceBookingRequest::query()
            ->where('mentor_id', $request->user()->id)
            ->with([
                'user:id,name,email',
                'mentor:id,name,email',
                'mentorProfile:user_id,specialization,is_active',
                'programAccess.program:id,name,slug',
                'walletHold:id,amount,status,reason',
            ])
            ->latest('id')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => collect($requests->items())->map(fn (WorkspaceBookingRequest $booking): array => $this->bookingData($booking))->values(),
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
        $validated = $request->validate([
            'decision' => 'required|in:approve,reject',
            'mentor_note' => 'nullable|string|max:2000',
        ]);

        $booking = $this->bookingService->respond($request->user(), $id, $validated);

        return $this->successResponse(
            $booking->source_flow ? $this->bookingData($booking) : $booking,
            'Booking request reviewed successfully'
        );
    }

    public function completeMentorBooking(Request $request, int $id): JsonResponse
    {
        $booking = $this->bookingService->complete($request->user(), $id);

        return $this->successResponse(
            $this->bookingData($booking),
            'Booking completed and escrow settled successfully'
        );
    }

    public function adminRequests(Request $request): JsonResponse
    {
        $query = WorkspaceBookingRequest::query()->with([
            'user:id,name,email',
            'mentor:id,name,email',
            'mentorProfile:user_id,specialization,is_active',
            'programAccess.program:id,name,slug',
            'walletHold:id,amount,status,reason',
        ]);

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $query->where('status', $request->query('status'));
        }
        if ($request->filled('search')) {
            $like = '%'.mb_strtolower(trim((string) $request->query('search'))).'%';
            $query->where(function (Builder $searchQuery) use ($like): void {
                $searchQuery->whereRaw('LOWER(topic) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(subject) LIKE ?', [$like])
                    ->orWhereHas('user', fn (Builder $user) => $user
                        ->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like]))
                    ->orWhereHas('mentor', fn (Builder $mentor) => $mentor
                        ->whereRaw('LOWER(name) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(email) LIKE ?', [$like]));
            });
        }

        $requests = $query->latest('id')->paginate(20);
        $active = WorkspaceBookingRequest::query()
            ->whereIn('status', ['PENDING_ADMIN_REVIEW', 'PENDING_MENTOR_CONFIRMATION', 'BOOKED'])
            ->with('walletHold:id,amount,status')
            ->get(['id', 'status', 'wallet_hold_id']);

        return $this->successResponse([
            'data' => collect($requests->items())->map(fn (WorkspaceBookingRequest $booking): array => $this->bookingData($booking))->values(),
            'meta' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
            'mentors' => $this->mentorOptions(),
            'summary' => [
                'pending_admin' => $active->where('status', 'PENDING_ADMIN_REVIEW')->count(),
                'pending_mentor' => $active->where('status', 'PENDING_MENTOR_CONFIRMATION')->count(),
                'booked' => $active->where('status', 'BOOKED')->count(),
                'total_escrow_held' => (float) $active
                    ->filter(fn (WorkspaceBookingRequest $booking): bool => $booking->walletHold?->status === 'held')
                    ->sum(fn (WorkspaceBookingRequest $booking): float => (float) $booking->walletHold->amount),
            ],
        ], 'Booking requests retrieved successfully');
    }

    public function adminReview(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'decision' => 'required|in:approve,reject',
            'mentor_id' => 'nullable|integer|exists:users,id',
            'student_fee' => 'nullable|numeric|min:1000|max:9999999999.99',
            'mentor_fee' => 'nullable|numeric|min:0|max:9999999999.99',
            'admin_note' => 'nullable|string|max:2000',
        ]);
        $this->ensureMentorUser(isset($validated['mentor_id']) ? (int) $validated['mentor_id'] : null);

        $booking = $this->bookingService->review($request->user(), $id, $validated);

        return $this->successResponse(
            $booking->source_flow ? $this->bookingData($booking) : $booking,
            'Booking request reviewed successfully'
        );
    }

    private function mentorOptions(): array
    {
        return Mentor::query()
            ->where('is_active', true)
            ->with('user:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn (Mentor $mentor): array => [
                'id' => $mentor->user_id,
                'name' => $mentor->user?->name ?? '',
                'specialization' => $mentor->specialization,
                'hourly_rate' => 0,
            ])
            ->values()
            ->all();
    }

    private function bookingData(WorkspaceBookingRequest $booking): array
    {
        if (! $booking->source_flow) {
            return [
                'id' => $booking->id,
                'source_flow' => 'STUDENT_REQUEST',
                'program_access_id' => null,
                'program_id' => null,
                'requested_date' => $booking->scheduled_start?->toDateString(),
                'start_time' => $booking->scheduled_start?->format('H:i'),
                'end_time' => $booking->scheduled_end?->format('H:i'),
                'mode' => null,
                'location' => null,
                'student_user_id' => $booking->user_id,
                'mentor_id' => $booking->mentor_id,
                'topic' => $booking->subject,
                'status' => match ($booking->status) {
                    'pending' => 'PENDING_ADMIN_REVIEW',
                    'approved' => 'BOOKED',
                    'rejected' => 'REJECTED_BY_ADMIN',
                    'cancelled' => 'CANCELLED',
                    default => $booking->status,
                },
                'student_offered_fee' => 0,
                'student_note' => $booking->notes,
                'created_at' => $booking->created_at?->toIso8601String(),
                'updated_at' => $booking->updated_at?->toIso8601String(),
            ];
        }

        return [
            'id' => $booking->id,
            'source_flow' => $booking->source_flow,
            'program_access_id' => $booking->program_access_id,
            'program_id' => $booking->programAccess?->program_id,
            'student_user_id' => $booking->user_id,
            'mentor_id' => $booking->mentor_id,
            'available_time_id' => $booking->available_time_id,
            'requested_date' => $booking->requested_date?->toDateString(),
            'start_time' => $booking->start_time ? substr((string) $booking->start_time, 0, 5) : null,
            'end_time' => $booking->end_time ? substr((string) $booking->end_time, 0, 5) : null,
            'mode' => $booking->mode,
            'location' => $booking->location,
            'topic' => $booking->topic,
            'student_offered_fee' => (float) $booking->student_offered_fee,
            'admin_approved_student_fee' => $booking->admin_approved_student_fee === null ? null : (float) $booking->admin_approved_student_fee,
            'mentor_fee' => $booking->mentor_fee === null ? null : (float) $booking->mentor_fee,
            'platform_margin' => $booking->platform_margin === null ? null : (float) $booking->platform_margin,
            'wallet_hold_id' => $booking->wallet_hold_id,
            'session_id' => null,
            'status' => $booking->status,
            'student_note' => $booking->student_note,
            'admin_note' => $booking->admin_note,
            'mentor_note' => $booking->mentor_note,
            'created_at' => $booking->created_at?->toIso8601String(),
            'updated_at' => $booking->updated_at?->toIso8601String(),
            'student' => $booking->user ? [
                'id' => $booking->user->id,
                'name' => $booking->user->name,
                'email' => $booking->user->email,
            ] : null,
            'mentor' => $booking->mentor ? [
                'id' => $booking->mentor->id,
                'name' => $booking->mentor->name,
                'specialization' => $booking->mentorProfile?->specialization ?? '',
                'hourly_rate' => 0,
            ] : null,
            'program' => $booking->programAccess?->program ? [
                'id' => $booking->programAccess->program->id,
                'name' => $booking->programAccess->program->name,
                'slug' => $booking->programAccess->program->slug,
            ] : null,
            'wallet_hold' => $booking->walletHold ? [
                'id' => $booking->walletHold->id,
                'amount' => (float) $booking->walletHold->amount,
                'status' => $booking->walletHold->status,
                'reason' => $booking->walletHold->reason,
            ] : null,
        ];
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
