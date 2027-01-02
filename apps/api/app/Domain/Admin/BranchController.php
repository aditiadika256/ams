<?php

namespace App\Domain\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class BranchController extends Controller
{
    private const GLOBAL_ROLES = ['superadmin', 'super_admin', 'direktur'];

    private const STAFF_SLOTS = [
        'manajer_cabang' => 'Manajer Cabang',
        'admin_operasional' => 'Administrasi Operasional',
        'admin_keuangan' => 'Administrasi Keuangan',
        'admin_kemitraan' => 'Administrasi Kemitraan',
        'admin_pemasaran' => 'Administrasi Pemasaran',
        'mentor_utama' => 'Mentor Utama',
    ];

    public function index(Request $request): JsonResponse
    {
        $query = Branch::query();

        if (! $this->isGlobalUser($request->user()) && $request->user()->branch_id) {
            $query->whereKey($request->user()->branch_id);
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->query('status') === 'active') {
            $query->where('is_active', true);
        } elseif ($request->query('status') === 'inactive') {
            $query->where('is_active', false);
        }

        if ($request->filled('type') && $request->query('type') !== 'all') {
            $query->where('type', $request->query('type'));
        }

        $branches = $query->orderBy('id')->get()
            ->map(fn (Branch $branch): array => $this->serializeAdminBranch($branch))
            ->values();

        return $this->successResponse($branches, 'Branches retrieved successfully');
    }

    public function show(Request $request, Branch $branch): JsonResponse
    {
        if (! $this->canAccessBranch($request->user(), $branch)) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $data = $this->serializeAdminBranch($branch);

        return $this->successResponse($data, 'Branch retrieved successfully');
    }

    public function store(Request $request): JsonResponse
    {
        if (! $this->isGlobalUser($request->user())) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $validated = $this->validateBranch($request);
        $validated['created_by'] = $request->user()->id;
        $validated['updated_by'] = $request->user()->id;
        $validated['row_status'] = ($validated['is_active'] ?? true) ? 1 : 0;

        $branch = Branch::create($validated);

        return $this->successResponse($this->serializeAdminBranch($branch), 'Branch created successfully', 201);
    }

    public function update(Request $request, Branch $branch): JsonResponse
    {
        if (! $this->canAccessBranch($request->user(), $branch)) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $validated = $this->validateBranch($request, $branch);
        $validated['updated_by'] = $request->user()->id;
        if (array_key_exists('is_active', $validated)) {
            $validated['row_status'] = $validated['is_active'] ? 1 : 0;
        }

        $branch->update($validated);

        return $this->successResponse($this->serializeAdminBranch($branch->fresh()), 'Branch updated successfully');
    }

    public function destroy(Request $request, Branch $branch): JsonResponse
    {
        if (! $this->isGlobalUser($request->user())) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $inUse = $branch->users()->exists()
            || $branch->hasMany(\App\Models\PhysicalRoom::class)->exists();

        if ($inUse) {
            return response()->json([
                'success' => false,
                'message' => 'Cabang tidak dapat dihapus karena masih digunakan.',
            ], 409);
        }

        $branch->delete();

        return $this->successResponse(['id' => $branch->id, 'deleted' => true], 'Branch deleted successfully');
    }

    public function uploadPhoto(Request $request): JsonResponse
    {
        $request->validate([
            'photo' => ['required', 'image', 'max:5120'],
        ]);

        $path = $request->file('photo')->store('branch-photos', 'public');

        return $this->successResponse([
            'url' => Storage::disk('public')->url($path),
        ], 'Branch photo uploaded successfully');
    }

