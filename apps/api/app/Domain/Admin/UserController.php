<?php

namespace App\Domain\Admin;

use App\Actions\Access\TransitionProgramAccess;
use App\Enums\AccessStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

/**
 * @OA\Tag(
 *     name="Admin - Users",
 *     description="User Management"
 * )
 */
class UserController extends Controller
{
    /**
     * @OA\Get(
     *     path="/api/v1/admin/users",
     *     tags={"Admin - Users"},
     *     summary="List all users",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="page", in="query", description="Page number", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="limit", in="query", description="Items per page", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="role", in="query", description="Filter by role name", required=false, @OA\Schema(type="string")),
     *     @OA\Parameter(name="branch_id", in="query", description="Filter by branch ID", required=false, @OA\Schema(type="integer")),
     *     @OA\Parameter(name="search", in="query", description="Search by name or email", required=false, @OA\Schema(type="string")),
     *
     *     @OA\Response(response=200, description="List of users")
     * )
     */
    public function index(Request $request)
    {
        $query = User::with(['roles', 'branch', 'profile']);
        $actor = $request->user();

        // Filter by Branch (Scoping)
        if ($request->has('branch_id')) {
            $query->where('branch_id', $request->branch_id);
        }

        if (! $this->isGlobalAdmin($actor) && $actor->branch_id) {
            $query->where('branch_id', $actor->branch_id);
        } elseif (! $this->isGlobalAdmin($actor)) {
            $query->whereNull('branch_id');
        }

        // Filter by Role
        if ($request->has('role')) {
            $query->role($request->role);
        }

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status') && in_array($request->string('status')->toString(), ['active', 'suspend', 'non_active'], true)) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('verified') && in_array($request->string('verified')->toString(), ['verified', 'unverified'], true)) {
            $query->where(fn ($builder) => $request->string('verified')->toString() === 'verified'
                ? $builder->where('is_verified', true)->orWhereNotNull('profile_verified_at')
                : $builder->where('is_verified', false)->whereNull('profile_verified_at'));
        }

        if ($request->boolean('inactive_6m')) {
            $query->where('status', 'active')
                ->where(function ($builder) {
                    $builder->whereNull('last_login_at')
                        ->orWhere('last_login_at', '<=', now()->subMonths(6));
                });
        }

        match ($request->string('sort')->toString()) {
            'name_asc' => $query->orderBy('name'),
            'name_desc' => $query->orderByDesc('name'),
            'id_desc' => $query->orderByDesc('id'),
            'id_asc' => $query->orderBy('id'),
            'created_desc' => $query->latest(),
            'created_asc' => $query->oldest(),
            default => $query->latest(),
        };

        if ($request->has('fields')) {
            $fields = collect(explode(',', $request->query('fields')))
                ->map(fn ($field) => trim($field))
                ->filter()
                ->unique()
                ->values()
                ->all();

            if (! empty($fields)) {
                $query->select($fields);
            }
        } else {
            $query->with(['roles', 'branch']);
        }

        $users = $query->latest()
            ->paginate($this->getLimit($request));

