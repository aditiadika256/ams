<?php

namespace App\Domain\Admin;

use App\Actions\Programs\SyncProgramInstallments;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProgramInstallmentPlanUpdateRequest;
use App\Models\Program;
use Illuminate\Http\JsonResponse;

class ProgramInstallmentController extends Controller
{
    public function update(
        ProgramInstallmentPlanUpdateRequest $request,
        Program $program,
        SyncProgramInstallments $action,
    ): JsonResponse {
        $installments = $action->handle(
            $program,
            $request->validated('installments'),
            $request->user(),
            $request->validated('reason'),
        );

        return $this->successResponse([
            'installments' => $installments->map(fn ($term): array => [
                'id' => $term->id,
                'term_number' => $term->term_number,
                'title' => $term->title,
                'amount_mode' => $term->amount_mode,
                'amount' => $term->amount,
                'amount_percentage' => $term->amount_percentage,
                'due_days_offset' => $term->due_days_offset,
                'session_quota_unlock' => $term->session_quota_unlock,
            ])->values(),
        ], 'Program installment plan saved successfully');
    }
}
