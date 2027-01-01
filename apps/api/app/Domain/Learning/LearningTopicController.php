<?php

namespace App\Domain\Learning;

use App\Http\Controllers\Controller;
use App\Models\LearningTopic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Learning Topics', description: 'Admin CRUD for the learning topic catalog')]
class LearningTopicController extends Controller
{
    #[OA\Get(
        path: '/api/v1/learning/topics',
        summary: 'List learning topics',
        tags: ['Learning Topics'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'include_inactive', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Learning topics retrieved successfully'),
            new OA\Response(response: 403, description: 'Missing topic view permission'),
            new OA\Response(response: 422, description: 'Invalid query parameters'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'include_inactive' => ['sometimes', 'in:true,false,1,0'],
        ]);

        $query = LearningTopic::query()->where('row_status', 1);
        if (! $request->boolean('include_inactive')) {
            $query->where('is_active', true);
        }
        if (filled($validated['search'] ?? null)) {
            $search = $validated['search'];
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('group', 'like', "%{$search}%");
            });
        }

        return $this->successResponse(
            $query->orderBy('sort_order')->orderBy('name')->get(),
            'Learning topics retrieved successfully'
        );
    }

    #[OA\Post(
        path: '/api/v1/learning/topics',
        summary: 'Create a learning topic',
        tags: ['Learning Topics'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name'],
                properties: [
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'code', type: 'string', nullable: true),
                    new OA\Property(property: 'group', type: 'string', nullable: true),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'sort_order', type: 'integer'),
                    new OA\Property(property: 'is_active', type: 'boolean'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Learning topic created successfully'),
            new OA\Response(response: 403, description: 'Missing topic manage permission'),
            new OA\Response(response: 422, description: 'Invalid learning topic'),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        if (filled($request->input('code'))) {
            $request->merge(['code' => Str::slug($request->input('code'))]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['sometimes', 'nullable', 'string', 'min:1', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:learning_topics,code'],
            'group' => ['sometimes', 'nullable', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $code = $validated['code'] ?? Str::slug($validated['name']);
        if ($code === '') {
            $code = 'topic';
        }
        if (! isset($validated['code'])) {
            $baseCode = $code;
            $suffix = 2;
            while (LearningTopic::query()->where('code', $code)->exists()) {
                $code = "{$baseCode}-{$suffix}";
                $suffix++;
            }
        }

        $topic = LearningTopic::query()->create([
            ...$validated,
            'code' => $code,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Learning topic created successfully',
            'data' => $topic,
        ], 201);
    }

    #[OA\Put(
        path: '/api/v1/learning/topics/{id}',
        summary: 'Update a learning topic',
        tags: ['Learning Topics'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Learning topic updated successfully'),
            new OA\Response(response: 403, description: 'Missing topic manage permission'),
            new OA\Response(response: 404, description: 'Learning topic not found'),
            new OA\Response(response: 422, description: 'Invalid learning topic'),
        ]
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $topic = LearningTopic::query()->where('row_status', 1)->findOrFail($id);
        $topic->update($request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'group' => ['sometimes', 'nullable', 'string', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]));

        return $this->successResponse($topic->refresh(), 'Learning topic updated successfully');
    }

    #[OA\Delete(
        path: '/api/v1/learning/topics/{id}',
        summary: 'Deactivate a learning topic',
        tags: ['Learning Topics'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Learning topic deactivated successfully'),
            new OA\Response(response: 403, description: 'Missing topic manage permission'),
            new OA\Response(response: 404, description: 'Learning topic not found'),
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $topic = LearningTopic::query()->where('row_status', 1)->findOrFail($id);
        $topic->update(['is_active' => false]);

        return $this->successResponse($topic, 'Learning topic deactivated successfully');
    }
}
