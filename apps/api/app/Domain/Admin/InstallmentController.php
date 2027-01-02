<?php

namespace App\Domain\Admin;

use App\Actions\Access\RecordAccessEvent;
use App\Actions\Finance\RecordProgramReferralCommission;
use App\Exceptions\InvalidStateTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\InstallmentDueDateUpdateRequest;
use App\Models\EnrollmentInstallmentTracker;
use App\Models\ProgramAccess;
use App\Models\User;
use App\Models\WorkspaceBookingRequest;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Admin - Installment & Drip Lock',
    description: 'Endpoints for student installment payment tracking, access locking, and branch manual bypass'
)]
class InstallmentController extends Controller
{
    #[OA\Get(
        path: '/api/v1/admin/enrollments/installments',
        summary: 'List enrollments with installment tracking statuses',
        tags: ['Admin - Installment & Drip Lock'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['all', 'pending', 'paid', 'overdue', 'bypassed'])),
            new OA\Parameter(name: 'program_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Installments retrieved successfully'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $query = ProgramAccess::with([
            'user:id,name,email',
            'program:id,name,slug,base_price',
            'program.programComponents.definition:id,code',
            'installmentTrackers.installment',
            'installmentTrackers.bypassUser:id,name',
            'batch.sessions:id,program_batch_id,status',
        ]);
        $this->scopeToOperatorBatchBranch($query, $request->user());

        if ($request->filled('program_id')) {
            $query->where('program_id', $request->query('program_id'));
        }

        if ($request->filled('search')) {
            $like = '%'.mb_strtolower(trim((string) $request->query('search'))).'%';
            $query->whereHas('user', function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
            });
        }

        if ($request->filled('status') && $request->query('status') !== 'all') {
            $status = $request->query('status');
            $query->whereHas('installmentTrackers', function ($q) use ($status) {
                $q->where('status', $status);
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $enrollments = $query->latest()->paginate($perPage);

        $data = [];
        foreach ($enrollments->items() as $access) {
            $trackers = $access->installmentTrackers;
            $allPaid = $trackers->isNotEmpty() && $trackers->every(fn ($t) => $t->status === 'paid');
            $hasOverdue = $trackers->contains(fn ($t) => $t->status === 'overdue' || ($t->status === 'pending' && $t->due_date < now()));
            $hasScheduleComponent = $access->program?->programComponents
                ->contains(fn ($component) => $component->is_enabled && $component->definition?->code === 'meeting') ?? false;
            $batchSessions = $access->batch?->sessions
                ->filter(fn ($session) => ($session->status instanceof \BackedEnum ? $session->status->value : $session->status) !== 'CANCELLED')
                ->count() ?? 0;
            $totalSessions = $trackers->isEmpty()
                ? $batchSessions
                : $trackers->sum('session_quota_unlock');
            $unlockedSessions = $trackers->isEmpty()
                ? $batchSessions
                : $trackers->filter(fn ($tracker) => in_array($tracker->status, ['paid', 'bypassed'], true))
                    ->sum('session_quota_unlock');
            if (! $hasScheduleComponent) {
                $totalSessions = 0;
                $unlockedSessions = 0;
            }

            $overallStatus = 'FULL_PAID';
            if ($trackers->isEmpty()) {
                $overallStatus = 'REGULAR_ACCESS';
            } elseif ($hasOverdue) {
                $overallStatus = 'OVERDUE_LOCKED';
            } elseif (! $allPaid) {
                $overallStatus = 'PARTIAL_ACTIVE';
            }

            $data[] = [
                'access_id' => $access->id,
                'user_id' => $access->user_id,
                'user_name' => $access->user?->name,
                'user_email' => $access->user?->email,
                'program_id' => $access->program_id,
                'program_title' => $access->program?->name ?? '-',
                'program_price' => (float) ($access->program?->base_price ?? 0),
                'overall_payment_status' => $overallStatus,
                'access_status' => $access->status instanceof \BackedEnum ? $access->status->value : $access->status,
                'has_schedule_component' => $hasScheduleComponent,
                'total_sessions' => (int) $totalSessions,
                'unlocked_sessions' => (int) $unlockedSessions,
                'starts_at' => $access->starts_at?->toIso8601String(),
                'ends_at' => $access->ends_at?->toIso8601String(),
                'trackers' => $trackers->map(fn ($t) => [
                    'id' => $t->id,
                    'term_number' => $t->term_number_snapshot ?? $t->installment?->term_number,
                    'title' => $t->title_snapshot ?? $t->installment?->title ?? "Termin {$t->term_number_snapshot}",
                    'amount' => (float) ($t->amount_due ?? $t->installment?->amount ?? 0),
                    'amount_paid' => (float) $t->amount_paid,
                    'due_date' => $t->due_date?->toIso8601String(),
                    'paid_at' => $t->paid_at?->toIso8601String(),
                    'status' => $t->status === 'pending' && $t->due_date < now() ? 'overdue' : $t->status,
                    'session_quota_unlock' => (int) $t->session_quota_unlock,
                    'is_unlocked' => in_array($t->status, ['paid', 'bypassed'], true),
                    'bypassed_by' => $t->bypassUser?->name,
                    'bypass_reason' => $t->bypass_reason,
                ]),
            ];
        }

        return response()->json([
            'success' => true,
            'message' => 'Enrollment installments retrieved successfully',
            'data' => $data,
            'meta' => [
                'current_page' => $enrollments->currentPage(),
                'last_page' => $enrollments->lastPage(),
                'per_page' => $enrollments->perPage(),
                'total' => $enrollments->total(),
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/enrollments/installments/{trackerId}/bypass',
        summary: 'Manual bypass an overdue or pending installment term',
        tags: ['Admin - Installment & Drip Lock'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'trackerId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['reason'],
                properties: [
                    new OA\Property(property: 'reason', type: 'string', example: 'Dispensasi perpanjangan dari Kepala Cabang'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Bypass executed successfully'),
            new OA\Response(response: 404, description: 'Tracker not found'),
        ]
    )]
    public function manualBypass(Request $request, $trackerId): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $tracker = DB::transaction(function () use ($request, $trackerId, $validated): ?EnrollmentInstallmentTracker {
            $tracker = $this->lockTrackerForOperator($trackerId, $request->user());
            if (! $tracker) {
                return null;
            }

            if (! in_array($tracker->status, ['pending', 'overdue'], true)) {
                throw new InvalidStateTransitionException('installment', $tracker->status, 'bypassed');
            }

            $tracker->status = 'bypassed';
            $tracker->bypassed_by = $request->user()->id;
            $tracker->bypass_reason = $validated['reason'];
            $tracker->save();

            return $tracker;
        });
        if (! $tracker) {
            return response()->json(['success' => false, 'message' => 'Installment tracker record not found'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Manual bypass granted successfully. Syllabus section unlocked for student.',
            'data' => $tracker,
        ]);
    }

    public function rescheduleDueDate(
        InstallmentDueDateUpdateRequest $request,
        int $trackerId,
        RecordAccessEvent $events,
    ): JsonResponse {
        $validated = $request->validated();
        $tracker = DB::transaction(function () use ($request, $trackerId, $events, $validated): ?EnrollmentInstallmentTracker {
            $tracker = $this->lockTrackerForOperator($trackerId, $request->user());
            if (! $tracker) {
                return null;
            }

            if (! in_array($tracker->status, ['pending', 'overdue'], true)) {
                throw new InvalidStateTransitionException('installment', $tracker->status, 'rescheduled');
            }

            $before = ['due_date' => $tracker->due_date?->toIso8601String()];
            $tracker->due_date = $validated['due_date'];
            if ($tracker->status === 'overdue' && $tracker->due_date->isFuture()) {
                $tracker->status = 'pending';
            }
            $tracker->save();
            $events->handle(
                $tracker->programAccess,
                'installment.due_date_rescheduled',
                $request->user(),
                $validated['reason'],
                $before,
                ['due_date' => $tracker->due_date?->toIso8601String()],
                ['tracker_id' => $tracker->id],
            );

            return $tracker;
        });

        if (! $tracker) {
            return response()->json(['success' => false, 'message' => 'Installment tracker not found'], 404);
        }

        return $this->successResponse($tracker, 'Installment due date rescheduled successfully');
    }

    #[OA\Post(
        path: '/api/v1/admin/enrollments/installments/{trackerId}/mark-paid',
        summary: 'Mark an installment term as paid',
        tags: ['Admin - Installment & Drip Lock'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'trackerId', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'amount_paid', type: 'number', example: 500000),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Marked paid successfully'),
        ]
    )]
    public function markPaid(
        Request $request,
        $trackerId,
        RecordProgramReferralCommission $referralCommissions,
    ): JsonResponse {
        $validated = $request->validate([
            'amount_paid' => 'sometimes|numeric|min:0|decimal:0,2',
        ]);

        $tracker = DB::transaction(function () use ($request, $trackerId, $validated, $referralCommissions): ?EnrollmentInstallmentTracker {
            $tracker = $this->lockTrackerForOperator($trackerId, $request->user());
            if (! $tracker) {
                return null;
            }

            if (! in_array($tracker->status, ['pending', 'overdue'], true)) {
                throw new InvalidStateTransitionException('installment', $tracker->status, 'paid');
            }

            $tracker->load('installment');
            $termAmount = $tracker->amount_due ?? $tracker->installment?->amount;
            if ($termAmount === null) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Installment definition not found.');
            }

            $amountPaid = $validated['amount_paid'] ?? $termAmount;
            if (Money::normalize((string) $amountPaid) !== Money::normalize((string) $termAmount)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'amount_paid' => 'Nominal pembayaran harus sama dengan nominal termin.',
                ]);
            }

            $tracker->status = 'paid';
            $tracker->paid_at = now();
            $tracker->amount_paid = $amountPaid;
            $tracker->save();
            $referralCommissions->forInstallment($tracker);

            return $tracker;
        });
        if (! $tracker) {
            return response()->json(['success' => false, 'message' => 'Installment tracker not found'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Installment payment recorded successfully',
            'data' => $tracker,
        ]);
    }

    public function updateQuotas(Request $request, ProgramAccess $programAccess): JsonResponse
    {
        $validated = $request->validate([
            'quotas' => 'required|array|min:1',
            'quotas.*.tracker_id' => 'required|integer|distinct',
            'quotas.*.session_quota_unlock' => 'required|integer|min:0',
        ]);

        $result = DB::transaction(function () use ($programAccess, $validated): array {
            $access = ProgramAccess::query()->lockForUpdate()->findOrFail($programAccess->id);
            Gate::authorize('manageBranch', $access);
            $requested = collect($validated['quotas'])->keyBy('tracker_id');
            $trackers = EnrollmentInstallmentTracker::query()
                ->where('program_access_id', $access->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($requested->keys()->diff($trackers->keys())->isNotEmpty()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'quotas' => 'Setiap tracker harus menjadi bagian dari enrollment yang dipilih.',
                ]);
            }

            $unlockedQuota = $trackers->sum(function (EnrollmentInstallmentTracker $tracker) use ($requested): int {
                $quota = $requested->has($tracker->id)
                    ? (int) $requested[$tracker->id]['session_quota_unlock']
                    : (int) $tracker->session_quota_unlock;

                return in_array($tracker->status, ['paid', 'bypassed'], true) ? $quota : 0;
            });
            $usedAndReserved = WorkspaceBookingRequest::query()
                ->where('program_access_id', $access->id)
                ->whereIn('status', ['COMPLETED', 'PENDING_ADMIN_REVIEW', 'PENDING_MENTOR_CONFIRMATION', 'BOOKED'])
                ->count();

            if ($unlockedQuota < $usedAndReserved) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'quotas' => 'Kuota terbuka tidak boleh lebih kecil dari sesi yang sudah digunakan atau dipesan.',
                ]);
            }

            foreach ($requested as $trackerId => $quota) {
                $trackers[$trackerId]->update([
                    'session_quota_unlock' => (int) $quota['session_quota_unlock'],
                ]);
            }

            return $trackers->only($requested->keys()->all())->map(fn (EnrollmentInstallmentTracker $tracker): array => [
                'tracker_id' => $tracker->id,
                'session_quota_unlock' => (int) $tracker->session_quota_unlock,
            ])->values()->all();
        });

        return $this->successResponse($result, 'Enrollment session quotas updated successfully');
    }

    private function lockTrackerForOperator(int|string $trackerId, User $user): ?EnrollmentInstallmentTracker
    {
        $tracker = EnrollmentInstallmentTracker::query()->lockForUpdate()->find($trackerId);
        if (! $tracker) {
            return null;
        }

        $access = ProgramAccess::query()->lockForUpdate()->findOrFail($tracker->program_access_id);
        $tracker->setRelation('programAccess', $access);
        Gate::forUser($user)->authorize('manageBranch', $access);

        return $tracker;
    }

    private function scopeToOperatorBatchBranch(Builder $query, User $user): void
    {
        if ($user->hasRole(['superadmin', 'super_admin', 'direktur'])) {
            return;
        }

        if ($user->branch_id === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereHas('batch', fn (Builder $batch) => $batch->where('branch_id', $user->branch_id));
    }
}
