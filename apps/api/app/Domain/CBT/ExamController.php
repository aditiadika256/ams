<?php

namespace App\Domain\CBT;

use App\Actions\Access\RecordProgramActivity;
use App\Enums\QuestionType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Access\ExamPackageAccessRequest;
use App\Http\Requests\Access\ExamStartRequest;
use App\Models\ExamAnswer;
use App\Models\ExamAttempt;
use App\Models\ExamPackage;
use App\Models\ExamSession;
use App\Models\ProgramAccess;
use App\Models\ProgramBatch;
use App\Models\Question;
use App\Models\User;
use App\Support\Access\AssessmentAccessAuthorizer;
use App\Support\CBT\QuestionScorer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'CBT',
    description: 'Computer Based Test endpoints'
)]
class ExamController extends Controller
{
    public function __construct(
        private readonly AssessmentAccessAuthorizer $assessmentAccess,
        private readonly RecordProgramActivity $activities,
        private readonly QuestionScorer $scorer,
    ) {}

    /**
     * List available exam packages.
     */
    #[OA\Get(
        path: '/api/v1/exams/packages',
        summary: 'List exam packages',
        description: 'Retrieves a list of available exam packages.',
        tags: ['CBT'],
        security: [['bearerAuth' => []]],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Packages retrieved successfully',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Packages retrieved successfully'),
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(
                                properties: [
                                    new OA\Property(property: 'id', type: 'integer', example: 1),
                                    new OA\Property(property: 'title', type: 'string', example: 'Tryout SNBT 2025'),
                                    new OA\Property(property: 'description', type: 'string', example: 'Description here'),
                                    new OA\Property(property: 'duration', type: 'integer', example: 120),
                                    new OA\Property(property: 'status', type: 'string', example: 'active'),
                                ]
                            )
                        ),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthorized'),
        ]
    )]
    public function index(ExamPackageAccessRequest $request)
    {
        $access = ProgramAccess::query()
            ->forUser($request->user()->id)
            ->findOrFail($request->validated('program_access_id'));
        $packageIds = $this->assessmentAccess->authorizedPackageIds($request->user(), $access, true);
        $packages = ExamPackage::query()->whereKey($packageIds)->orderBy('id')->get();

        return $this->successResponse($packages, 'Packages retrieved successfully');
    }

    /**
     * Get a single exam package.
     */
    #[OA\Get(
        path: '/api/v1/exams/packages/{id}',
        summary: 'Get exam package details',
        description: 'Retrieves details for a specific exam package.',
        tags: ['CBT'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'id',
                description: 'Package ID',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Package details retrieved successfully',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Package details retrieved successfully'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'id', type: 'integer', example: 1),
                                new OA\Property(property: 'name', type: 'string', example: 'Tryout SNBT 2025'),
                                new OA\Property(property: 'level', type: 'string', example: 'sma'),
                                new OA\Property(property: 'duration_minutes', type: 'integer', example: 120),
                                new OA\Property(property: 'randomize', type: 'boolean', example: true),
                                new OA\Property(property: 'show_result_mode', type: 'string', example: 'after'),
                            ]
                        ),
                    ]
                )
            ),
            new OA\Response(response: 404, description: 'Package not found'),
        ]
    )]
    public function show(ExamPackageAccessRequest $request, int $id)
    {
        $access = ProgramAccess::query()
            ->forUser($request->user()->id)
            ->findOrFail($request->validated('program_access_id'));
        $this->assessmentAccess->authorize($request->user(), $access, $id, true);
        $package = ExamPackage::find($id);

        if (! $package) {
            return response()->json(['message' => 'Package not found'], 404);
        }

        return $this->successResponse($package, 'Package details retrieved successfully');
    }

    /**
     * Start an exam session and attempt.
     */
    #[OA\Post(
        path: '/api/v1/exams/start',
        summary: 'Start an exam session',
        description: 'Creates or resumes an exam session and attempt.',
        tags: ['CBT'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['package_id'],
                properties: [
                    new OA\Property(property: 'package_id', type: 'integer', example: 1),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Exam started successfully',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Exam started successfully'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'session_id', type: 'integer', example: 1),
                                new OA\Property(property: 'attempt_id', type: 'integer', example: 1),
                                new OA\Property(property: 'restored', type: 'boolean', example: false),
                            ],
                            type: 'object'
                        ),
                    ]
                )
            ),
            new OA\Response(response: 422, description: 'Validation error'),
        ]
    )]
    public function start(ExamStartRequest $request)
    {
        $user = $request->user();
        $validated = $request->validated();
        $packageId = $validated['package_id'];
        $access = ProgramAccess::query()
            ->forUser($user->id)
            ->findOrFail($validated['program_access_id']);
        $package = ExamPackage::query()->findOrFail($packageId);
        $this->assessmentAccess->authorize($user, $access, $packageId);
        $accessBranchId = $access->program_batch_id
            ? ProgramBatch::withoutGlobalScopes()->findOrFail($access->program_batch_id)->branch_id
            : $user->branch_id;
        abort_unless(
            $user->hasRole(['superadmin', 'super_admin', 'direktur'])
                || $this->sameBranch($package->branch_id, $accessBranchId),
            403
        );

        // Check for existing session
        $session = ExamSession::where('user_id', $user->id)
            ->where('package_id', $packageId)
            ->where('program_access_id', $access->id)
            ->latest()
            ->first();

        // If no session or last session is finished, create new one
        if (! $session || $session->status === 'finished' || $session->status === 'expired') {
            $session = ExamSession::create([
                'branch_id' => $package->branch_id,
                'user_id' => $user->id,
                'package_id' => $packageId,
                'program_access_id' => $access->id,
                'status' => 'scheduled',
            ]);
        }

        // Update session status if scheduled
        if ($session->status === 'scheduled') {
            $session->update([
                'status' => 'ongoing',
                'start_at' => now(),
            ]);
        }

        // Check for unfinished attempt
        $existingAttempt = $session->attempts()
            ->whereNull('submitted_at')
            ->latest()
            ->first();

        if ($existingAttempt) {
            return $this->successResponse([
                'session_id' => $session->id,
                'attempt_id' => $existingAttempt->id,
                'restored' => true,
            ], 'Resuming existing exam attempt');
        }

        // Create new attempt
        $attempt = $session->attempts()->create([
            'branch_id' => $session->branch_id,
            'started_at' => now(),
            'score_total' => 0,
        ]);

        return $this->successResponse([
            'session_id' => $session->id,
            'attempt_id' => $attempt->id,
            'restored' => false,
        ], 'Exam started successfully');
    }

    /**
     * Get questions for an attempt.
     */
    #[OA\Get(
        path: '/api/v1/exams/{attempt}/questions',
        summary: 'Get questions for an attempt',
        description: 'Retrieves questions for the specified attempt. Generates them if not already created.',
        tags: ['CBT'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'attempt',
                description: 'Exam attempt ID',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Questions retrieved successfully',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Questions retrieved successfully'),
                        new OA\Property(
                            property: 'data',
                            type: 'array',
                            items: new OA\Items(
                                properties: [
                                    new OA\Property(property: 'id', type: 'integer', example: 101),
                                    new OA\Property(property: 'question_id', type: 'integer', example: 50),
                                    new OA\Property(property: 'type', type: 'string', example: 'single_choice'),
                                    new OA\Property(property: 'stem', type: 'string', example: 'What is 2+2?'),
                                    new OA\Property(property: 'options', type: 'object', example: ['A' => '3', 'B' => '4']),
                                    new OA\Property(property: 'user_answer', type: 'string', example: null, nullable: true),
                                    new OA\Property(property: 'flagged', type: 'boolean', example: false),
                                    new OA\Property(property: 'revision', type: 'integer', example: 0),
                                    new OA\Property(property: 'section_id', type: 'integer', example: 2, nullable: true),
                                    new OA\Property(property: 'section_title', type: 'string', example: 'Matematika', nullable: true),
                                    new OA\Property(property: 'section_timer_minutes', type: 'integer', example: 10, nullable: true),
                                    new OA\Property(property: 'transition_mode', type: 'string', example: 'intermission_break', nullable: true),
                                    new OA\Property(property: 'break_duration_seconds', type: 'integer', example: 30, nullable: true),
                                ]
                            )
                        ),
                        new OA\Property(
                            property: 'meta',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'package_id', type: 'integer', example: 1),
                                new OA\Property(property: 'package_name', type: 'string', example: 'Tryout Offline'),
                                new OA\Property(property: 'duration_minutes', type: 'integer', example: 60),
                                new OA\Property(property: 'visual_mode', type: 'string', example: 'utbk'),
                                new OA\Property(property: 'scoring_mode', type: 'string', example: 'same_weight'),
                                new OA\Property(property: 'randomize', type: 'boolean', example: true),
                                new OA\Property(property: 'negative_marking', type: 'boolean', example: false),
                                new OA\Property(property: 'show_result_mode', type: 'string', example: 'after'),
                                new OA\Property(property: 'proctor_status', type: 'string', example: 'active'),
                                new OA\Property(property: 'started_at', type: 'string', format: 'date-time'),
                                new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
                                new OA\Property(property: 'server_now', type: 'string', format: 'date-time'),
                                new OA\Property(
                                    property: 'sections',
                                    type: 'array',
                                    items: new OA\Items(
                                        properties: [
                                            new OA\Property(property: 'id', type: 'integer', example: 2),
                                            new OA\Property(property: 'subject', type: 'string', example: 'Matematika'),
                                            new OA\Property(property: 'section_timer_minutes', type: 'integer', example: 10, nullable: true),
                                            new OA\Property(property: 'transition_mode', type: 'string', example: 'intermission_break'),
                                            new OA\Property(property: 'break_duration_seconds', type: 'integer', example: 30),
                                            new OA\Property(property: 'question_count', type: 'integer', example: 20),
                                        ],
                                    ),
                                ),
                            ],
                        ),
                    ]
                )
            ),
            new OA\Response(response: 404, description: 'Exam attempt not found'),
            new OA\Response(response: 401, description: 'Unauthorized'),
        ]
    )]
    public function getQuestions(Request $request, $attemptId)
    {
        $user = $request->user();

        $attempt = ExamAttempt::with([
            'session.package.sections' => fn ($query) => $query->active()->with('questions:id'),
            'session.programAccess',
        ])
            ->where('id', $attemptId)
            ->first();

        if (! $attempt) {
            return $this->notFoundResponse('Exam attempt not found');
        }

        // Verify ownership
        if ($attempt->session->user_id !== $user->id) {
            return $this->unauthorizedResponse();
        }

        $this->authorizeAttempt($user, $attempt, true);

        if ($this->isAttemptExpired($attempt)) {
            return $this->errorResponse('Exam attempt has expired', 410);
        }

        // Check if answers already generated
        $answers = $attempt->answers()->with('question')->orderBy('id')->get();

        if ($answers->isEmpty()) {
            // Generate questions
            $answers = $this->generateQuestions($attempt);
        }

        $sections = $attempt->session->package->sections;
        $sectionByQuestionId = [];
        foreach ($sections as $section) {
            foreach ($section->questions as $question) {
                $sectionByQuestionId[$question->id] = $section;
            }
        }

        // Transform response (hide answer keys)
        $data = $answers->map(function ($ans) use ($sectionByQuestionId) {
            $q = $ans->question;

            $item = [
                'id' => $ans->id,
                'question_id' => $q->id,
                'type' => $q->type instanceof QuestionType ? $q->type->value : $q->type,
                'stem' => $q->stem,
                'options' => $q->options,
                'user_answer' => $ans->answer,
                'flagged' => $ans->flagged,
                'revision' => $ans->sync_revision,
            ];
            $section = $sectionByQuestionId[$q->id] ?? null;
            if ($section) {
                $item += [
                    'section_id' => $section->id,
                    'section_title' => $section->subject,
                    'section_timer_minutes' => $section->section_timer_minutes,
                    'transition_mode' => $section->transition_mode,
                    'break_duration_seconds' => $section->break_duration_seconds,
                ];
            }

            return $item;
        });

        $package = $attempt->session->package;

        return response()->json([
            'success' => true,
            'message' => 'Questions retrieved successfully',
            'data' => $data,
            'meta' => [
                'package_id' => $package->id,
                'package_name' => $package->name,
                'duration_minutes' => $attempt->session->package->duration_minutes,
                'visual_mode' => $package->visual_mode,
                'scoring_mode' => $package->scoring_mode,
                'randomize' => $package->randomize,
                'negative_marking' => $package->negative_marking,
                'show_result_mode' => $package->show_result_mode,
                'proctor_status' => $attempt->proctor_status ?? 'active',
                'started_at' => $attempt->started_at->toIso8601String(),
                'expires_at' => $this->attemptDeadline($attempt)->toIso8601String(),
                'server_now' => now()->toIso8601String(),
                'sections' => $sections->map(fn ($section) => [
                    'id' => $section->id,
                    'subject' => $section->subject,
                    'section_timer_minutes' => $section->section_timer_minutes,
                    'transition_mode' => $section->transition_mode,
                    'break_duration_seconds' => $section->break_duration_seconds,
                    'question_count' => $section->questions->isNotEmpty()
                        ? $section->questions->count()
                        : (int) $section->num_questions,
                ])->values(),
            ],
        ]);
    }

    /**
     * Autosave answer.
     */
    #[OA\Post(
        path: '/api/v1/exams/{attempt}/answers',
        summary: 'Autosave answer',
        description: 'Saves the user answer for a specific question.',
        tags: ['CBT'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'attempt',
                description: 'Exam attempt ID',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            ),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['question_id', 'expected_revision', 'idempotency_key'],
                properties: [
                    new OA\Property(property: 'question_id', type: 'integer', example: 50),
                    new OA\Property(property: 'answer', type: 'string', example: 'B', nullable: true),
                    new OA\Property(property: 'flagged', type: 'boolean', example: false),
                    new OA\Property(property: 'expected_revision', type: 'integer', example: 2),
                    new OA\Property(property: 'idempotency_key', type: 'string', format: 'uuid'),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Answer saved',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Answer saved'),
                        new OA\Property(
                            property: 'data',
                            type: 'object',
                            properties: [
                                new OA\Property(property: 'revision', type: 'integer', example: 3),
                                new OA\Property(property: 'idempotent', type: 'boolean', example: false),
                            ],
                        ),
                    ]
                )
            ),
            new OA\Response(response: 404, description: 'Question not found in this attempt'),
            new OA\Response(response: 400, description: 'Exam already submitted'),
            new OA\Response(response: 409, description: 'Answer revision conflict'),
            new OA\Response(response: 410, description: 'Exam attempt has expired'),
        ]
    )]
    public function saveAnswer(Request $request, $attemptId)
    {
        $validated = $request->validate([
            'question_id' => 'required|integer',
            'answer' => 'sometimes|nullable',
            'flagged' => 'sometimes|boolean',
            'expected_revision' => 'required|integer|min:0',
            'idempotency_key' => 'required|uuid',
        ]);

        if (! array_key_exists('answer', $validated) && ! array_key_exists('flagged', $validated)) {
            return $this->validationErrorResponse([
                'answer' => ['An answer or flagged value is required.'],
            ]);
        }

        $user = $request->user();

        return DB::transaction(function () use ($attemptId, $user, $validated) {
            $attempt = ExamAttempt::with(['session.programAccess', 'session.package'])
                ->whereKey($attemptId)
                ->lockForUpdate()
                ->first();

            if (! $attempt) {
                return $this->notFoundResponse('Exam attempt not found');
            }

            if ($attempt->session->user_id !== $user->id) {
                return $this->unauthorizedResponse();
            }

            $this->authorizeAttempt($user, $attempt);

            if ($attempt->submitted_at) {
                return $this->errorResponse('Exam already submitted', 400);
            }

            if ($this->isAttemptExpired($attempt)) {
                return $this->errorResponse('Exam attempt has expired', 410);
            }

            $answer = ExamAnswer::query()
                ->where('attempt_id', $attempt->id)
                ->where('question_id', $validated['question_id'])
                ->lockForUpdate()
                ->first();

            if (! $answer) {
                return $this->errorResponse('Question not found in this attempt', 404);
            }

            if ($answer->last_sync_key === $validated['idempotency_key']) {
                return $this->successResponse([
                    'revision' => $answer->sync_revision,
                    'idempotent' => true,
                ], 'Answer already synchronized');
            }

            if ($answer->sync_revision !== $validated['expected_revision']) {
                return $this->errorResponse(
                    'Answer changed on the server; reload or resolve the local draft before retrying.',
                    409,
                    ['current_revision' => $answer->sync_revision],
                );
            }

            $updates = [
                'sync_revision' => $answer->sync_revision + 1,
                'last_sync_key' => $validated['idempotency_key'],
            ];
            if (array_key_exists('answer', $validated)) {
                $updates['answer'] = $validated['answer'];
            }
            if (array_key_exists('flagged', $validated)) {
                $updates['flagged'] = $validated['flagged'];
            }

            $answer->update($updates);

            return $this->successResponse([
                'revision' => $answer->sync_revision,
                'idempotent' => false,
            ], 'Answer saved');
        });
    }

    /**
     * Submit exam and calculate score.
     */
    #[OA\Post(
        path: '/api/v1/exams/{attempt}/submit',
        summary: 'Submit exam',
        description: 'Submits the exam, calculates the score, and finishes the session.',
        tags: ['CBT'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'attempt',
                description: 'Exam attempt ID',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Exam submitted successfully',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Exam submitted successfully'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'score', type: 'integer', example: 85),
                                new OA\Property(property: 'submitted_at', type: 'string', format: 'date-time'),
                            ],
                            type: 'object'
                        ),
                    ]
                )
            ),
            new OA\Response(response: 400, description: 'Exam already submitted'),
            new OA\Response(response: 410, description: 'Exam attempt has expired'),
        ]
    )]
    public function submit(Request $request, $attemptId)
    {
        $user = $request->user();

        $attempt = ExamAttempt::with(['answers.question', 'session.programAccess', 'session.package'])
            ->where('id', $attemptId)
            ->first();

        if (! $attempt) {
            return $this->notFoundResponse('Exam attempt not found');
        }

        if ($attempt->session->user_id !== $user->id) {
            return $this->unauthorizedResponse();
        }

        $this->authorizeAttempt($user, $attempt);

        if ($attempt->submitted_at) {
            return $this->errorResponse('Exam already submitted', 400);
        }

        if ($this->isAttemptExpired($attempt)) {
            return $this->errorResponse('Exam attempt has expired', 410);
        }

        // Calculate Score
        $totalScore = 0;

        $transactionResponse = DB::transaction(function () use ($attempt, $user, &$totalScore) {
            $access = ProgramAccess::query()->lockForUpdate()->findOrFail($attempt->session->program_access_id);
            $attempt = ExamAttempt::query()
                ->with(['answers.question', 'session.package'])
                ->lockForUpdate()
                ->findOrFail($attempt->id);

            if ($attempt->submitted_at) {
                return $this->errorResponse('Exam already submitted', 400);
            }

            if ($this->isAttemptExpired($attempt)) {
                return $this->errorResponse('Exam attempt has expired', 410);
            }

            foreach ($attempt->answers as $ans) {
                $result = $this->scorer->score($ans->question, $ans->answer);

                $ans->update([
                    'is_correct' => $result['is_correct'],
                    'score' => $result['score'],
                ]);

                $totalScore += $result['score'];
            }

            $attempt->update([
                'submitted_at' => now(),
                'score_total' => $totalScore,
            ]);

            // Mark session as finished
            $attempt->session->update([
                'status' => 'finished',
                'end_at' => now(),
            ]);

            $this->activities->handle(
                $access,
                'assessment',
                'assessment_submitted',
                "exam-attempt:{$attempt->id}",
                $user,
                ExamAttempt::class,
                (string) $attempt->id,
                [
                    'package_id' => $attempt->session->package_id,
                    'score' => $totalScore,
                ],
            );

            return null;
        });
        if ($transactionResponse !== null) {
            return $transactionResponse;
        }

        $attempt->refresh();

        try {
            app(\App\Domain\Gamification\PointService::class)->awardCbtAchievement($user, $attempt);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Failed awarding CBT achievement points: {$e->getMessage()}");
        }

        return $this->successResponse([
            'score' => $totalScore,
            'submitted_at' => $attempt->submitted_at,
        ], 'Exam submitted successfully');
    }

    /**
     * Get exam result.
     */
    #[OA\Get(
        path: '/api/v1/exams/{attempt}/result',
        summary: 'Get exam result',
        description: 'Retrieves the result of a submitted exam.',
        tags: ['CBT'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(
                name: 'attempt',
                description: 'Exam attempt ID',
                in: 'path',
                required: true,
                schema: new OA\Schema(type: 'integer')
            ),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Exam result retrieved',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Exam result retrieved'),
                        new OA\Property(
                            property: 'data',
                            properties: [
                                new OA\Property(property: 'attempt_id', type: 'integer', example: 1),
                                new OA\Property(property: 'package_id', type: 'integer', example: 10),
                                new OA\Property(property: 'package_name', type: 'string', example: 'Tryout SNBT 1'),
                                new OA\Property(property: 'score_total', type: 'integer', example: 85),
                                new OA\Property(property: 'submitted_at', type: 'string', format: 'date-time'),
                            ],
                            type: 'object'
                        ),
                    ]
                )
            ),
            new OA\Response(response: 400, description: 'Exam not yet submitted'),
        ]
    )]
    public function getResult(Request $request, $attemptId)
    {
        $user = $request->user();
        $attempt = ExamAttempt::with(['session.package', 'session.programAccess'])
            ->where('id', $attemptId)
            ->first();

        if (! $attempt) {
            return $this->notFoundResponse('Exam attempt not found');
        }

        if ($attempt->session->user_id !== $user->id) {
            return $this->unauthorizedResponse();
        }

        $this->authorizeAttempt($user, $attempt, true);

        if (! $attempt->submitted_at) {
            return $this->errorResponse('Exam not yet submitted', 400);
        }

        return $this->successResponse([
            'attempt_id' => $attempt->id,
            'package_id' => $attempt->session->package_id,
            'package_name' => $attempt->session->package->name,
            'score_total' => $attempt->score_total,
            'submitted_at' => $attempt->submitted_at,
            // Add detailed breakdown if needed
        ], 'Exam result retrieved');
    }

    private function generateQuestions(ExamAttempt $attempt)
    {
        return DB::transaction(function () use ($attempt) {
            $attempt = ExamAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            $existingAnswers = $attempt->answers()->with('question')->orderBy('id')->get();

            if ($existingAnswers->isNotEmpty()) {
                return $existingAnswers;
            }

            $package = $attempt->session->package;
            $sections = $package->sections()->active()->get();
            $generatedAnswers = collect([]);

            foreach ($sections as $section) {
                $questions = $section->questions()->lockForUpdate()->get();

                if ($questions->isNotEmpty()) {
                    if ($questions->contains(fn (Question $question) => $question->status !== 'approved' || $question->row_status !== 1 || $question->bank_id !== $section->bank_id)) {
                        throw ValidationException::withMessages([
                            'questions' => 'Blueprint ini memiliki soal yang tidak lagi aktif, Approved, atau berada di bank yang dipilih.',
                        ]);
                    }

                    if ($package->randomize) {
                        $questions = $questions->shuffle();
                    }
                } else {
                    $questions = Question::query()
                        ->active()
                        ->where('status', 'approved')
                        ->where('bank_id', $section->bank_id)
                        ->inRandomOrder()
                        ->limit($section->num_questions)
                        ->get();
                }

                foreach ($questions as $question) {
                    $ans = ExamAnswer::create([
                        'attempt_id' => $attempt->id,
                        'question_id' => $question->id,
                        'answer' => null,
                        'is_correct' => false,
                        'score' => 0,
                    ]);
                    $ans->setRelation('question', $question);
                    $generatedAnswers->push($ans);
                }
            }

            return $generatedAnswers;
        });
    }

    private function authorizeAttempt(User $user, ExamAttempt $attempt, bool $readOnly = false): void
    {
        $this->assessmentAccess->authorize(
            $user,
            $attempt->session->programAccess,
            $attempt->session->package_id,
            $readOnly,
        );
    }

    private function sameBranch(mixed $firstBranchId, mixed $secondBranchId): bool
    {
        if ($firstBranchId === null || $secondBranchId === null) {
            return $firstBranchId === null && $secondBranchId === null;
        }

        return (int) $firstBranchId === (int) $secondBranchId;
    }

    private function attemptDeadline(ExamAttempt $attempt): Carbon
    {
        return $attempt->started_at->copy()->addMinutes($attempt->session->package->duration_minutes);
    }

    private function isAttemptExpired(ExamAttempt $attempt): bool
    {
        return now()->greaterThan($this->attemptDeadline($attempt));
    }
}
