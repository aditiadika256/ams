<?php

namespace App\Domain\Learning;

use App\Http\Controllers\Controller;
use App\Models\Mentor;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class MentorController extends Controller
{
    public function candidates()
    {
        $users = User::query()
            ->select(['id', 'name', 'email', 'branch_id'])
            ->with('roles:id,name')
            ->whereNotIn('id', Mentor::query()->select('user_id'))
            ->orderBy('name');

        $actor = request()->user();
        if (! $this->isGlobalAdmin($actor) && $actor?->branch_id) {
            $users->where('branch_id', $actor->branch_id);
        } elseif (! $this->isGlobalAdmin($actor)) {
            $users->whereNull('branch_id');
        }

        $users = $users->get();

        return $this->successResponse($users, 'Mentor candidates retrieved successfully');
    }

    /**
     * @OA\Get(
     *     path="/api/v1/learning/mentors",
     *     summary="List all mentors",
     *     tags={"Learning"},
     *
     *     @OA\Response(response=200, description="List of mentors")
     * )
     */
    public function index(Request $request)
    {
        $query = Mentor::with(['user:id,name,email,branch_id', 'branch:id,name,code']);

        if ($request->has('specialization')) {
            $query->where('specialization', 'like', '%'.$request->specialization.'%');
        }

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($builder) use ($search) {
                $builder->where('specialization', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"));
            });
        }

        if ($request->has('status') && in_array($request->string('status')->toString(), ['active', 'inactive'], true)) {
            $query->where('is_active', $request->string('status')->toString() === 'active');
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->integer('branch_id'));
        }

        $actor = $request->user();
        if (! $this->isGlobalAdmin($actor) && $actor?->branch_id) {
            $query->where('branch_id', $actor->branch_id);
        } elseif (! $this->isGlobalAdmin($actor)) {
            $query->whereNull('branch_id');
        }

        $sort = $request->string('sort')->toString();
        $query->when($sort === 'name', fn ($builder) => $builder->orderBy(
            User::query()->select('name')->whereColumn('users.id', 'mentors.user_id')
        ))
            ->when($sort === 'created_desc', fn ($builder) => $builder->latest())
            ->when($sort === 'created_asc', fn ($builder) => $builder->oldest())
            ->when(! in_array($sort, ['name', 'created_desc', 'created_asc'], true), fn ($builder) => $builder->latest());

        $page = (int) ($request->get('page', 1));
        $perPage = (int) ($request->get('per_page', 20));

        $filters = [
            'specialization' => $request->get('specialization'),
            'search' => $request->get('search'),
            'status' => $request->get('status'),
            'branch_id' => $request->get('branch_id'),
            'sort' => $sort,
        ];
        $cacheVersion = (int) Cache::get('mentors:index:version', 1);

        $cacheKey = sprintf(
            'mentors:index:v%d:%s:page:%d:per:%d',
            $cacheVersion,
            md5(json_encode($filters)),
            $page,
            $perPage
        );

        $payload = Cache::remember($cacheKey, 60, function () use ($query, $perPage) {
            $mentors = $query->paginate($perPage);

            return [
                'data' => $mentors->items(),
                'links' => [
                    'first' => $mentors->url(1),
                    'last' => $mentors->url($mentors->lastPage()),
                    'prev' => $mentors->previousPageUrl(),
                    'next' => $mentors->nextPageUrl(),
                ],
                'meta' => [
                    'current_page' => $mentors->currentPage(),
                    'from' => $mentors->firstItem(),
                    'last_page' => $mentors->lastPage(),
                    'path' => $mentors->path(),
                    'per_page' => $mentors->perPage(),
                    'to' => $mentors->lastItem(),
                    'total' => $mentors->total(),
                ],
            ];
        });

        return response()
            ->json($payload)
            ->header('Cache-Control', 'private, no-cache');
    }

    /**
     * @OA\Post(
     *     path="/api/v1/learning/mentors",
     *     summary="Create a mentor profile",
     *     tags={"Learning"},
     *
     *     @OA\RequestBody(
     *         required=true,
     *
     *         @OA\JsonContent(
     *
     *             @OA\Property(property="user_id", type="integer"),
     *             @OA\Property(property="branch_id", type="integer", nullable=true),
     *             @OA\Property(property="specialization", type="string"),
     *             @OA\Property(property="bio", type="string"),
     *             @OA\Property(property="experience_years", type="integer"),
     *             @OA\Property(property="social_links", type="object")
     *         )
     *     ),
     *
     *     @OA\Response(response=201, description="Mentor created")
     * )
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id', 'unique:mentors,user_id'],
            'specialization' => ['required', 'string'],
            'branch_id' => ['sometimes', 'nullable', 'integer', Rule::exists('branches', 'id')->where('is_active', true)],
            'bio' => ['nullable', 'string'],
            'experience_years' => ['sometimes', 'integer', 'min:0'],
            'social_links' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $actor = $request->user();
        if (! $this->isGlobalAdmin($actor)) {
            $validated['branch_id'] = $actor?->branch_id;
        }

        $mentor = DB::transaction(function () use ($validated) {
            $user = User::query()
                ->whereKey($validated['user_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (Mentor::query()->where('user_id', $validated['user_id'])->exists()) {
                throw ValidationException::withMessages([
                    'user_id' => 'User ini sudah memiliki profil mentor.',
                ]);
            }

            $mentor = Mentor::create([
                ...$validated,
                'branch_id' => $validated['branch_id'] ?? $user->branch_id,
            ]);
            $mentorRole = Role::findByName('mentor_harian', 'web');

            $user->assignRole($mentorRole);

            return $mentor;
        });
        $this->invalidateIndexCache();

        return response()->json($mentor->load('user.roles', 'branch'), 201);
    }

    /**
     * @OA\Get(
     *     path="/api/v1/learning/mentors/{mentor}",
     *     summary="Get mentor details",
     *     tags={"Learning"},
     *
     *     @OA\Response(response=200, description="Mentor details")
     * )
     */
    public function show(Request $request, Mentor $mentor)
    {
        if (! $this->canAccessMentor($request->user(), $mentor)) {
            abort(403);
        }

        return response()->json($mentor->load('user', 'schedules', 'branch'));
    }

    /**
     * @OA\Put(
     *     path="/api/v1/learning/mentors/{mentor}",
     *     summary="Update mentor profile",
     *     tags={"Learning"},
     *
     *     @OA\Response(response=200, description="Mentor updated")
     * )
     */
    public function update(Request $request, Mentor $mentor)
    {
        if (! $this->canAccessMentor($request->user(), $mentor)) {
            abort(403);
        }

        $validated = $request->validate([
            'specialization' => ['sometimes', 'string'],
            'branch_id' => 'prohibited',
            'bio' => ['nullable', 'string'],
            'experience_years' => ['sometimes', 'integer', 'min:0'],
            'social_links' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $mentor->update($validated);
        $this->invalidateIndexCache();

        return response()->json($mentor->load('user.roles', 'branch'));
    }

    /**
     * @OA\Delete(
     *     path="/api/v1/learning/mentors/{mentor}",
     *     summary="Delete mentor profile",
     *     tags={"Learning"},
     *
     *     @OA\Response(response=200, description="Mentor deleted")
     * )
     */
    public function destroy(Request $request, Mentor $mentor)
    {
        if (! $this->canAccessMentor($request->user(), $mentor)) {
            abort(403);
        }

        $mentor->delete();
        $this->invalidateIndexCache();

        return response()->json(['message' => 'Mentor deleted successfully']);
    }

    public function updateStatus(Request $request, Mentor $mentor)
    {
        if (! $this->canAccessMentor($request->user(), $mentor)) {
            abort(403);
        }

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $mentor->update(['is_active' => $validated['is_active']]);
        $this->invalidateIndexCache();

        return response()->json($mentor->fresh('user.roles', 'branch'));
    }

    private function invalidateIndexCache(): void
    {
        Cache::add('mentors:index:version', 1);
        Cache::increment('mentors:index:version');
    }

    private function isGlobalAdmin(?User $actor): bool
    {
        return $actor !== null
            && $actor->hasAnyRole(['superadmin', 'super_admin', 'direktur']);
    }

    private function canAccessMentor(?User $actor, Mentor $mentor): bool
    {
        if ($this->isGlobalAdmin($actor)) {
            return true;
        }

        if ($actor?->branch_id) {
            return $mentor->branch_id === $actor->branch_id;
        }

        return $mentor->branch_id === null;
    }
}
