<?php

namespace App\Domain\Certificate;

use App\Models\CertificateTemplate;
use App\Models\ExamAttempt;
use App\Models\ProgramAccess;
use App\Models\ProgramSession;
use App\Models\SessionAttendance;

class CertificateEligibilityService
{
    public function evaluate(ProgramAccess $access, ?CertificateTemplate $template = null): array
    {
        $access->loadMissing(['program', 'batch', 'installmentTrackers']);

        $minCbt = $template ? (float) $template->min_cbt_score : 60.0;
        $minAttendance = $template ? (float) $template->min_attendance_percentage : 80.0;

        $latestAttempt = ExamAttempt::query()
            ->whereHas('session', fn ($query) => $query->where('program_access_id', $access->id))
            ->orderByDesc('score_total')
            ->first();

        $cbtScore = $latestAttempt ? (float) $latestAttempt->score_total : 0.0;
        $cbtPassed = $cbtScore >= $minCbt;

        $totalSessions = $access->program_batch_id
            ? ProgramSession::query()->where('program_batch_id', $access->program_batch_id)->count()
            : 0;
        $presentSessions = $access->program_batch_id
            ? SessionAttendance::query()
                ->where('program_access_id', $access->id)
                ->where('status', 'present')
                ->count()
            : 0;

        $attendanceRate = $totalSessions > 0
            ? round(($presentSessions / $totalSessions) * 100, 1)
            : 100.0;
        $attendancePassed = $attendanceRate >= $minAttendance;
        $installmentsFullyPaid = $access->installmentsFullyPaid();
        $isEligible = $cbtPassed && $attendancePassed && $installmentsFullyPaid;

        return [
            'is_eligible' => $isEligible,
            'cbt_score' => $cbtScore,
            'cbt_passing_grade' => $minCbt,
            'cbt_passed' => $cbtPassed,
            'attendance_rate' => $attendanceRate,
            'attendance_min_required' => $minAttendance,
            'attendance_passed' => $attendancePassed,
            'installments_fully_paid' => $installmentsFullyPaid,
            'total_sessions' => $totalSessions,
            'present_sessions' => $presentSessions,
        ];
    }
}
