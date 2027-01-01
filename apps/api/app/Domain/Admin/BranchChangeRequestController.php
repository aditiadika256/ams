<?php

namespace App\Domain\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\BranchChangeRequest;
use App\Models\Mentor;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BranchChangeRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => 'sometimes|in:all,pending,approved,rejected',
        ]);
        $requests = $this->visibleRequests($request->user())
            ->with([
                'user:id,name,email,branch_id',
                'fromBranch:id,name,code',
                'toBranch:id,name,code',
                'fromMentorBranch:id,name,code',
                'toMentorBranch:id,name,code',
                'reviewer:id,name',
            ])
            ->when(
                ($validated['status'] ?? 'pending') !== 'all',
                fn (Builder $query) => $query->where('status', $validated['status'] ?? 'pending')
            )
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

    public function approve(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'decision_note' => 'nullable|string|max:2000',
        ]);

        $branchChangeRequest = DB::transaction(function () use ($request, $id, $validated) {
            $reviewer = $request->user();
            $branchChangeRequest = $this->visibleRequests($reviewer)
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensurePendingAndNotSelfReviewed($branchChangeRequest, $reviewer);

            $user = User::query()->lockForUpdate()->findOrFail($branchChangeRequest->user_id);

            if ($branchChangeRequest->to_branch_id !== null) {
                if ($user->branch_id != $branchChangeRequest->from_branch_id) {
                    abort(409, 'The requester account branch changed after this request was submitted.');
                }

                $accountTarget = Branch::query()
                    ->whereKey($branchChangeRequest->to_branch_id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $accountTarget) {
                    abort(409, 'The requested account branch is no longer active.');
                }

                $user->branch_id = $accountTarget->id;
                $user->save();
            }

            if ($branchChangeRequest->to_mentor_branch_id !== null) {
                $mentor = Mentor::query()
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->first();

                if (! $mentor || $mentor->branch_id != $branchChangeRequest->from_mentor_branch_id) {
                    abort(409, 'The requester mentor branch changed after this request was submitted.');
                }

                $mentorTarget = Branch::query()
                    ->whereKey($branchChangeRequest->to_mentor_branch_id)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if (! $mentorTarget) {
                    abort(409, 'The requested mentor branch is no longer active.');
                }

                $mentor->branch_id = $mentorTarget->id;
                $mentor->save();
            }

            $branchChangeRequest->update([
                'status' => 'approved',
                'reviewed_by' => $reviewer->id,
                'decision_note' => $validated['decision_note'] ?? null,
                'decided_at' => now(),
            ]);

            return $branchChangeRequest->load([
                'user:id,name,email,branch_id',
                'fromBranch:id,name,code',
                'toBranch:id,name,code',
                'fromMentorBranch:id,name,code',
                'toMentorBranch:id,name,code',
                'reviewer:id,name',
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Branch change request approved successfully.',
            'data' => $branchChangeRequest,
        ]);
    }

    public function reject(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'decision_note' => 'nullable|string|max:2000',
        ]);

        $branchChangeRequest = DB::transaction(function () use ($request, $id, $validated) {
            $reviewer = $request->user();
            $branchChangeRequest = $this->visibleRequests($reviewer)
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensurePendingAndNotSelfReviewed($branchChangeRequest, $reviewer);

            $branchChangeRequest->update([
                'status' => 'rejected',
                'reviewed_by' => $reviewer->id,
                'decision_note' => $validated['decision_note'] ?? null,
                'decided_at' => now(),
            ]);

            return $branchChangeRequest->load([
                'user:id,name,email,branch_id',
                'fromBranch:id,name,code',
                'toBranch:id,name,code',
                'fromMentorBranch:id,name,code',
                'toMentorBranch:id,name,code',
                'reviewer:id,name',
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Branch change request rejected.',
            'data' => $branchChangeRequest,
        ]);
    }

    private function visibleRequests(User $reviewer): Builder
    {
        if ($reviewer->can('manage_branches')) {
            return BranchChangeRequest::query();
        }

        abort_unless($reviewer->can('manage_users_branch') && $reviewer->branch_id, 403);

        return BranchChangeRequest::query()
            ->where(function (Builder $query) use ($reviewer) {
                $query->where('from_branch_id', $reviewer->branch_id)
                    ->orWhere('to_branch_id', $reviewer->branch_id)
                    ->orWhere('from_mentor_branch_id', $reviewer->branch_id)
                    ->orWhere('to_mentor_branch_id', $reviewer->branch_id);
            });
    }

    private function ensurePendingAndNotSelfReviewed(
        BranchChangeRequest $branchChangeRequest,
        User $reviewer
    ): void {
        abort_if($branchChangeRequest->status !== 'pending', 409, 'This request has already been reviewed.');
        abort_if($branchChangeRequest->user_id === $reviewer->id, 403);
    }
}
