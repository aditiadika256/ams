<?php

namespace App\Domain\Auth;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Mentor;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BranchChangeRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $requests = $request->user()
            ->branchChangeRequests()
            ->with([
                'fromBranch:id,name,code',
                'toBranch:id,name,code',
                'fromMentorBranch:id,name,code',
                'toMentorBranch:id,name,code',
            ])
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

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'to_branch_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('branches', 'id')->where('is_active', true),
            ],
            'to_mentor_branch_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('branches', 'id')->where('is_active', true),
            ],
            'reason' => 'required|string|max:2000',
        ]);

        $branchChangeRequest = DB::transaction(function () use ($request, $validated) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $mentor = Mentor::query()->where('user_id', $user->id)->lockForUpdate()->first();
            $hasAccountTarget = array_key_exists('to_branch_id', $validated);
            $hasMentorTarget = array_key_exists('to_mentor_branch_id', $validated);

            if (! $mentor && $hasMentorTarget) {
                throw ValidationException::withMessages([
                    'to_mentor_branch_id' => ['Only mentor accounts can request an operational branch.'],
                ]);
            }

            if (! $mentor && ! $hasAccountTarget) {
                throw ValidationException::withMessages([
                    'to_branch_id' => ['An account branch destination is required.'],
                ]);
            }

            if ($mentor && ! $hasAccountTarget && ! $hasMentorTarget) {
                throw ValidationException::withMessages([
                    'to_branch_id' => ['Choose an account or operational branch destination.'],
                ]);
            }

            if ($user->branchChangeRequests()->where('status', 'pending')->exists()) {
                abort(409, 'You already have a pending branch change request.');
            }

            $accountTargetId = $validated['to_branch_id'] ?? null;
            $mentorTargetId = $validated['to_mentor_branch_id'] ?? null;
            $targetBranchIds = array_values(array_unique(array_filter(
                [$accountTargetId, $mentorTargetId],
                fn ($branchId) => $branchId !== null
            )));
            $targetBranches = Branch::query()
                ->whereIn('id', $targetBranchIds)
                ->where('is_active', true)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($targetBranches->count() !== count($targetBranchIds)) {
                throw ValidationException::withMessages([
                    'to_branch_id' => ['Each selected destination must be an active branch.'],
                ]);
            }

            $accountBranchChanges = $hasAccountTarget
                && (int) $accountTargetId !== (int) $user->branch_id;
            $mentorBranchChanges = $hasMentorTarget
                && $mentor
                && (int) $mentorTargetId !== (int) $mentor->branch_id;

            if (! $accountBranchChanges && ! $mentorBranchChanges) {
                throw ValidationException::withMessages([
                    'to_branch_id' => ['At least one selected branch must differ from its current assignment.'],
                ]);
            }

            return $user->branchChangeRequests()->create([
                'from_branch_id' => $user->branch_id,
                'to_branch_id' => $accountTargetId,
                'from_mentor_branch_id' => $mentor?->branch_id,
                'to_mentor_branch_id' => $mentorTargetId,
                'reason' => $validated['reason'],
                'status' => 'pending',
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Branch change request submitted successfully.',
            'data' => $branchChangeRequest->load([
                'fromBranch:id,name,code',
                'toBranch:id,name,code',
                'fromMentorBranch:id,name,code',
                'toMentorBranch:id,name,code',
            ]),
        ], 201);
    }
}
