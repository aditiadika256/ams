<?php

namespace App\Domain\CBT;

use App\Http\Controllers\Controller;
use App\Models\QuestionBank;
use Illuminate\Http\JsonResponse;
use OpenApi\Attributes as OA;

#[OA\Tag(name: 'Question Banks', description: 'Master question bank options')]
class QuestionBankController extends Controller
{
    #[OA\Get(
        path: '/api/v1/assessment/question-banks',
        summary: 'List question banks',
        tags: ['Question Banks'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(response: 200, description: 'Question banks retrieved successfully'),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Question banks retrieved successfully',
            'data' => QuestionBank::query()
                ->select(['id', 'name', 'level', 'subject'])
                ->orderBy('name')
                ->orderBy('id')
                ->get(),
        ]);
    }
}
