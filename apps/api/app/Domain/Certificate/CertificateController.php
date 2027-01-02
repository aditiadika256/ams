<?php

namespace App\Domain\Certificate;

use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use App\Models\ProgramAccess;
use App\Models\ProgramCertificate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CertificateController extends Controller
{
    public function __construct(
        private readonly CertificateEligibilityService $eligibility,
    ) {}

    /**
     * GET /api/v1/certificates/verify/{certificateNumber}
     * Public verification endpoint for authenticating issued certificates.
     */
    public function verify(string $certificateNumber): JsonResponse
    {
        $certificate = ProgramCertificate::with([
            'programAccess.user',
            'programAccess.program',
            'programAccess.installmentTrackers',
            'template',
        ])
            ->where('certificate_number', $certificateNumber)
            ->first();

        if (! $certificate) {
            return response()->json([
                'success' => false,
                'message' => 'Nomor sertifikat tidak ditemukan atau tidak valid.',
            ], 404);
        }

        $approvalStatus = $certificate->approval_status ?? 'approved';
        $eligibility = $certificate->programAccess
            ? $this->eligibility->evaluate($certificate->programAccess, $certificate->template)
            : null;
        $isEligible = $eligibility['is_eligible'] ?? false;
        $isValid = $certificate->revoked_at === null && $approvalStatus === 'approved' && $isEligible;
        $statusLabel = $certificate->revoked_at !== null
            ? 'REVOKED'
            : (! ($eligibility['installments_fully_paid'] ?? false)
                ? 'PAYMENT_INCOMPLETE'
                : (! $isEligible
                    ? 'ELIGIBILITY_INCOMPLETE'
                    : ($approvalStatus === 'approved' ? 'VALID' : 'PENDING_APPROVAL')));
        $snapshot = $certificate->snapshot ?? [];

        return response()->json([
            'success' => true,
            'data' => [
                'certificate_number' => $certificate->certificate_number,
                'is_valid' => $isValid,
                'status' => $statusLabel,
                'approval_status' => $approvalStatus,
                'student_name' => $snapshot['user_name'] ?? $certificate->programAccess?->user?->name ?? 'Student',
                'program_name' => $snapshot['program_name'] ?? $certificate->programAccess?->program?->name ?? 'Program Arkanin',
                'batch_name' => $snapshot['batch_name'] ?? $certificate->programAccess?->batch?->name ?? 'Batch Standar',
                'signer_name' => $snapshot['signer_name'] ?? $certificate->template?->signer_name,
                'signer_title' => $snapshot['signer_title'] ?? $certificate->template?->signer_title,
                'issued_at' => $certificate->issued_at,
                'approved_at' => $certificate->approved_at,
                'revoked_at' => $certificate->revoked_at,
                'verification_url' => url("/certificates/verify/{$certificate->certificate_number}"),
            ],
        ]);
    }

    /**
     * GET /api/v1/workspace/certificates/{accessId}
     * Check qualification and retrieve/auto-issue digital certificate for student.
     * Rule: Passing grade CBT lulus (score >= 60) AND Presensi kelas >= 80%.
     */
    public function showOrClaim(Request $request, int $accessId): JsonResponse
    {
        $user = $request->user();

        $access = ProgramAccess::with(['program', 'batch'])
            ->where('id', $accessId)
            ->where('user_id', $user->id)
            ->firstOrFail();

        // Resolve active Certificate Template (program-specific or global fallback)
        $template = CertificateTemplate::where('row_status', 1)
            ->where('is_active', true)
            ->where(function ($q) use ($access) {
                $q->where('program_id', $access->program_id)->orWhereNull('program_id');
            })
            ->orderByRaw('CASE WHEN program_id IS NOT NULL THEN 0 ELSE 1 END')
            ->latest('id')
            ->first();

        $eligibility = $this->eligibility->evaluate($access, $template);
        $isEligible = $eligibility['is_eligible'];
        $cbtScore = $eligibility['cbt_score'];
        $minCbt = $eligibility['cbt_passing_grade'];
        $cbtPassed = $eligibility['cbt_passed'];
        $attendanceRate = $eligibility['attendance_rate'];
        $minAttendance = $eligibility['attendance_min_required'];
        $attendancePassed = $eligibility['attendance_passed'];
        $installmentsFullyPaid = $eligibility['installments_fully_paid'];
        $totalSessions = $eligibility['total_sessions'];
        $presentSessions = $eligibility['present_sessions'];

        // Find or Issue Certificate (pending manual validation vs immediate approved based on template)
        $certificate = ProgramCertificate::where('program_access_id', $access->id)->first();

        if (! $certificate && $isEligible) {
            $uniqueSerial = CertificateTemplate::formatSerial($template);
            $requiresManual = $template ? $template->requires_manual_approval : true;
            $approvalStatus = $requiresManual ? 'pending' : 'approved';

            $certificate = ProgramCertificate::create([
                'program_access_id' => $access->id,
                'certificate_template_id' => $template?->id,
                'certificate_number' => $uniqueSerial,
                'approval_status' => $approvalStatus,
                'snapshot' => [
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'program_id' => $access->program_id,
                    'program_name' => $access->program?->name ?? 'Program Bimbingan',
                    'batch_id' => $access->program_batch_id,
                    'batch_name' => $access->batch?->name ?? 'Reguler',
                    'cbt_score' => $cbtScore,
                    'attendance_rate' => $attendanceRate,
                    'signer_name' => $template?->signer_name ?? 'Direktur Akademik Arkanin',
                    'signer_title' => $template?->signer_title ?? 'Academic Director',
                ],
                'issued_at' => now(),
                'approved_at' => $requiresManual ? null : now(),
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'is_eligible' => $isEligible,
                'criteria' => [
                    'cbt_score' => $cbtScore,
                    'cbt_passing_grade' => $minCbt,
                    'cbt_passed' => $cbtPassed,
                    'attendance_rate' => $attendanceRate,
                    'attendance_min_required' => $minAttendance,
                    'attendance_passed' => $attendancePassed,
                    'installments_fully_paid' => $installmentsFullyPaid,
                    'total_sessions' => $totalSessions,
                    'present_sessions' => $presentSessions,
                ],
                'certificate' => $certificate ? [
                    'id' => $certificate->id,
                    'certificate_number' => $certificate->certificate_number,
                    'approval_status' => $certificate->approval_status ?? 'approved',
                    'issued_at' => $certificate->issued_at,
                    'approved_at' => $certificate->approved_at,
                    'is_valid' => $certificate->revoked_at === null && ($certificate->approval_status ?? 'approved') === 'approved',
                    'student_name' => $user->name,
                    'program_name' => $access->program?->name,
                    'batch_name' => $access->batch?->name,
                    'snapshot' => $certificate->snapshot,
                    'verification_url' => url("/certificates/verify/{$certificate->certificate_number}"),
                ] : null,
            ],
        ]);
    }

    /**
     * GET /api/v1/workspace/my-certificates
     * List all certificates earned by the authenticated student.
     */
    public function myCertificates(Request $request): JsonResponse
    {
        $user = $request->user();

        $certificates = ProgramCertificate::whereHas('programAccess', fn ($q) => $q->where('user_id', $user->id))
            ->with(['programAccess.program', 'programAccess.batch', 'programAccess.installmentTrackers', 'template'])
            ->latest('id')
            ->get()
            ->map(fn ($cert) => $this->certificateSummary($cert));

        return response()->json([
            'success' => true,
            'data' => $certificates,
        ]);
    }

    private function certificateSummary(ProgramCertificate $cert): array
    {
        $eligibility = $cert->programAccess
            ? $this->eligibility->evaluate($cert->programAccess, $cert->template)
            : null;

        return [
                'id' => $cert->id,
                'certificate_number' => $cert->certificate_number,
                'approval_status' => $cert->approval_status ?? 'approved',
                'program_name' => $cert->programAccess?->program?->name ?? $cert->snapshot['program_name'] ?? 'Program',
                'batch_name' => $cert->programAccess?->batch?->name ?? $cert->snapshot['batch_name'] ?? 'Batch',
                'issued_at' => $cert->issued_at,
                'approved_at' => $cert->approved_at,
                'is_valid' => $cert->revoked_at === null
                    && ($cert->approval_status ?? 'approved') === 'approved'
                    && ($eligibility['is_eligible'] ?? false),
                'snapshot' => $cert->snapshot,
                'verification_url' => url("/certificates/verify/{$cert->certificate_number}"),
        ];
    }
}