    public function assignStaff(Request $request, Branch $branch): JsonResponse
    {
        if (! $this->canAccessBranch($request->user(), $branch)) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $validated = $request->validate([
            'role' => ['required', 'string', Rule::in(array_keys(self::STAFF_SLOTS))],
            'user_id' => ['nullable', 'integer', 'exists:users,id', 'required_without:name'],
            'name' => ['nullable', 'string', 'max:255', 'required_without:user_id'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email', 'required_with:name'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $user = isset($validated['user_id'])
            ? User::findOrFail($validated['user_id'])
            : User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make(Str::random(32)),
                'branch_id' => $branch->id,
                'status' => 'active',
            ]);

        if (isset($validated['user_id']) && ! $this->isGlobalUser($request->user()) && (int) $user->branch_id !== (int) $branch->id) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden',
            ], 403);
        }

        $user->branch_id = $branch->id;
        if (isset($validated['phone'])) {
            $user->profile()->updateOrCreate(
                ['user_id' => $user->id],
                ['phone' => $validated['phone']]
            );
        }
        $user->save();

        $user->assignRole(
            Role::findOrCreate($validated['role'], 'web'),
            Role::findOrCreate($validated['role'], 'sanctum')
        );

        return $this->successResponse(
            $this->serializeAdminBranch($branch->fresh()),
            'Branch staff assigned successfully'
        );
    }

    public function removeStaff(Request $request, Branch $branch, User $user): JsonResponse
    {
        if (! $this->canAccessBranch($request->user(), $branch)) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }
        if (! $this->isGlobalUser($request->user()) && (int) $user->branch_id !== (int) $branch->id) {
            return response()->json(['success' => false, 'message' => 'Forbidden'], 403);
        }

        $roleName = (string) $request->query('role');
        if (! array_key_exists($roleName, self::STAFF_SLOTS) || ! $user->hasRole($roleName)) {
            return response()->json(['success' => false, 'message' => 'Staff assignment not found'], 404);
        }

        foreach (['web', 'sanctum'] as $guard) {
            if (Role::where('name', $roleName)->where('guard_name', $guard)->exists()) {
                $user->removeRole(Role::findByName($roleName, $guard));
            }
        }
        if ($user->branch_id === $branch->id) {
            $user->branch_id = null;
            $user->save();
        }

        return $this->successResponse(
            $this->serializeAdminBranch($branch->fresh()),
            'Branch staff removed successfully'
        );
    }

    private function validateBranch(Request $request, ?Branch $branch = null): array
    {
        $rules = [
            'code' => ['sometimes', 'nullable', 'string', 'max:50', Rule::unique('branches', 'code')->ignore($branch?->id)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'string', Rule::in(['Core', 'Chapter', 'Partnership'])],
            'province' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'maps_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'front_photo_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'operational_whatsapp' => ['sometimes', 'nullable', 'string', 'max:30'],
            'operational_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'pj_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'pj_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'pj_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'expires_at' => ['sometimes', 'nullable', 'date'],
            'manager_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'row_status' => ['sometimes', 'integer', Rule::in([0, 1])],
            'is_active' => ['sometimes', 'boolean'],
        ];

        if ($branch === null) {
            $rules['code'][] = 'required';
            $rules['name'][0] = 'required';
        }

        return $request->validate($rules);
    }

    private function serializeAdminBranch(Branch $branch): array
    {
        $branch->loadMissing('manager');
        $data = $branch->toArray();
        $data['row_status'] = $branch->row_status ?? ($branch->is_active ? 1 : 0);
        $data['manager_name'] = $branch->manager?->name;
        $data['manager_email'] = $branch->manager?->email;
        $data['manager_phone'] = $branch->manager?->phone;
        $data['days_remaining'] = $branch->expires_at
            ? (int) now()->startOfDay()->diffInDays($branch->expires_at->startOfDay(), false)
            : null;
        $data['is_expired'] = $branch->expires_at ? $branch->expires_at->isPast() : false;
        $data['total_users'] = User::where('branch_id', $branch->id)->count();
        $data['total_students'] = User::where('branch_id', $branch->id)
            ->whereHas('roles', fn ($query) => $query->where('name', 'member')->where('guard_name', 'web'))
            ->count();
        $data['total_mentor_utama'] = User::where('branch_id', $branch->id)
            ->whereHas('roles', fn ($query) => $query->where('name', 'mentor_utama')->where('guard_name', 'web'))
            ->count();
        $data['total_mentor_harian'] = User::where('branch_id', $branch->id)
            ->whereHas('roles', fn ($query) => $query->where('name', 'mentor_harian')->where('guard_name', 'web'))
            ->count();
        $data['total_mentors'] = $data['total_mentor_utama'] + $data['total_mentor_harian'];
        $data['total_wallet_balance'] = \App\Models\Wallet::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->sum('balance');
        $data['total_points_balance'] = \App\Models\PointWallet::query()
            ->join('users', 'users.id', '=', 'point_wallets.user_id')
            ->where('users.branch_id', $branch->id)
            ->sum('point_wallets.balance');
        $data['total_orders'] = \App\Models\Order::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->count();
        $data['total_revenue'] = \App\Models\Order::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->where('status', 'paid')
            ->sum('total');
        $data['staff'] = collect(self::STAFF_SLOTS)->map(function (string $label, string $role) use ($branch): array {
            $members = User::where('branch_id', $branch->id)
                ->whereHas('roles', fn ($query) => $query
                    ->where('name', $role)
                    ->where('guard_name', 'web'))
                ->with('profile')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->profile?->phone,
                ])
                ->values()
                ->all();

            return ['role' => $role, 'label' => $label, 'members' => $members];
        })->values()->all();
        $data['activities'] = [];

        return $data;
    }

    private function isGlobalUser(?User $user): bool
    {
        return $user !== null
            && (method_exists($user, 'hasAnyRole') ? $user->hasAnyRole(self::GLOBAL_ROLES) : false);
    }

    private function canAccessBranch(?User $user, Branch $branch): bool
    {
        if ($user === null) {
            return false;
        }
        if ($this->isGlobalUser($user)) {
            return true;
        }
        return $user->branch_id !== null && (int) $user->branch_id === (int) $branch->id;
    }
}
