<?php

namespace App\Domain\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CohortGroupLeaderRequest;
use App\Http\Requests\Admin\CohortGroupMemberRequest;
use App\Http\Requests\Admin\CohortGroupStoreRequest;
use App\Http\Requests\Admin\CohortGroupUpdateRequest;
use App\Http\Requests\Admin\ParticipantRuleUpdateRequest;
use App\Models\CohortGroup;
use App\Models\CohortGroupMember;
use App\Models\ParticipantRule;
use App\Models\Program;
use App\Models\ProgramAccess;
use App\Models\ProgramBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ParticipantRuleController extends Controller
{
    /**
     * @OA\Get(
     *     path="/api/v1/admin/programs/{program}/batches/{batch}/participants",
     *     security={{"bearerAuth":{}}},
     *     operationId="adminParticipantRosterIndex",
     *     tags={"Participant Rules"},
     *
     *     @OA\Parameter(name="program", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="batch", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="Batch rule, groups, members, and unassigned active accesses.")
     * )
     */
    public function index(Program $program, ProgramBatch $batch): JsonResponse
    {
        $this->assertBatchScope($program, $batch);

        $rule = ParticipantRule::query()
            ->where('program_batch_id', $batch->id)
            ->with(['groups.members.programAccess.user:id,name,email'])
            ->first();

        $available = $batch->accesses()
            ->where('program_id', $program->id)
            ->active()
            ->notArchived()
            ->whereDoesntHave('cohortGroupMembership')
            ->with('user:id,name,email')
            ->orderBy('id')
            ->get();

        return $this->successResponse([
            'rule' => $rule ? ['id' => $rule->id, 'max_group_size' => $rule->max_group_size] : null,
            'groups' => $rule?->groups->map(fn (CohortGroup $group): array => $this->groupData($group))->values() ?? [],
            'available_accesses' => $available->map(fn (ProgramAccess $access): array => $this->accessData($access))->values(),
        ], 'Participant roster retrieved successfully');
    }

    /**
     * @OA\Put(
     *     path="/api/v1/admin/programs/{program}/batches/{batch}/participants/rule",
     *     security={{"bearerAuth":{}}},
     *     operationId="adminParticipantRuleUpdate",
     *     tags={"Participant Rules"},
     *
     *     @OA\Parameter(name="program", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="batch", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"max_group_size"}, @OA\Property(property="max_group_size", type="integer", minimum=1, maximum=1000))),
     *
     *     @OA\Response(response=200, description="Participant group-size rule saved.")
     * )
     */
    public function updateRule(
        ParticipantRuleUpdateRequest $request,
        Program $program,
        ProgramBatch $batch,
    ): JsonResponse {
        $this->assertBatchScope($program, $batch);
        $maxGroupSize = (int) $request->validated('max_group_size');

        if ($batch->capacity !== null && $maxGroupSize > $batch->capacity) {
            throw ValidationException::withMessages([
                'max_group_size' => 'Ukuran grup tidak boleh melebihi kapasitas batch.',
            ]);
        }

        $rule = DB::transaction(function () use ($batch, $maxGroupSize): ParticipantRule {
            $rule = ParticipantRule::query()->firstOrNew(['program_batch_id' => $batch->id]);
            $hasOversizedGroup = $rule->exists && $rule->groups()
                ->withCount('members')
                ->get()
                ->contains(fn (CohortGroup $group): bool => $group->members_count > $maxGroupSize);

            if ($hasOversizedGroup) {
                throw ValidationException::withMessages([
                    'max_group_size' => 'Ukuran grup tidak boleh lebih kecil dari roster yang sudah ditetapkan.',
                ]);
            }

            $rule->max_group_size = $maxGroupSize;
            $rule->save();

            return $rule;
        });

        return $this->successResponse(
            ['id' => $rule->id, 'max_group_size' => $rule->max_group_size],
            'Participant rule saved successfully',
        );
    }

    /**
     * @OA\Post(
     *     path="/api/v1/admin/programs/{program}/batches/{batch}/participants/groups",
     *     security={{"bearerAuth":{}}},
     *     operationId="adminCohortGroupStore",
     *     tags={"Participant Rules"},
     *
     *     @OA\Parameter(name="program", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="batch", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"name"}, @OA\Property(property="name", type="string", maxLength=120))),
     *
     *     @OA\Response(response=201, description="Cohort group created.")
     * )
     */
    public function storeGroup(
        CohortGroupStoreRequest $request,
        Program $program,
        ProgramBatch $batch,
    ): JsonResponse {
        $this->assertBatchScope($program, $batch);
        $rule = $this->ruleForBatch($batch);
        $name = $request->validated('name');

        validator(['name' => $name], [
            'name' => ['required', 'string', 'max:120', Rule::unique('cohort_groups')->where('participant_rule_id', $rule->id)],
        ])->validate();

        $group = $rule->groups()->create(['name' => $name]);

        return $this->createdResponse($this->groupData($group), 'Cohort group created successfully');
    }

    /**
     * @OA\Put(
     *     path="/api/v1/admin/programs/{program}/batches/{batch}/participants/groups/{groupId}",
     *     security={{"bearerAuth":{}}},
     *     operationId="adminCohortGroupUpdate",
     *     tags={"Participant Rules"},
     *
     *     @OA\Parameter(name="program", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="batch", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="groupId", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"name"}, @OA\Property(property="name", type="string", maxLength=120))),
     *
     *     @OA\Response(response=200, description="Cohort group renamed.")
     * )
     */
    public function updateGroup(
        CohortGroupUpdateRequest $request,
        Program $program,
        ProgramBatch $batch,
        int $groupId,
    ): JsonResponse {
        $this->assertBatchScope($program, $batch);
        $group = $this->groupForBatch($batch, $groupId);
        $name = $request->validated('name');

        validator(['name' => $name], [
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('cohort_groups')->where('participant_rule_id', $group->participant_rule_id)->ignore($group->id),
            ],
        ])->validate();

        $group->update(['name' => $name]);

        return $this->successResponse(
            $this->groupData($group->fresh()->load('members.programAccess.user')),
            'Cohort group updated successfully',
        );
    }

    /**
     * @OA\Delete(
     *     path="/api/v1/admin/programs/{program}/batches/{batch}/participants/groups/{groupId}",
     *     security={{"bearerAuth":{}}},
     *     operationId="adminCohortGroupDestroy",
     *     tags={"Participant Rules"},
     *
     *     @OA\Parameter(name="program", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="batch", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="groupId", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=204, description="Empty cohort group deleted.")
     * )
     */
    public function destroyGroup(Program $program, ProgramBatch $batch, int $groupId): JsonResponse
    {
        $this->assertBatchScope($program, $batch);
        $group = $this->groupForBatch($batch, $groupId);

        if ($group->members()->exists()) {
            throw ValidationException::withMessages([
                'group' => 'Kosongkan roster sebelum menghapus grup.',
            ]);
        }

        $group->update(['leader_program_access_id' => null]);
        $group->delete();

        return $this->noContentResponse();
    }

    /**
     * @OA\Post(
     *     path="/api/v1/admin/programs/{program}/batches/{batch}/participants/groups/{groupId}/members",
     *     security={{"bearerAuth":{}}},
     *     operationId="adminCohortGroupMemberStore",
     *     tags={"Participant Rules"},
     *
     *     @OA\Parameter(name="program", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="batch", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="groupId", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"program_access_id"}, @OA\Property(property="program_access_id", type="integer"))),
     *
     *     @OA\Response(response=201, description="Active batch access assigned to the cohort group.")
     * )
     */
    public function storeMember(
        CohortGroupMemberRequest $request,
        Program $program,
        ProgramBatch $batch,
        int $groupId,
    ): JsonResponse {
        $this->assertBatchScope($program, $batch);
        $membership = DB::transaction(function () use ($request, $program, $batch, $groupId): CohortGroupMember {
            $group = $this->groupForBatch($batch, $groupId, lock: true);
            $access = $batch->accesses()
                ->where('program_id', $program->id)
                ->active()
                ->notArchived()
                ->whereKey($request->validated('program_access_id'))
                ->lockForUpdate()
                ->first();

            if (! $access) {
                throw ValidationException::withMessages([
                    'program_access_id' => 'Peserta harus memiliki ProgramAccess aktif pada batch ini.',
                ]);
            }

            if (CohortGroupMember::query()->where('program_access_id', $access->id)->exists()) {
                throw ValidationException::withMessages([
                    'program_access_id' => 'Akses peserta sudah ditempatkan di grup lain.',
                ]);
            }

            if ($group->members()->count() >= $group->rule->max_group_size) {
                throw ValidationException::withMessages([
                    'program_access_id' => 'Kuota grup sudah penuh.',
                ]);
            }

            return $group->members()->create(['program_access_id' => $access->id]);
        });

        return $this->createdResponse(
            $this->memberData($membership->load('programAccess.user')),
            'Participant assigned successfully',
        );
    }

    /**
     * @OA\Delete(
     *     path="/api/v1/admin/programs/{program}/batches/{batch}/participants/groups/{groupId}/members/{programAccess}",
     *     security={{"bearerAuth":{}}},
     *     operationId="adminCohortGroupMemberDestroy",
     *     tags={"Participant Rules"},
     *
     *     @OA\Parameter(name="program", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="batch", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="groupId", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="programAccess", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=204, description="Participant removed from the cohort group.")
     * )
     */
    public function destroyMember(
        Program $program,
        ProgramBatch $batch,
        int $groupId,
        int $programAccess,
    ): JsonResponse {
        $this->assertBatchScope($program, $batch);
        DB::transaction(function () use ($batch, $groupId, $programAccess): void {
            $group = $this->groupForBatch($batch, $groupId, lock: true);
            $membership = $group->members()->where('program_access_id', $programAccess)->firstOrFail();

            if ($group->leader_program_access_id === $programAccess) {
                $group->update(['leader_program_access_id' => null]);
            }

            $membership->delete();
        });

        return $this->noContentResponse();
    }

    /**
     * @OA\Put(
     *     path="/api/v1/admin/programs/{program}/batches/{batch}/participants/groups/{groupId}/leader",
     *     security={{"bearerAuth":{}}},
     *     operationId="adminCohortGroupLeaderUpdate",
     *     tags={"Participant Rules"},
     *
     *     @OA\Parameter(name="program", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="batch", in="path", required=true, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="groupId", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(required=true, @OA\JsonContent(required={"program_access_id"}, @OA\Property(property="program_access_id", type="integer", nullable=true))),
     *
     *     @OA\Response(response=200, description="Group leader assigned or cleared.")
     * )
     */
    public function updateLeader(
        CohortGroupLeaderRequest $request,
        Program $program,
        ProgramBatch $batch,
        int $groupId,
    ): JsonResponse {
        $this->assertBatchScope($program, $batch);
        $group = $this->groupForBatch($batch, $groupId);
        $accessId = $request->validated('program_access_id');

        if ($accessId !== null && ! $group->members()->where('program_access_id', $accessId)->exists()) {
            throw ValidationException::withMessages([
                'program_access_id' => 'Ketua harus merupakan anggota grup.',
            ]);
        }

        $group->update(['leader_program_access_id' => $accessId]);

        return $this->successResponse(
            $this->groupData($group->fresh()->load('members.programAccess.user')),
            'Group leader updated successfully',
        );
    }

    private function assertBatchScope(Program $program, ProgramBatch $batch): void
    {
        abort_unless($batch->program_id === $program->id, 404);
    }

    private function ruleForBatch(ProgramBatch $batch): ParticipantRule
    {
        $rule = ParticipantRule::query()
            ->where('program_batch_id', $batch->id)
            ->first();

        if (! $rule) {
            throw ValidationException::withMessages([
                'max_group_size' => 'Simpan aturan ukuran grup sebelum membuat roster.',
            ]);
        }

        return $rule;
    }

    private function groupForBatch(ProgramBatch $batch, int $groupId, bool $lock = false): CohortGroup
    {
        $rule = $this->ruleForBatch($batch);
        $query = $rule->groups()->whereKey($groupId);

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    private function groupData(CohortGroup $group): array
    {
        $members = $group->relationLoaded('members') ? $group->members : collect();

        return [
            'id' => $group->id,
            'name' => $group->name,
            'leader_program_access_id' => $group->leader_program_access_id,
            'member_count' => $members->count(),
            'members' => $members->map(
                fn (CohortGroupMember $member): array => $this->memberData($member, $group->leader_program_access_id),
            )->values(),
        ];
    }

    private function memberData(CohortGroupMember $member, ?int $leaderProgramAccessId = null): array
    {
        $access = $member->programAccess;

        return [
            'program_access_id' => $access->id,
            'status' => $access->status->value,
            'is_leader' => $leaderProgramAccessId === $access->id,
            'user' => [
                'id' => $access->user->id,
                'name' => $access->user->name,
                'email' => $access->user->email,
            ],
        ];
    }

    private function accessData(ProgramAccess $access): array
    {
        return [
            'id' => $access->id,
            'user_id' => $access->user_id,
            'status' => $access->status->value,
            'user' => [
                'id' => $access->user->id,
                'name' => $access->user->name,
                'email' => $access->user->email,
            ],
        ];
    }
}
