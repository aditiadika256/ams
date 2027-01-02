<?php

namespace App\Domain\CBT;

use App\Domain\Gamification\PointService;
use App\Http\Controllers\Controller;
use App\Models\AssessmentContext;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Assessment Questions',
    description: 'Layer 1 CBT: Master Question Bank Endpoints'
)]
class QuestionController extends Controller
{
    public function __construct(
        protected PointService $pointService
    ) {}

    /**
     * List all assessment questions with filter & search.
     */
    #[OA\Get(
        path: '/api/v1/assessment/questions',
        summary: 'List assessment questions (Layer 1 CBT)',
        description: 'Retrieves a paginated list of question items with context relation.',
        tags: ['Assessment Questions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'context_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'difficulty', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['easy', 'medium', 'hard', 'hots'])),
            new OA\Parameter(name: 'type', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['draft', 'under_review', 'approved', 'revision_needed'])),
            new OA\Parameter(name: 'bank_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Questions retrieved successfully',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Questions retrieved successfully'),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(type: 'object')),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bank_id' => 'sometimes|integer|exists:question_banks,id',
            'search' => 'sometimes|string|max:255',
            'context_id' => 'sometimes|integer|exists:assessment_contexts,id',
            'difficulty' => 'sometimes|string|in:easy,medium,hard,hots',
            'type' => 'sometimes|string|max:100',
            'status' => 'sometimes|string|in:draft,under_review,approved,revision_needed',
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);

        $query = Question::query()
            ->active()
            ->with(['context:id,title,media_type', 'bank:id,name']);

        if (isset($validated['bank_id'])) {
            $query->where('bank_id', $validated['bank_id']);
        }

        if (isset($validated['search'])) {
            $search = $validated['search'];
            $query->where(function ($q) use ($search) {
                $q->where('stem', 'ilike', "%{$search}%")
                    ->orWhere('explanation', 'ilike', "%{$search}%");
            });
        }

        if (isset($validated['context_id'])) {
            $query->where('context_id', $validated['context_id']);
        }

        if (isset($validated['difficulty'])) {
            $query->where('difficulty', $validated['difficulty']);
        }

        if (isset($validated['type'])) {
            $query->where('type', $validated['type']);
        }

        if (isset($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        $perPage = $validated['per_page'] ?? 15;
        $questions = $query->latest('id')->paginate($perPage);
        return response()->json([
            'success' => true,
            'message' => 'Questions retrieved successfully',
            'data' => $questions->items(),
            'meta' => [
                'current_page' => $questions->currentPage(),
                'last_page' => $questions->lastPage(),
                'per_page' => $questions->perPage(),
                'total' => $questions->total(),
            ],
        ]);
    }

    /**
     * Store a new question.
     */
    #[OA\Post(
        path: '/api/v1/assessment/questions',
        summary: 'Create a new question',
        description: 'Creates a question item, optionally tied to a stimulus context.',
        tags: ['Assessment Questions'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['bank_id', 'stem', 'type'],
                properties: [
                    new OA\Property(property: 'bank_id', type: 'integer', example: 1),
                    new OA\Property(property: 'context_id', type: 'integer', nullable: true, example: 1),
                    new OA\Property(property: 'stem', type: 'string', example: 'Berapakah nilai $$x$$ jika $$2x + 4 = 10$$?'),
                    new OA\Property(property: 'type', type: 'string', example: 'single_choice'),
                    new OA\Property(property: 'options', type: 'array', items: new OA\Items(type: 'object')),
                    new OA\Property(property: 'answer_key', type: 'object'),
                    new OA\Property(property: 'difficulty', type: 'string', enum: ['easy', 'medium', 'hard', 'hots'], default: 'medium'),
                    new OA\Property(property: 'estimated_seconds', type: 'integer', default: 60),
                    new OA\Property(property: 'tags', type: 'array', items: new OA\Items(type: 'string')),
                    new OA\Property(property: 'score_weight', type: 'number', format: 'float', default: 1.00),
                    new OA\Property(property: 'explanation', type: 'string', nullable: true),
                    new OA\Property(property: 'status', type: 'string', enum: ['draft', 'under_review', 'approved'], default: 'draft'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Question created successfully'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'context_id' => 'nullable|integer|exists:assessment_contexts,id',
            'bank_id' => 'required|integer|exists:question_banks,id,row_status,1',
            'stem' => 'required|string',
            'type' => 'required|string',
            'options' => 'nullable|array',
            'answer_key' => 'nullable|array',
            'difficulty' => 'nullable|string|in:easy,medium,hard,hots',
            'estimated_seconds' => 'nullable|integer|min:10|max:1800',
            'tags' => 'nullable|array',
            'score_weight' => 'nullable|numeric|min:0|max:100',
            'explanation' => 'nullable|string',
            'status' => 'nullable|string|in:draft,under_review,approved,revision_needed',
        ]);

        if (($validated['status'] ?? 'draft') !== 'draft') {
            abort_unless(
                $request->user()->can('assessment-question.review') || $request->user()->can('manage_learning_content'),
                403
            );
        }

        // Default fallbacks
        $validated['difficulty'] = $validated['difficulty'] ?? 'medium';
        $validated['estimated_seconds'] = $validated['estimated_seconds'] ?? 60;
        $validated['score_weight'] = $validated['score_weight'] ?? 1.00;
        $validated['status'] = $validated['status'] ?? 'draft';

        $question = DB::transaction(function () use ($validated): Question {
            $bank = $this->lockActiveQuestionBank((int) $validated['bank_id']);
            $this->validateContextBranch($validated['context_id'] ?? null, $bank->branch_id);
            $validated['branch_id'] = $bank->branch_id;

            return Question::create($validated);
        });
        $question->load('context:id,title,media_type');
        $question->makeVisible(['answer_key']);

        return response()->json([
            'success' => true,
            'message' => 'Question created successfully',
            'data' => $question,
        ], 201);
    }

    /**
     * Get single question detail.
     */
    #[OA\Get(
        path: '/api/v1/assessment/questions/{id}',
        summary: 'Get question detail',
        tags: ['Assessment Questions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Question retrieved successfully'),
            new OA\Response(response: 404, description: 'Question not found'),
        ]
    )]
    public function show(int $id): JsonResponse
    {
        $question = Question::query()
            ->active()
            ->with(['context:id,title,body_content,media_url,media_type'])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Question retrieved successfully',
            'data' => $question,
        ]);
    }

    /**
     * Update an existing question.
     */
    #[OA\Put(
        path: '/api/v1/assessment/questions/{id}',
        summary: 'Update question',
        tags: ['Assessment Questions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'context_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'stem', type: 'string'),
                    new OA\Property(property: 'type', type: 'string'),
                    new OA\Property(property: 'options', type: 'array', items: new OA\Items(type: 'object')),
                    new OA\Property(property: 'answer_key', type: 'object'),
                    new OA\Property(property: 'difficulty', type: 'string'),
                    new OA\Property(property: 'estimated_seconds', type: 'integer'),
                    new OA\Property(property: 'tags', type: 'array', items: new OA\Items(type: 'string')),
                    new OA\Property(property: 'score_weight', type: 'number'),
                    new OA\Property(property: 'explanation', type: 'string', nullable: true),
                    new OA\Property(property: 'status', type: 'string'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Question updated successfully'),
            new OA\Response(response: 404, description: 'Question not found'),
        ]
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $question = Question::query()->active()->findOrFail($id);

        $validated = $request->validate([
            'context_id' => 'nullable|integer|exists:assessment_contexts,id',
            'bank_id' => 'sometimes|required|integer|exists:question_banks,id,row_status,1',
            'stem' => 'sometimes|required|string',
            'type' => 'sometimes|required|string',
            'options' => 'nullable|array',
            'answer_key' => 'nullable|array',
            'difficulty' => 'nullable|string|in:easy,medium,hard,hots',
            'estimated_seconds' => 'nullable|integer|min:10|max:1800',
            'tags' => 'nullable|array',
            'score_weight' => 'nullable|numeric|min:0|max:100',
            'explanation' => 'nullable|string',
            'status' => 'nullable|string|in:draft,under_review,approved,revision_needed',
        ]);

        if (
            isset($validated['status'])
            && $validated['status'] !== 'draft'
            && $validated['status'] !== $question->status
        ) {
            abort_unless(
                $request->user()->can('assessment-question.review') || $request->user()->can('manage_learning_content'),
                403
            );
        }

        DB::transaction(function () use ($question, $validated): void {
            $bankId = (int) ($validated['bank_id'] ?? $question->bank_id);
            $bank = $this->lockActiveQuestionBank($bankId);
            $contextId = array_key_exists('context_id', $validated)
                ? $validated['context_id']
                : $question->context_id;
            $this->validateContextBranch($contextId, $bank->branch_id);

            $question->branch_id = $bank->branch_id;
            $question->update($validated);
        });
        $question->load('context:id,title,media_type');
        $question->makeVisible(['answer_key']);

        return response()->json([
            'success' => true,
            'message' => 'Question updated successfully',
            'data' => $question,
        ]);
    }

    private function lockActiveQuestionBank(int $bankId): QuestionBank
    {
        $bank = QuestionBank::query()->lockForUpdate()->find($bankId);

        if (! $bank || $bank->row_status !== 1) {
            throw ValidationException::withMessages([
                'bank_id' => 'The selected bank is archived and cannot receive new questions.',
            ]);
        }

        return $bank;
    }

    private function validateContextBranch(?int $contextId, ?int $branchId): void
    {
        if ($contextId === null) {
            return;
        }

        $context = AssessmentContext::query()->find($contextId);
        if (
            ! $context
            || ($context->branch_id === null) !== ($branchId === null)
            || ($context->branch_id !== null && (int) $context->branch_id !== (int) $branchId)
        ) {
            throw ValidationException::withMessages([
                'context_id' => 'The selected context must belong to the same branch as the question bank.',
            ]);
        }
    }

    /**
     * Soft delete a question.
     */
    #[OA\Delete(
        path: '/api/v1/assessment/questions/{id}',
        summary: 'Delete question',
        tags: ['Assessment Questions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Question deleted successfully'),
            new OA\Response(response: 404, description: 'Question not found'),
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $question = Question::query()->active()->findOrFail($id);
        $question->update(['row_status' => -1]);

        return response()->json([
            'success' => true,
            'message' => 'Question deleted successfully',
        ]);
    }

    /**
     * Submit question for review.
     */
    #[OA\Post(
        path: '/api/v1/assessment/questions/{id}/submit-review',
        summary: 'Submit question draft for academic review',
        tags: ['Assessment Questions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Question submitted for review'),
            new OA\Response(response: 404, description: 'Question not found'),
        ]
    )]
    public function submitReview(Request $request, int $id): JsonResponse
    {
        $question = Question::query()->active()->findOrFail($id);
        $question->update([
            'status' => 'under_review',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Question submitted for review successfully',
            'data' => $question,
        ]);
    }

    /**
     * Approve question and award optional mentor gamification points.
     */
    #[OA\Post(
        path: '/api/v1/assessment/questions/{id}/approve',
        summary: 'Approve question and award mentor gamification points',
        description: 'Approves question, updates review status, and awards customizable points to mentor with idempotency.',
        tags: ['Assessment Questions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: false,
            content: new OA\JsonContent(
                properties: [
                    new OA\Property(property: 'points_rewarded', type: 'integer', default: 10, example: 15),
                    new OA\Property(property: 'review_notes', type: 'string', example: 'Soal telah diverifikasi dan siap diujikan.'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Question approved successfully'),
            new OA\Response(response: 404, description: 'Question not found'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function approve(Request $request, int $id): JsonResponse
    {
        $question = Question::query()->active()->findOrFail($id);

        $validated = $request->validate([
            'points_rewarded' => 'nullable|integer|min:0|max:500',
            'review_notes' => 'nullable|string|max:1000',
        ]);

        $points = (int) ($validated['points_rewarded'] ?? 0);
        $notes = $validated['review_notes'] ?? 'Disetujui oleh tim kurikulum';

        DB::transaction(function () use ($question, $points, $notes, $request) {
            $now = now();
            $shouldAwardPoints = $points > 0 && empty($question->points_awarded_at) && ! empty($question->created_by);

            if ($shouldAwardPoints) {
                $creator = User::find($question->created_by);
                if ($creator) {
                    $wallet = $this->pointService->getOrCreateWallet($creator);
                    $this->pointService->earn(
                        $wallet,
                        $points,
                        'question_approved',
                        (string) $question->id,
                        "Apresiasi approval butir soal #{$question->id}"
                    );
                }
                $question->points_awarded_at = $now;
                $question->points_rewarded = $points;
            }

            $question->status = 'approved';
            $question->review_notes = $notes;
            $question->reviewed_by = $request->user()?->id;
            $question->reviewed_at = $now;
            $question->save();
        });

        return response()->json([
            'success' => true,
            'message' => 'Question approved successfully',
            'data' => $question->fresh(['context', 'reviewer:id,name,email']),
        ]);
    }

    /**
     * Reject or request revision for a question.
     */
    #[OA\Post(
        path: '/api/v1/assessment/questions/{id}/reject',
        summary: 'Reject or request revision for a question',
        tags: ['Assessment Questions'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['review_notes'],
                properties: [
                    new OA\Property(property: 'review_notes', type: 'string', example: 'Pilihan distractor C dan D terlalu ambigu.'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Question returned for revision'),
            new OA\Response(response: 404, description: 'Question not found'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function reject(Request $request, int $id): JsonResponse
    {
        $question = Question::query()->active()->findOrFail($id);

        $validated = $request->validate([
            'review_notes' => 'required|string|max:1000',
        ]);

        $question->update([
            'status' => 'revision_needed',
            'review_notes' => $validated['review_notes'],
            'reviewed_by' => $request->user()?->id,
            'reviewed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Question returned for revision',
            'data' => $question->fresh(['context', 'reviewer:id,name,email']),
        ]);
    }

    /**
     * Bulk review multiple questions.
     */
    #[OA\Post(
        path: '/api/v1/assessment/questions/bulk-review',
        summary: 'Bulk review questions (approve or reject)',
        tags: ['Assessment Questions'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['question_ids', 'action'],
                properties: [
                    new OA\Property(property: 'question_ids', type: 'array', items: new OA\Items(type: 'integer')),
                    new OA\Property(property: 'action', type: 'string', enum: ['approve', 'reject']),
                    new OA\Property(property: 'points_rewarded', type: 'integer', default: 0),
                    new OA\Property(property: 'review_notes', type: 'string', nullable: true),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 200, description: 'Bulk review processed successfully'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function bulkReview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question_ids' => 'required|array|min:1',
            'question_ids.*' => 'integer|exists:questions,id',
            'action' => 'required|string|in:approve,reject',
            'points_rewarded' => 'nullable|integer|min:0|max:500',
            'review_notes' => 'nullable|string|max:1000',
        ]);

        $action = $validated['action'];
        $points = (int) ($validated['points_rewarded'] ?? 0);
        $notes = $validated['review_notes'] ?? ($action === 'approve' ? 'Disetujui secara massal' : 'Revisi massal');
        $now = now();
        $processed = 0;

        DB::transaction(function () use ($validated, $action, $points, $notes, $now, $request, &$processed) {
            $questions = Question::whereIn('id', $validated['question_ids'])->active()->get();

            foreach ($questions as $q) {
                if ($action === 'approve') {
                    $shouldAward = $points > 0 && empty($q->points_awarded_at) && ! empty($q->created_by);
                    if ($shouldAward) {
                        $creator = User::find($q->created_by);
                        if ($creator) {
                            $wallet = $this->pointService->getOrCreateWallet($creator);
                            $this->pointService->earn(
                                $wallet,
                                $points,
                                'question_approved',
                                (string) $q->id,
                                "Apresiasi approval butir soal #{$q->id}"
                            );
                        }
                        $q->points_awarded_at = $now;
                        $q->points_rewarded = $points;
                    }
                    $q->status = 'approved';
                } else {
                    $q->status = 'revision_needed';
                }

                $q->review_notes = $notes;
                $q->reviewed_by = $request->user()?->id;
                $q->reviewed_at = $now;
                $q->save();
                $processed++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Successfully processed {$processed} questions with action {$action}",
        ]);
    }
}
