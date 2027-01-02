<?php

namespace App\Domain\Certificate;

use App\Http\Controllers\Controller;
use App\Models\CertificateTemplate;
use App\Models\ExamAttempt;
use App\Models\ProgramAccess;
use App\Models\ProgramCertificate;
use App\Models\ProgramSession;
use App\Models\SessionAttendance;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CertificateController extends Controller
{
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
        $installmentsFullyPaid = $certificate->programAccess?->installmentsFullyPaid() ?? false;
        $isValid = $certificate->revoked_at === null && $approvalStatus === 'approved' && $installmentsFullyPaid;
        $statusLabel = $certificate->revoked_at !== null
            ? 'REVOKED'
            : (! $installmentsFullyPaid
                ? 'PAYMENT_INCOMPLETE'
                : ($approvalStatus === 'approved' ? 'VALID' : 'PENDING_APPROVAL'));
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

        $minCbt = $template ? (float) $template->min_cbt_score : 60.0;
        $minAttendance = $template ? (float) $template->min_attendance_percentage : 80.0;

        // 1. Evaluate CBT Score Requirement
        $latestAttempt = ExamAttempt::whereHas('session', fn ($q) => $q->where('program_access_id', $access->id))
            ->orderByDesc('score_total')
            ->first();

        $cbtScore = $latestAttempt ? (float) $latestAttempt->score_total : 0.0;
        $cbtPassed = $cbtScore >= $minCbt;

        // 2. Evaluate Attendance Requirement
        $totalSessions = 0;
        $presentSessions = 0;

        if ($access->program_batch_id) {
            $totalSessions = ProgramSession::where('program_batch_id', $access->program_batch_id)->count();
            $presentSessions = SessionAttendance::where('program_access_id', $access->id)
                ->where('status', 'present')
                ->count();
        }

        $attendanceRate = $totalSessions > 0 ? round(($presentSessions / $totalSessions) * 100, 1) : 100.0;
        $attendancePassed = $attendanceRate >= $minAttendance;

        $installmentsFullyPaid = $access->installmentsFullyPaid();
        $isEligible = $cbtPassed && $attendancePassed && $installmentsFullyPaid;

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
            ->with(['programAccess.program', 'programAccess.batch'])
            ->latest('id')
            ->get()
            ->map(fn ($cert) => [
                'id' => $cert->id,
                'certificate_number' => $cert->certificate_number,
                'approval_status' => $cert->approval_status ?? 'approved',
                'program_name' => $cert->programAccess?->program?->name ?? $cert->snapshot['program_name'] ?? 'Program',
                'batch_name' => $cert->programAccess?->batch?->name ?? $cert->snapshot['batch_name'] ?? 'Batch',
                'issued_at' => $cert->issued_at,
                'approved_at' => $cert->approved_at,
                'is_valid' => $cert->revoked_at === null && ($cert->approval_status ?? 'approved') === 'approved',
                'snapshot' => $cert->snapshot,
                'verification_url' => url("/certificates/verify/{$cert->certificate_number}"),
            ]);

        return response()->json([
            'success' => true,
            'data' => $certificates,
        ]);
    }
}