        return $this->paginatedResponse($users, 'Users retrieved successfully');
    }

    /**
     * @OA\Post(
     *     path="/api/v1/admin/users",
     *     tags={"Admin - Users"},
     *     summary="Create a new user",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"name", "email", "password", "role"},
     *
     *             @OA\Property(property="name", type="string", example="John Doe"),
     *             @OA\Property(property="email", type="string", format="email", example="john@example.com"),
     *             @OA\Property(property="password", type="string", format="password", example="password123"),
     *             @OA\Property(property="role", type="string", example="student"),
     *             @OA\Property(property="branch_id", type="integer", nullable=true)
     *         )
     *     ),
     *
     *     @OA\Response(response=201, description="User created successfully")
     * )
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'role' => [
                'required',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
            ],
            'branch_id' => 'nullable|exists:branches,id',
            'status' => ['sometimes', 'string', Rule::in(['active', 'suspend', 'non_active'])],
            'is_verified' => ['sometimes', 'boolean'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        if (! $this->isGlobalAdmin($request->user())) {
            $validated['branch_id'] = $request->user()->branch_id;
        }

        $phone = $validated['phone'] ?? null;
        unset($validated['phone']);
        $validated['password'] = Hash::make($validated['password']);

        $user = User::create($validated);
        $user->assignRole(Role::findByName($validated['role'], 'web'));
        if ($phone !== null) {
            $user->profile()->updateOrCreate(['user_id' => $user->id], ['phone' => $phone]);
        }

        return $this->successResponse($user->load('roles', 'branch'), 'User created successfully', 201);
    }

    /**
     * @OA\Get(
     *     path="/api/v1/admin/users/{id}",
     *     tags={"Admin - Users"},
     *     summary="Get user details",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="User details")
     * )
     */
    public function show($id)
    {
        $user = User::with(['roles', 'branch'])->findOrFail($id);

        if (! $this->canAccessUser(request()->user(), $user)) {
            return response()->json(['message' => 'Unauthorized to view user from another branch'], 403);
        }

        return $this->successResponse($user, 'User details retrieved successfully');
    }

    /**
     * @OA\Put(
     *     path="/api/v1/admin/users/{id}",
     *     tags={"Admin - Users"},
     *     summary="Update a user",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="name", type="string"),
     *             @OA\Property(property="email", type="string", format="email"),
     *             @OA\Property(property="password", type="string", format="password"),
     *             @OA\Property(property="role", type="string"),
     *             @OA\Property(property="branch_id", type="integer"),
     *             @OA\Property(property="status", type="string", enum={"active", "suspend", "non_active"})
     *         )
     *     ),
     *
     *     @OA\Response(response=200, description="User updated successfully")
     * )
     */
    public function update(Request $request, $id, TransitionProgramAccess $transition)
    {
        $user = User::findOrFail($id);

        if (! $this->canAccessUser($request->user(), $user)) {
            return response()->json(['message' => 'Unauthorized to update user from another branch'], 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => ['sometimes', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'password' => 'nullable|string|min:8',
            'role' => [
                'nullable',
                Rule::exists('roles', 'name')->where('guard_name', 'web'),
            ],
            'branch_id' => 'prohibited',
            'status' => ['sometimes', 'string', Rule::in(['active', 'suspend', 'non_active'])],
            'is_verified' => ['sometimes', 'boolean'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        $status = $validated['status'] ?? null;
        unset($validated['status']);
        $phone = array_key_exists('phone', $validated) ? $validated['phone'] : null;
        $phoneSubmitted = array_key_exists('phone', $validated);
        unset($validated['phone']);

        if (isset($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        }

        $user->update($validated);

        if ($status !== null) {
            $user = $this->changeStatus($user, $status, $request->user(), $transition);
        }

        if ($phoneSubmitted) {
            $user->profile()->updateOrCreate(['user_id' => $user->id], ['phone' => $phone]);
        }

        if (array_key_exists('is_verified', $validated)) {
            $validated['profile_verified_at'] = $validated['is_verified'] ? now() : null;
            $user->update([
                'is_verified' => $validated['is_verified'],
                'profile_verified_at' => $validated['profile_verified_at'],
            ]);
        }

        if (isset($validated['role'])) {
            $user->syncRoles([
                Role::findByName($validated['role'], 'web'),
            ]);
        }

        return $this->successResponse($user->load('roles', 'branch'), 'User updated successfully');
    }

    /**
     * @OA\Post(
     *     path="/api/v1/admin/users/{id}/status",
     *     tags={"Admin - Users"},
     *     summary="Update a user's account status",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *             required={"status"},
     *
     *             @OA\Property(property="status", type="string", enum={"active", "suspend", "non_active"})
     *         )
     *     ),
     *
     *     @OA\Response(response=200, description="User status updated successfully"),
     *     @OA\Response(response=422, description="Validation error")
     * )
     */
    public function updateStatus(Request $request, int $id, TransitionProgramAccess $transition): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! $this->canAccessUser($request->user(), $user)) {
            return response()->json(['message' => 'Unauthorized to update user from another branch'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(['active', 'suspend', 'non_active'])],
        ]);

        $user = $this->changeStatus($user, $validated['status'], $request->user(), $transition);

        return $this->successResponse($user->load('roles', 'branch'), 'User status updated successfully');
    }

    private function changeStatus(
        User $user,
        string $status,
        User $actor,
        TransitionProgramAccess $transition,
    ): User {
        return DB::transaction(function () use ($user, $status, $actor, $transition): User {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($status === 'suspend') {
                $accesses = $user->programAccesses()
                    ->active()
                    ->notArchived()
                    ->get();

                foreach ($accesses as $access) {
                    $transition->transition($access, AccessStatus::Suspended, $actor, 'Status akun pengguna disuspend.');
                    $access->update(['suspended_by_user_status' => true]);
                }

                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
            } elseif ($status === 'active') {
                $accesses = $user->programAccesses()
                    ->where('status', AccessStatus::Suspended->value)
                    ->where('suspended_by_user_status', true)
                    ->notArchived()
                    ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                    ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()))
                    ->get();

                foreach ($accesses as $access) {
                    $transition->transition($access, AccessStatus::Active, $actor, 'Status akun pengguna kembali aktif.');
                    $access->update(['suspended_by_user_status' => false]);
                }
            }

            $user->update(['status' => $status]);

            return $user->fresh();
        });
    }

    private function isGlobalAdmin(User $actor): bool
    {
        return $actor->hasAnyRole(['superadmin', 'super_admin', 'direktur']);
    }

    private function canAccessUser(User $actor, User $target): bool
    {
        if ($this->isGlobalAdmin($actor)) {
            return true;
        }

        if ($actor->branch_id) {
            return $target->branch_id === $actor->branch_id;
        }

        return $target->branch_id === null;
    }

    public function updateVerification(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        if (! $this->canAccessUser($request->user(), $user)) {
            return response()->json(['message' => 'Unauthorized to verify user from another branch'], 403);
        }

        $validated = $request->validate([
            'is_verified' => ['required', 'boolean'],
        ]);

        $user->update([
            'is_verified' => $validated['is_verified'],
            'profile_verified_at' => $validated['is_verified'] ? now() : null,
        ]);

        return $this->successResponse(
            $user->fresh(['roles', 'branch', 'profile']),
            $validated['is_verified'] ? 'User profile verified' : 'User profile verification removed'
        );
    }

    public function resetPassword(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);
        if (! $this->canAccessUser($request->user(), $user)) {
            return response()->json(['message' => 'Unauthorized to reset password for user from another branch'], 403);
        }

        $validated = $request->validate([
            'use_default' => ['sometimes', 'boolean'],
            'password' => ['required_unless:use_default,true', 'nullable', 'string', 'min:8'],
        ]);

        $password = ($validated['use_default'] ?? true)
            ? '12345678'
            : $validated['password'];

        $user->update(['password' => Hash::make($password)]);
        $user->tokens()->delete();

        return $this->successResponse(
            ['password_reset' => true],
            'Password reset successfully'
        );
    }

    /**
     * @OA\Delete(
     *     path="/api/v1/admin/users/{id}",
     *     tags={"Admin - Users"},
     *     summary="Delete a user",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Parameter(name="id", in="path", required=true, @OA\Schema(type="integer")),
     *
     *     @OA\Response(response=200, description="User deleted successfully")
     * )
     */
    public function destroy($id)
    {
        $user = User::findOrFail($id);

        if (! $this->canAccessUser(request()->user(), $user)) {
            return response()->json(['message' => 'Unauthorized to delete user from another branch'], 403);
        }

        // Prevent deleting self
        if (auth()->id() == $id) {
            return response()->json(['message' => 'Cannot delete yourself'], 403);
        }

        $user->delete();

        return $this->successResponse(null, 'User deleted successfully');
    }

    /**
     * @OA\Get(
     *     path="/api/v1/admin/branches",
     *     tags={"Admin - Users"},
     *     summary="List all branches",
     *     security={{"bearerAuth":{}}},
     *
     *     @OA\Response(response=200, description="List of branches")
     * )
     */
    public function branches()
    {
        $branches = \App\Models\Branch::where('is_active', true)->get();

        return $this->successResponse($branches, 'Branches retrieved successfully');
    }
}
