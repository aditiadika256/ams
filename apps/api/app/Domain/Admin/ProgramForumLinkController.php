<?php

namespace App\Domain\Admin;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Models\ProgramForumLink;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Admin Component Forums', description: 'Manual WhatsApp forum link queues for program students')]
class ProgramForumLinkController extends Controller
{
    #[OA\Get(
        path: '/api/v1/admin/component-forum-options',
        summary: 'Get programs and active students for forum entry forms',
        tags: ['Admin Component Forums'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Forum options retrieved successfully'),
            new OA\Response(response: 403, description: 'Missing forum manage permission'),
        ]
    )]
    public function options(): JsonResponse
    {
        return $this->successResponse([
            'programs' => Program::query()->orderBy('name')->limit(100)->get(['id', 'name']),
            'students' => User::query()
                ->where('status', 'active')
                ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'student'))
                ->orderBy('name')
                ->limit(100)
                ->get(['id', 'name', 'email']),
        ], 'Forum options retrieved successfully');
    }

    #[OA\Get(
        path: '/api/v1/admin/component-forums',
        summary: 'List forum links',
        tags: ['Admin Component Forums'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['all', 'pending_link', 'active'])),
            new OA\Parameter(name: 'program_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', maximum: 100)),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Forum links retrieved successfully'),
            new OA\Response(response: 403, description: 'Missing forum view permission'),
            new OA\Response(response: 422, description: 'Invalid query parameters'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'in:all,pending_link,active'],
            'program_id' => ['sometimes', 'nullable', 'integer', 'exists:programs,id'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = ProgramForumLink::query()->where('row_status', 1);
        if (isset($validated['program_id'])) {
            $query->where('program_id', $validated['program_id']);
        }
        if (filled($validated['search'] ?? null)) {
            $search = $validated['search'];
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhereHas('student', fn (Builder $student) => $student
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('program', fn (Builder $program) => $program
                        ->where('name', 'like', "%{$search}%"));
            });
        }

        $summary = (clone $query)
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        $status = $validated['status'] ?? 'all';
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $forums = $query->with([
            'student:id,name,email',
            'program:id,name',
        ])->orderByDesc('id')->paginate($validated['per_page'] ?? 100);

        return response()->json([
            'success' => true,
            'message' => 'Forum links retrieved successfully',
            'data' => $forums->items(),
            'meta' => [
                'current_page' => $forums->currentPage(),
                'last_page' => $forums->lastPage(),
                'per_page' => $forums->perPage(),
                'total' => $forums->total(),
                'summary' => [
                    'total' => $summary->sum(),
                    'pending_link' => (int) ($summary['pending_link'] ?? 0),
                    'active' => (int) ($summary['active'] ?? 0),
                ],
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/component-forums',
        summary: 'Create a forum link queue entry',
        tags: ['Admin Component Forums'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['student_id', 'program_id', 'title'],
                properties: [
                    new OA\Property(property: 'student_id', type: 'integer'),
                    new OA\Property(property: 'program_id', type: 'integer'),
                    new OA\Property(property: 'title', type: 'string'),
                    new OA\Property(property: 'whatsapp_group_link', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Forum link created successfully'),
            new OA\Response(response: 403, description: 'Missing forum manage permission'),
            new OA\Response(response: 422, description: 'Invalid forum link entry'),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'integer'],
            'program_id' => ['required', 'integer', 'exists:programs,id'],
            'title' => ['required', 'string', 'max:255'],
            'whatsapp_group_link' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:https'],
        ]);
        $isActiveStudent = User::query()
            ->whereKey($validated['student_id'])
            ->where('status', 'active')
            ->whereHas('roles', fn (Builder $roles) => $roles->where('name', 'student'))
            ->exists();
        if (! $isActiveStudent) {
            throw ValidationException::withMessages([
                'student_id' => 'The selected user must have an active student account.',
            ]);
        }

        $link = $validated['whatsapp_group_link'] ?? null;

        $forum = ProgramForumLink::query()->create([
            ...$validated,
            'status' => filled($link) ? 'active' : 'pending_link',
        ])->load(['student:id,name,email', 'program:id,name']);

        return response()->json([
            'success' => true,
            'message' => 'Forum link created successfully',
            'data' => $forum,
        ], 201);
    }

    #[OA\Put(
        path: '/api/v1/admin/component-forums/{id}',
        summary: 'Update a forum link queue entry',
        tags: ['Admin Component Forums'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Forum link updated successfully'),
            new OA\Response(response: 403, description: 'Missing forum manage permission'),
            new OA\Response(response: 404, description: 'Forum link not found'),
            new OA\Response(response: 422, description: 'Invalid forum link'),
        ]
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $forum = ProgramForumLink::query()->where('row_status', 1)->findOrFail($id);
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'whatsapp_group_link' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:https'],
        ]);

        if (array_key_exists('whatsapp_group_link', $validated)) {
            $validated['status'] = filled($validated['whatsapp_group_link']) ? 'active' : 'pending_link';
        }
        $forum->update($validated);

        return $this->successResponse(
            $forum->refresh()->load(['student:id,name,email', 'program:id,name']),
            'Forum link updated successfully'
        );
    }

    #[OA\Delete(
        path: '/api/v1/admin/component-forums/{id}',
        summary: 'Deactivate a forum link queue entry',
        tags: ['Admin Component Forums'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Forum link deactivated successfully'),
            new OA\Response(response: 403, description: 'Missing forum manage permission'),
            new OA\Response(response: 404, description: 'Forum link not found'),
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $forum = ProgramForumLink::query()->where('row_status', 1)->findOrFail($id);
        $forum->update(['row_status' => 0]);

        return $this->successResponse(null, 'Forum link deactivated successfully');
    }
}
