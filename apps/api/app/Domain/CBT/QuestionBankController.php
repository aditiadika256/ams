<?php

namespace App\Domain\CBT;

use App\Http\Controllers\Controller;
use App\Models\ExamSection;
use App\Models\QuestionBank;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Question Banks', description: 'Master question bank options')]
class QuestionBankController extends Controller
{
    #[OA\Post(
        path: '/api/v1/assessment/question-banks',
        summary: 'Create a question bank',
        tags: ['Question Banks'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'level', 'subject'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'level', type: 'string', maxLength: 50, example: 'sma'),
                    new OA\Property(property: 'subject', type: 'string', maxLength: 255, example: 'Bahasa Indonesia'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Question bank created successfully'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'level' => 'required|string|in:sd,smp,sma,cpns,umum',
            'subject' => 'required|string|max:255',
        ]);

        $bank = QuestionBank::query()->create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Question bank created successfully',
            'data' => $bank->only(['id', 'name', 'level', 'subject', 'row_status']),
        ], 201);
    }

    #[OA\Put(
        path: '/api/v1/assessment/question-banks/{id}',
        summary: 'Update a question bank',
        tags: ['Question Banks'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'level', 'subject'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', maxLength: 255),
                    new OA\Property(property: 'level', type: 'string', maxLength: 50),
                    new OA\Property(property: 'subject', type: 'string', maxLength: 255),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Question bank updated successfully'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $bank = QuestionBank::query()->active()->findOrFail($id);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'level' => 'required|string|in:sd,smp,sma,cpns,umum',
            'subject' => 'required|string|max:255',
        ]);

        $bank->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Question bank updated successfully',
            'data' => $bank,
        ]);
    }

    #[OA\Delete(
        path: '/api/v1/assessment/question-banks/{id}',
        summary: 'Archive a question bank',
        tags: ['Question Banks'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Question bank archived successfully'),
            new OA\Response(response: 409, description: 'Question bank is used by an active blueprint'),
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $archived = DB::transaction(function () use ($id): bool {
            $bank = QuestionBank::query()->lockForUpdate()->findOrFail($id);
            abort_if($bank->row_status !== 1, 404);

            if (ExamSection::query()
                ->active()
                ->where('bank_id', $bank->id)
                ->whereHas('package', fn ($query) => $query->active())
                ->exists()) {
                return false;
            }

            $bank->update(['row_status' => 0]);

            return true;
        });

        if (! $archived) {
            return response()->json([
                'success' => false,
                'message' => 'Bank soal masih digunakan oleh blueprint aktif. Ubah blueprint terlebih dahulu sebelum mengarsipkan bank.',
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Question bank archived successfully',
        ]);
    }

    #[OA\Post(
        path: '/api/v1/assessment/question-banks/{id}/restore',
        summary: 'Restore an archived question bank',
        tags: ['Question Banks'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Question bank restored successfully'),
            new OA\Response(response: 404, description: 'Archived question bank not found'),
        ]
    )]
    public function restore(int $id): JsonResponse
    {
        $bank = DB::transaction(function () use ($id): QuestionBank {
            $bank = QuestionBank::query()->lockForUpdate()->findOrFail($id);
            abort_if($bank->row_status !== 0, 404);
            $bank->update(['row_status' => 1]);

            return $bank;
        });

        return response()->json([
            'success' => true,
            'message' => 'Question bank restored successfully',
            'data' => $bank->only(['id', 'name', 'level', 'subject', 'row_status']),
        ]);
    }

    #[OA\Get(
        path: '/api/v1/assessment/question-banks',
        summary: 'List question banks',
        tags: ['Question Banks'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'include_archived', in: 'query', required: false, schema: new OA\Schema(type: 'boolean'))],
        responses: [
            new OA\Response(response: 200, description: 'Question banks retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Question banks retrieved successfully',
            'data' => QuestionBank::query()
                ->when(! $request->boolean('include_archived'), fn ($query) => $query->active())
                ->select(['id', 'name', 'level', 'subject', 'row_status'])
                ->orderBy('name')
                ->orderBy('id')
                ->get(),
        ]);
    }
}
