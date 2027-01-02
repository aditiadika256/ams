<?php

namespace App\Domain\Certificate;

use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use App\Models\ProgramAccess;
use App\Models\ProgramCertificate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Tag(
    name: 'Admin - Certificates & Validation',
    description: 'Master certificate templates and manual issuance/approval/revocation queue'
)]
class AdminCertificateController extends Controller
{
    public function __construct(
        private readonly CertificateEligibilityService $eligibility,
    ) {}

    // =========================================================================
    // 1. MASTER CERTIFICATE TEMPLATES (Component Tool > Certificate)
    // =========================================================================

    #[OA\Get(
        path: '/api/v1/admin/certificates/templates',
        summary: 'List certificate templates with program & search filter',
        tags: ['Admin - Certificates & Validation'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'program_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20)),
        ],
        responses: [new OA\Response(response: 200, description: 'Templates retrieved successfully')]
    )]
    public function templateIndex(Request $request): JsonResponse
    {
        $query = CertificateTemplate::with('program:id,name,slug')
            ->withCount('certificates')
            ->where('row_status', 1);

        if ($request->filled('program_id')) {
            $query->where('program_id', $request->query('program_id'));
        }

        if ($request->filled('search')) {
            $like = '%'.mb_strtolower(trim((string) $request->query('search'))).'%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(serial_prefix) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(signer_name) LIKE ?', [$like]);
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $templates = $query->latest('id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Certificate templates retrieved successfully',
            'data' => $templates->items(),
            'meta' => [
                'current_page' => $templates->currentPage(),
                'last_page' => $templates->lastPage(),
                'per_page' => $templates->perPage(),
                'total' => $templates->total(),
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/certificates/templates',
        summary: 'Create a certificate template',
        tags: ['Admin - Certificates & Validation'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['name', 'signer_name'],
                properties: [
                    new OA\Property(property: 'program_id', type: 'integer', nullable: true),
                    new OA\Property(property: 'name', type: 'string'),
                    new OA\Property(property: 'serial_prefix', type: 'string', example: 'ARK/PRG'),
                    new OA\Property(property: 'signer_name', type: 'string'),
                    new OA\Property(property: 'signer_title', type: 'string'),
                    new OA\Property(property: 'background_image_url', type: 'string', nullable: true),
                    new OA\Property(property: 'min_cbt_score', type: 'number', example: 60),
                    new OA\Property(property: 'min_attendance_percentage', type: 'number', example: 80),
                    new OA\Property(property: 'requires_manual_approval', type: 'boolean', example: true),
                    new OA\Property(property: 'is_active', type: 'boolean', example: true),
                ]
            )
        ),
        responses: [new OA\Response(response: 201, description: 'Template created successfully')]
    )]
    public function templateStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'program_id' => 'nullable|integer|exists:programs,id',
            'name' => 'required|string|max:255',
            'serial_prefix' => 'nullable|string|max:40',
            'signer_name' => 'required|string|max:150',
            'signer_title' => 'nullable|string|max:150',
            'background_image_url' => 'nullable|url:http,https|max:500',
            'layout_config' => 'nullable|array',
            'min_cbt_score' => 'nullable|numeric|min:0|max:100',
            'min_attendance_percentage' => 'nullable|numeric|min:0|max:100',
            'requires_manual_approval' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        $template = CertificateTemplate::create([
            'program_id' => $validated['program_id'] ?? null,
            'name' => $validated['name'],
            'serial_prefix' => $validated['serial_prefix'] ?? 'ARK/PRG',
            'signer_name' => $validated['signer_name'],
            'signer_title' => $validated['signer_title'] ?? 'Direktur Akademik',
            'background_image_url' => $validated['background_image_url'] ?? null,
            'layout_config' => $validated['layout_config'] ?? null,
            'min_cbt_score' => $validated['min_cbt_score'] ?? 60,
            'min_attendance_percentage' => $validated['min_attendance_percentage'] ?? 80,
            'requires_manual_approval' => $validated['requires_manual_approval'] ?? true,
            'is_active' => $validated['is_active'] ?? true,
            'row_status' => 1,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Template sertifikat berhasil dibuat.',
            'data' => $template->load('program:id,name,slug'),
        ], 201);
    }

    #[OA\Put(
        path: '/api/v1/admin/certificates/templates/{id}',
        summary: 'Update a certificate template',
        tags: ['Admin - Certificates & Validation'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Template updated successfully')]
    )]
    public function templateUpdate(Request $request, int $id): JsonResponse
    {
        $template = CertificateTemplate::where('row_status', 1)->findOrFail($id);

        $validated = $request->validate([
            'program_id' => 'sometimes|nullable|integer|exists:programs,id',
            'name' => 'sometimes|required|string|max:255',
            'serial_prefix' => 'sometimes|string|max:40',
            'signer_name' => 'sometimes|required|string|max:150',
            'signer_title' => 'sometimes|string|max:150',
            'background_image_url' => 'sometimes|nullable|url:http,https|max:500',
            'layout_config' => 'sometimes|nullable|array',
            'min_cbt_score' => 'sometimes|numeric|min:0|max:100',
            'min_attendance_percentage' => 'sometimes|numeric|min:0|max:100',
            'requires_manual_approval' => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
        ]);

        $template->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Template sertifikat berhasil diperbarui.',
            'data' => $template->fresh('program:id,name,slug'),
        ]);
    }

    #[OA\Delete(
        path: '/api/v1/admin/certificates/templates/{id}',
        summary: 'Soft delete a certificate template',
        tags: ['Admin - Certificates & Validation'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Template deleted successfully')]
    )]
    public function templateDestroy(int $id): JsonResponse
    {
        $template = CertificateTemplate::where('row_status', 1)->findOrFail($id);
        $template->update(['row_status' => -1, 'is_active' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Template sertifikat berhasil dihapus.',
        ]);
    }

    // =========================================================================
    // 2. CERTIFICATE VALIDATION QUEUE (Monitor > Certificate Validation)
    // =========================================================================

    #[OA\Get(
        path: '/api/v1/admin/certificates',
        summary: 'List issued & pending certificates for admin validation',
        tags: ['Admin - Certificates & Validation'],
        security: [['bearerAuth' => []]],
        parameters: [
            new OA\Parameter(name: 'approval_status', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['pending', 'approved', 'revoked'])),
            new OA\Parameter(name: 'program_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'search', in: 'query', required: false, schema: new OA\Schema(type: 'string')),
            new OA\Parameter(name: 'per_page', in: 'query', required: false, schema: new OA\Schema(type: 'integer', default: 20)),
        ],
        responses: [new OA\Response(response: 200, description: 'Certificates validation queue retrieved successfully')]
    )]
    public function certificateIndex(Request $request): JsonResponse
    {
        $query = ProgramCertificate::with([
            'programAccess.user:id,name,email',
            'programAccess.program:id,name,slug',
            'programAccess.batch:id,name',
            'template:id,name,serial_prefix',
            'approver:id,name',
        ]);

        if ($request->filled('program_id')) {
            $programId = (int) $request->query('program_id');
            $query->whereHas('programAccess', fn ($q) => $q->where('program_id', $programId));
        }

        if ($request->filled('approval_status')) {
            $status = $request->query('approval_status');
            if ($status === 'revoked') {
                $query->whereNotNull('revoked_at');
            } else {
                $query->whereNull('revoked_at')->where('approval_status', $status);
            }
        }

        if ($request->filled('search')) {
            $like = '%'.mb_strtolower(trim((string) $request->query('search'))).'%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw('LOWER(certificate_number) LIKE ?', [$like])
                    ->orWhereHas('programAccess.user', function ($uq) use ($like) {
                        $uq->whereRaw('LOWER(name) LIKE ?', [$like])
                            ->orWhereRaw('LOWER(email) LIKE ?', [$like]);
                    });
            });
        }

        $stats = ProgramCertificate::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN revoked_at IS NULL AND approval_status = 'pending' THEN 1 ELSE 0 END) as pending")
            ->selectRaw("SUM(CASE WHEN revoked_at IS NULL AND approval_status = 'approved' THEN 1 ELSE 0 END) as approved")
            ->selectRaw('SUM(CASE WHEN revoked_at IS NOT NULL THEN 1 ELSE 0 END) as revoked')
            ->first();

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $items = $query->latest('id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Certificates retrieved successfully',
            'data' => [
                'summary' => [
                    'total' => (int) ($stats->total ?? 0),
                    'pending' => (int) ($stats->pending ?? 0),
                    'approved' => (int) ($stats->approved ?? 0),
                    'revoked' => (int) ($stats->revoked ?? 0),
                ],
                'items' => $items->items(),
                'meta' => [
                    'current_page' => $items->currentPage(),
                    'last_page' => $items->lastPage(),
                    'per_page' => $items->perPage(),
                    'total' => $items->total(),
                ],
            ],
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/certificates/issue-manual',
        summary: 'Manually issue and approve a certificate for a student program access',
        tags: ['Admin - Certificates & Validation'],
        security: [['bearerAuth' => []]],
        responses: [new OA\Response(response: 201, description: 'Certificate issued manually')]
    )]
    public function issueManual(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'program_access_id' => 'required|integer|exists:program_accesses,id',
            'certificate_template_id' => 'nullable|integer|exists:certificate_templates,id',
            'notes' => 'nullable|string|max:500',
        ]);

        $access = ProgramAccess::with(['user', 'program', 'batch'])
            ->findOrFail($validated['program_access_id']);

        $existing = ProgramCertificate::where('program_access_id', $access->id)->first();
        if ($existing) {
            return response()->json([
                'success' => false,
                'message' => 'Akses program ini sudah memiliki sertifikat ('.$existing->certificate_number.'). Gunakan tombol Setujui / Restore jika ingin mengaktifkan.',
            ], 422);
        }

        $template = ! empty($validated['certificate_template_id'])
            ? CertificateTemplate::findOrFail($validated['certificate_template_id'])
            : CertificateTemplate::where('row_status', 1)
                ->where('is_active', true)
                ->where(fn ($q) => $q->where('program_id', $access->program_id)->orWhereNull('program_id'))
                ->orderByRaw('CASE WHEN program_id IS NOT NULL THEN 0 ELSE 1 END')
                ->latest('id')
                ->first();

        $eligibility = $this->eligibility->evaluate($access, $template);
        if (! $eligibility['is_eligible']) {
            return response()->json([
                'success' => false,
                'message' => 'Certificate eligibility belum terpenuhi: pembayaran, CBT, dan kehadiran harus memenuhi ketentuan.',
                'data' => $eligibility,
            ], 422);
        }

        $serial = CertificateTemplate::formatSerial($template);

        $certificate = ProgramCertificate::create([
            'program_access_id' => $access->id,
            'certificate_template_id' => $template?->id,
            'certificate_number' => $serial,
            'approval_status' => 'approved',
            'snapshot' => [
                'user_id' => $access->user_id,
                'user_name' => $access->user?->name ?? 'Student',
                'program_id' => $access->program_id,
                'program_name' => $access->program?->name ?? 'Program Arkanin',
                'batch_id' => $access->program_batch_id,
                'batch_name' => $access->batch?->name ?? 'Reguler',
                'signer_name' => $template?->signer_name ?? 'Direktur Akademik Arkanin',
                'signer_title' => $template?->signer_title ?? 'Academic Director',
                'manual_notes' => $validated['notes'] ?? null,
            ],
            'issued_at' => now(),
            'approved_at' => now(),
            'approved_by' => $request->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Sertifikat berhasil diterbitkan dan disetujui.',
            'data' => $certificate->load(['programAccess.user:id,name,email', 'programAccess.program:id,name', 'template:id,name']),
        ], 201);
    }

    #[OA\Post(
        path: '/api/v1/admin/certificates/{id}/approve',
        summary: 'Approve a pending certificate so student can download and verify publicly',
        tags: ['Admin - Certificates & Validation'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Certificate approved')]
    )]
    public function approveCertificate(Request $request, int $id): JsonResponse
    {
        $certificate = ProgramCertificate::with(['programAccess.installmentTrackers', 'template'])->findOrFail($id);
        $eligibility = $certificate->programAccess
            ? $this->eligibility->evaluate($certificate->programAccess, $certificate->template)
            : null;

        if (! ($eligibility['is_eligible'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Certificate eligibility belum terpenuhi sebelum sertifikat disetujui.',
                'data' => $eligibility,
            ], 422);
        }

        if ($certificate->revoked_at !== null) {
            return response()->json([
                'success' => false,
                'message' => 'Sertifikat berstatus revoked. Gunakan aksi Restore untuk mengaktifkan kembali.',
            ], 422);
        }

        $certificate->update([
            'approval_status' => 'approved',
            'approved_at' => now(),
            'approved_by' => $request->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Sertifikat disetujui dan siap diunduh oleh siswa.',
            'data' => $certificate->fresh(['programAccess.user:id,name,email', 'programAccess.program:id,name', 'approver:id,name']),
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/certificates/{id}/revoke',
        summary: 'Revoke a certificate with reason',
        tags: ['Admin - Certificates & Validation'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Certificate revoked')]
    )]
    public function revokeCertificate(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ]);

        $certificate = ProgramCertificate::findOrFail($id);
        $certificate->update([
            'approval_status' => 'revoked',
            'revoked_at' => now(),
            'revoked_reason' => $validated['reason'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Sertifikat berhasil dicabut (revoked).',
            'data' => $certificate->fresh(),
        ]);
    }

    #[OA\Post(
        path: '/api/v1/admin/certificates/{id}/restore',
        summary: 'Restore a revoked certificate back to approved status',
        tags: ['Admin - Certificates & Validation'],
        security: [['bearerAuth' => []]],
        parameters: [new OA\Parameter(name: 'id', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [new OA\Response(response: 200, description: 'Certificate restored')]
    )]
    public function restoreCertificate(Request $request, int $id): JsonResponse
    {
        $certificate = ProgramCertificate::with(['programAccess.installmentTrackers', 'template'])->findOrFail($id);
        $eligibility = $certificate->programAccess
            ? $this->eligibility->evaluate($certificate->programAccess, $certificate->template)
            : null;

        if (! ($eligibility['is_eligible'] ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'Certificate eligibility belum terpenuhi sebelum sertifikat dipulihkan.',
                'data' => $eligibility,
            ], 422);
        }

        $certificate->update([
            'approval_status' => 'approved',
            'revoked_at' => null,
            'revoked_reason' => null,
            'approved_at' => $certificate->approved_at ?? now(),
            'approved_by' => $certificate->approved_by ?? $request->user()->id,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Sertifikat berhasil dipulihkan dan kembali aktif.',
            'data' => $certificate->fresh(),
        ]);
    }
}
