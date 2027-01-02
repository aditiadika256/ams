<?php

namespace App\Actions\Programs;

use App\Actions\Audit\RecordDomainAudit;
use App\Enums\BatchStatus;
use App\Models\Program;
use App\Models\ProgramBatch;
use App\Models\ProgramInstallment;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SaveProgramBatch
{
    public function __construct(private readonly RecordDomainAudit $audit) {}

    public function handle(
        Program $program,
        array $data,
        User $actor,
        ?ProgramBatch $batch = null,
    ): ProgramBatch {
        return DB::transaction(function () use ($program, $data, $actor, $batch): ProgramBatch {
            $program = Program::query()->lockForUpdate()->findOrFail($program->id);
            $batch = $batch === null
                ? new ProgramBatch(['program_id' => $program->id, 'status' => BatchStatus::Draft])
                : ProgramBatch::query()->lockForUpdate()->findOrFail($batch->id);
            $before = $batch->exists ? $batch->getAttributes() : [];
            $reason = $data['reason'] ?? null;
            $syncOverrides = array_key_exists('installment_overrides', $data);
            $overrides = $data['installment_overrides'] ?? [];

            $batch->fill(Arr::except($data, ['reason', 'installment_overrides']));
            $batch->save();

            if ($syncOverrides) {
                $termIds = [];
                foreach ($overrides as $override) {
                    $term = ProgramInstallment::query()
                        ->where('program_id', $program->id)
                        ->findOrFail($override['program_installment_id']);
                    $termIds[] = $term->id;
                    $attributes = Arr::only($override, [
                        'amount_mode',
                        'amount',
                        'amount_percentage',
                        'due_days_offset',
                        'session_quota_unlock',
                    ]);
                    if (($attributes['amount_mode'] ?? null) === 'fixed') {
                        $attributes['amount_percentage'] = null;
                    } elseif (($attributes['amount_mode'] ?? null) === 'percentage') {
                        $attributes['amount'] = null;
                    }

                    $batch->installmentOverrides()->updateOrCreate(
                        ['program_installment_id' => $term->id],
                        $attributes,
                    );
                }

                $overridesQuery = $batch->installmentOverrides();
                if ($termIds !== []) {
                    $overridesQuery->whereNotIn('program_installment_id', $termIds);
                }
                $overridesQuery->delete();
            }

            $this->audit->handle(
                $batch,
                $before === [] ? 'batch.created' : 'batch.updated',
                $actor,
                $reason,
                $before,
                $batch->getAttributes(),
            );

            return $batch->load('installmentOverrides');
        });
    }
}
