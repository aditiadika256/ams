<?php

namespace App\Domain\CBT;

use App\Http\Controllers\Controller;
use App\Models\ExamPackage;
use App\Models\ExamSection;
use App\Models\Question;
use App\Models\QuestionBank;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Assessment Blueprints',
    description: 'Layer 2 CBT: Blueprint Package Builder Endpoints'
)]
class ExamBlueprintController extends Controller
{
    /**
     * List all exam packages / blueprints.
     */
    #[OA\Get(
        path: '/api/v1/assessment/blueprints',
        summary: 'List assessment blueprints (Layer 2 CBT)',
        description: 'Retrieves a paginated list of blueprint exam packages with their sections.',
        tags: ['Assessment Blueprints'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'visual_mode', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['standard', 'cpns', 'utbk', 'akm', 'osn', 'omi'])),
            new OA\Parameter(name: 'scoring_mode', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['same_weight', 'custom_weight', 'scale_tkp', 'irt_2pl'])),
            new OA\Parameter(name: 'page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 1)),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 15)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Blueprints retrieved successfully',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'success', type: 'boolean', example: true),
                        new OA\Property(property: 'message', type: 'string', example: 'Blueprints retrieved successfully'),
                        new OA\Property(property: 'data', type: 'array', items: new OA\Items(type: 'object')),
                    ]
                )
            ),
            new OA\Response(response: 401, description: 'Unauthenticated'),
        ]
    )]
    public function index(Request $request): JsonResponse
    {
        $query = ExamPackage::query()
            ->active()
            ->with(['sections' => fn ($q) => $q->active()->withCount('questions')]);

        if ($request->filled('search')) {
            $search = $request->query('search');
            $query->where('name', 'ilike', "%{$search}%");
        }

        if ($request->filled('visual_mode')) {
            $query->where('visual_mode', $request->query('visual_mode'));
        }

        if ($request->filled('scoring_mode')) {
            $query->where('scoring_mode', $request->query('scoring_mode'));
        }

        $perPage = (int) $request->query('per_page', 15);
        $blueprints = $query->latest('id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Blueprints retrieved successfully',
            'data' => $blueprints->items(),
            'meta' => [
                'current_page' => $blueprints->currentPage(),
                'last_page' => $blueprints->lastPage(),
                'per_page' => $blueprints->perPage(),
                'total' => $blueprints->total(),
            ],
        ]);
    }

    /**
     * Store a new blueprint exam package with sections.
     */
    #[OA\Post(
        path: '/api/v1/assessment/blueprints',
        summary: 'Create assessment blueprint package',
        description: 'Creates a blueprint package with multi-sections and scoring configuration.',
        tags: ['Assessment Blueprints'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'duration_minutes'],
                properties: [
                    new OA\Property(property: 'name', type: 'string', example: 'Tryout SKD CPNS 2026 Gelombang 1'),
                    new OA\Property(property: 'visual_mode', type: 'string', enum: ['standard', 'cpns', 'utbk', 'akm', 'osn', 'omi'], default: 'cpns'),
                    new OA\Property(property: 'scoring_mode', type: 'string', enum: ['same_weight', 'custom_weight', 'scale_tkp', 'irt_2pl'], default: 'same_weight'),
                    new OA\Property(property: 'negative_marking', type: 'boolean', default: false),
                    new OA\Property(property: 'level', type: 'string', default: 'cpns'),
                    new OA\Property(property: 'duration_minutes', type: 'integer', default: 100),
                    new OA\Property(property: 'randomize', type: 'boolean', default: true),
                    new OA\Property(property: 'show_result_mode', type: 'string', enum: ['immediate', 'after'], default: 'after'),
                    new OA\Property(property: 'sections', type: 'array', items: new OA\Items(type: 'object')),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Blueprint created successfully'),
            new OA\Response(response: 422, description: 'Validation failed'),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'visual_mode' => 'nullable|string|in:standard,cpns,utbk,akm,osn,omi',
            'scoring_mode' => 'nullable|string|in:same_weight,custom_weight,scale_tkp,irt_2pl',
            'negative_marking' => 'nullable|boolean',
            'level' => 'nullable|string|max:50',
            'duration_minutes' => 'required|integer|min:1',
            'randomize' => 'nullable|boolean',
            'show_result_mode' => 'nullable|string|in:immediate,after',
            'sections' => 'required|array|min:1',
            'sections.*.subject' => 'required_with:sections|string|max:150',
            'sections.*.sort_order' => 'nullable|integer|min:1',
            'sections.*.transition_mode' => 'nullable|string|in:direct_continuous,intermission_break',
            'sections.*.break_duration_seconds' => 'nullable|integer|min:0',
            'sections.*.section_timer_minutes' => 'nullable|integer|min:1',
            'sections.*.num_questions' => 'sometimes|integer|min:1',
            'sections.*.bank_id' => 'required|integer|exists:question_banks,id,row_status,1',
            'sections.*.question_ids' => 'required|array|min:1',
            'sections.*.question_ids.*' => 'required|integer|distinct|exists:questions,id',
        ]);

        $blueprint = DB::transaction(function () use ($validated) {
            $branchId = $this->branchForNewPackage();
            $this->lockActiveBanks($validated['sections'], $branchId);
            $this->validateSelectedQuestions($validated['sections'], $branchId);
            $package = ExamPackage::create([
                'branch_id' => $branchId,
                'name' => $validated['name'],
                'visual_mode' => $validated['visual_mode'] ?? 'standard',
                'scoring_mode' => $validated['scoring_mode'] ?? 'same_weight',
                'negative_marking' => $validated['negative_marking'] ?? false,
                'level' => $validated['level'] ?? 'umum',
                'duration_minutes' => $validated['duration_minutes'],
                'randomize' => $validated['randomize'] ?? true,
                'show_result_mode' => $validated['show_result_mode'] ?? 'after',
            ]);

            $this->syncSections($package, $validated['sections']);

            return $package->load(['sections' => fn ($query) => $query->active()->with('questions')]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Blueprint created successfully',
            'data' => $blueprint,
        ], 201);
    }

    /**
     * Get single blueprint package detail.
     */
    #[OA\Get(
        path: '/api/v1/assessment/blueprints/{id}',
        summary: 'Get assessment blueprint detail',
        tags: ['Assessment Blueprints'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Blueprint retrieved successfully'),
            new OA\Response(response: 404, description: 'Blueprint not found'),
        ]
    )]
    public function show(int $id): JsonResponse
    {
        $blueprint = ExamPackage::query()
            ->active()
            ->with(['sections' => fn ($q) => $q->active()->with('questions')])
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'message' => 'Blueprint retrieved successfully',
            'data' => $blueprint,
        ]);
    }

    /**
     * Update blueprint package.
     */
    #[OA\Put(
        path: '/api/v1/assessment/blueprints/{id}',
        summary: 'Update assessment blueprint',
        tags: ['Assessment Blueprints'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Blueprint updated successfully'),
            new OA\Response(response: 404, description: 'Blueprint not found'),
        ]
    )]
    public function update(Request $request, int $id): JsonResponse
    {
        $package = ExamPackage::query()->active()->findOrFail($id);

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'visual_mode' => 'nullable|string|in:standard,cpns,utbk,akm,osn,omi',
            'scoring_mode' => 'nullable|string|in:same_weight,custom_weight,scale_tkp,irt_2pl',
            'negative_marking' => 'nullable|boolean',
            'level' => 'nullable|string|max:50',
            'duration_minutes' => 'sometimes|required|integer|min:1',
            'randomize' => 'nullable|boolean',
            'show_result_mode' => 'nullable|string|in:immediate,after',
            'sections' => 'sometimes|required|array|min:1',
            'sections.*.id' => "sometimes|integer|exists:exam_sections,id,package_id,{$package->id},row_status,1",
            'sections.*.subject' => 'required_with:sections|string|max:150',
            'sections.*.sort_order' => 'nullable|integer|min:1',
            'sections.*.transition_mode' => 'nullable|string|in:direct_continuous,intermission_break',
            'sections.*.break_duration_seconds' => 'nullable|integer|min:0',
            'sections.*.section_timer_minutes' => 'nullable|integer|min:1',
            'sections.*.num_questions' => 'sometimes|integer|min:1',
            'sections.*.bank_id' => 'required_with:sections|integer|exists:question_banks,id,row_status,1',
            'sections.*.question_ids' => 'required_with:sections|array|min:1',
            'sections.*.question_ids.*' => 'required|integer|distinct|exists:questions,id',
        ]);

        $package = DB::transaction(function () use ($package, $validated) {
            $package = ExamPackage::query()
                ->active()
                ->lockForUpdate()
                ->findOrFail($package->id);

            if (isset($validated['sections'])) {
                $this->lockActiveBanks($validated['sections'], $package->branch_id);
                $this->validateSelectedQuestions($validated['sections'], $package->branch_id);
            }

            $package->update(Arr::except($validated, ['sections']));

            if (isset($validated['sections'])) {
                $this->syncSections($package, $validated['sections']);
            }

            return $package->load(['sections' => fn ($query) => $query->active()->with('questions')]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Blueprint updated successfully',
            'data' => $package,
        ]);
    }

    private function lockActiveBanks(array $sections, ?int $branchId): void
    {
        $bankIds = collect($sections)
            ->pluck('bank_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values();

        $banks = QuestionBank::query()
            ->whereIn('id', $bankIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'row_status'])
            ->keyBy('id');

        foreach ($sections as $index => $section) {
            $bank = $banks->get((int) $section['bank_id']);

            if (! $bank || $bank->row_status !== 1 || ! $this->sameBranch($bank->branch_id, $branchId)) {
                throw ValidationException::withMessages([
                    "sections.{$index}.bank_id" => 'The selected bank must be active and belong to the blueprint branch.',
                ]);
            }
        }
    }

    private function validateSelectedQuestions(array $sections, ?int $branchId): void
    {
        foreach ($sections as $index => $section) {
            $validQuestionIds = Question::query()
                ->active()
                ->lockForUpdate()
                ->where('status', 'approved')
                ->where('bank_id', $section['bank_id'])
                ->when(
                    $branchId === null,
                    fn ($query) => $query->whereNull('branch_id'),
                    fn ($query) => $query->where('branch_id', $branchId)
                )
                ->whereIn('id', $section['question_ids'])
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if (count($validQuestionIds) !== count($section['question_ids'])) {
                throw ValidationException::withMessages([
                    "sections.{$index}.question_ids" => 'Pilih hanya soal aktif berstatus Approved dari bank yang dipilih.',
                ]);
            }
        }
    }

    private function branchForNewPackage(): ?int
    {
        $user = request()->user();
        if (! $user || $user->hasRole(['superadmin', 'super_admin', 'direktur'])) {
            return null;
        }

        return $user->branch_id === null ? null : (int) $user->branch_id;
    }

    private function sameBranch(mixed $firstBranchId, mixed $secondBranchId): bool
    {
        if ($firstBranchId === null || $secondBranchId === null) {
            return $firstBranchId === null && $secondBranchId === null;
        }

        return (int) $firstBranchId === (int) $secondBranchId;
    }

    private function syncSections(ExamPackage $package, array $sections): void
    {
        $existingSections = $package->sections()->active()->get()->keyBy('id');
        $retainedIds = [];

        foreach ($sections as $index => $sectionData) {
            $section = isset($sectionData['id'])
                ? $existingSections->get($sectionData['id'])
                : null;

            $section ??= new ExamSection(['package_id' => $package->id]);
            $section->fill([
                'subject' => $sectionData['subject'],
                'sort_order' => $sectionData['sort_order'] ?? ($index + 1),
                'transition_mode' => $sectionData['transition_mode'] ?? 'direct_continuous',
                'break_duration_seconds' => $sectionData['break_duration_seconds'] ?? 0,
                'section_timer_minutes' => $sectionData['section_timer_minutes'] ?? null,
                'num_questions' => count($sectionData['question_ids']),
                'bank_id' => $sectionData['bank_id'],
                'row_status' => 1,
            ])->save();

            $retainedIds[] = $section->id;
            $syncData = [];
            foreach ($sectionData['question_ids'] as $questionOrder => $questionId) {
                $syncData[$questionId] = ['sort_order' => $questionOrder + 1];
            }
            $section->questions()->sync($syncData);
        }

        $package->sections()
            ->active()
            ->whereNotIn('id', $retainedIds)
            ->update(['row_status' => -1]);
    }

    /**
     * Soft delete blueprint package.
     */
    #[OA\Delete(
        path: '/api/v1/assessment/blueprints/{id}',
        summary: 'Delete assessment blueprint',
        tags: ['Assessment Blueprints'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Blueprint deleted successfully'),
            new OA\Response(response: 404, description: 'Blueprint not found'),
        ]
    )]
    public function destroy(int $id): JsonResponse
    {
        $package = ExamPackage::query()->active()->findOrFail($id);
        $package->update(['row_status' => -1]);

        return response()->json([
            'success' => true,
            'message' => 'Blueprint deleted successfully',
        ]);
    }
}
