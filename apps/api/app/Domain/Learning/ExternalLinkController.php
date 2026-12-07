<?php

namespace App\Domain\Learning;

use App\Http\Controllers\Controller;
use App\Models\ProgramExternalLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Learning - External Links Component',
    description: 'Endpoints for free-form HTTPS curated resource links with optional installment drip lock'
)]
class ExternalLinkController extends Controller
{
    #[OA\Get(
        path: '/api/v1/learning/components/links',
        summary: 'List external links with program and search filters',
        tags: ['Learning - External Links Component'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'program_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'is_locked_by_installment', in: 'query', required: false, schema: new OA\Schema(type: 'boolean')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20)),
        ],
        responses: [new OA\Response(response: 200, description: 'External links retrieved successfully')]
    )]
    public function index(Request $request): JsonResponse
    {
        $query = ProgramExternalLink::with('program:id,name,slug')
            ->where('row_status', 1);

        if ($request->filled('program_id')) {
            $query->where('program_id', $request->query('program_id'));
        }

        if ($request->filled('is_locked_by_installment')) {
            $query->where('is_locked_by_installment', filter_var($request->query('is_locked_by_installment'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('target_url', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $links = $query->orderBy('sort_order')->latest()->paginate((int) $request->query('per_page', 20));

        return response()->json([
            'success' => true,
            'message' => 'External links retrieved successfully',
            'data' => $links->items(),
            'meta' => [
                'current_page' => $links->currentPage(),
                'last_page' => $links->lastPage(),
                'per_page' => $links->perPage(),
                'total' => $links->total(),
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/learning/components/links',
        summary: 'Create a free-form external link resource',
        tags: ['Learning - External Links Component'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['title', 'target_url'],
                properties: [
                    new OA\Property(property: 'program_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'program_section_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'title', type: 'string', example: 'Google Drive Pengumpulan Tugas 1'),
                    new OA\Property(property: 'target_url', type: 'string', example: 'https://drive.google.com/drive/folders/abc'),
                    new OA\Property(property: 'description', type: 'string', nullable: true),
                    new OA\Property(property: 'is_open_new_tab', type: 'boolean', example: true),
                    new OA\Property(property: 'sort_order', type: 'integer', example: 0),
                    new OA\Property(property: 'is_locked_by_installment', type: 'boolean', example: false),
                ]
            )
        ),
        responses: [new OA\Response(response: 201, description: 'External link created successfully')]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'program_id' => 'nullable|integer|exists:programs,id',
            'program_section_id' => 'nullable|integer',
            'title' => 'required|string|max:255',
            'target_url' => 'required|url:http,https|max:2048',
            'description' => 'nullable|string',
            'is_open_new_tab' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
            'is_locked_by_installment' => 'nullable|boolean',
        ]);

        $link = ProgramExternalLink::create([
            'program_id' => $validated['program_id'] ?? null,
            'program_section_id' => $validated['program_section_id'] ?? null,
            'title' => $validated['title'],
            'target_url' => $validated['target_url'],
            'description' => $validated['description'] ?? null,
            'is_open_new_tab' => $validated['is_open_new_tab'] ?? true,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_locked_by_installment' => $validated['is_locked_by_installment'] ?? false,
            'row_status' => 1,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'External link berhasil ditambahkan.',
            'data' => $link->load('program:id,name,slug'),
        ], 201);
    }

    #[OA\Put(
        path: '/api/v1/learning/components/links/{id}',
        summary: 'Update an external link resource',
        tags: ['Learning - External Links Component'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'External link updated successfully')]
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $link = ProgramExternalLink::where('row_status', 1)->findOrFail($id);

        $validated = $request->validate([
            'program_id' => 'sometimes|nullable|integer|exists:programs,id',
            'program_section_id' => 'sometimes|nullable|integer',
            'title' => 'sometimes|required|string|max:255',
            'target_url' => 'sometimes|required|url:http,https|max:2048',
            'description' => 'sometimes|nullable|string',
            'is_open_new_tab' => 'sometimes|boolean',
            'sort_order' => 'sometimes|integer|min:0',
            'is_locked_by_installment' => 'sometimes|boolean',
        ]);

        $link->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'External link berhasil diperbarui.',
            'data' => $link->fresh('program:id,name,slug'),
        ]);
    }

    #[OA\Delete(
        path: '/api/v1/learning/components/links/{id}',
        summary: 'Soft delete an external link resource',
        tags: ['Learning - External Links Component'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'External link deleted successfully')]
    )]
    public function destroy(int $id): JsonResponse
    {
        $link = ProgramExternalLink::where('row_status', 1)->findOrFail($id);
        $link->update(['row_status' => -1]);

        return response()->json([
            'success' => true,
            'message' => 'External link berhasil dihapus.',
        ]);
    }
}
