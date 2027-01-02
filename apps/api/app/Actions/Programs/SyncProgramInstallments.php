<?php

namespace App\Actions\Programs;

use App\Actions\Audit\RecordDomainAudit;
use App\Models\Program;
use App\Models\ProgramInstallment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class SyncProgramInstallments
{
    public function __construct(private readonly RecordDomainAudit $audit) {}

    public function handle(Program $program, array $installments, User $actor, ?string $reason = null): Collection
    {
        return DB::transaction(function () use ($program, $installments, $actor, $reason): Collection {
            $program = Program::query()->lockForUpdate()->findOrFail($program->id);
            $before = $program->installments()->active()->orderBy('term_number')->get()->toArray();
            $termNumbers = [];

            foreach ($installments as $attributes) {
                $termNumbers[] = $attributes['term_number'];
                $term = ProgramInstallment::query()
                    ->where('program_id', $program->id)
                    ->where('term_number', $attributes['term_number'])
                    ->lockForUpdate()
                    ->first() ?? new ProgramInstallment([
                        'program_id' => $program->id,
                        'term_number' => $attributes['term_number'],
                    ]);

                $term->fill([
                    'title' => $attributes['title'] ?? null,
                    'amount_mode' => $attributes['amount_mode'],
                    'amount' => $attributes['amount_mode'] === 'fixed' ? $attributes['amount'] : '0.00',
                    'amount_percentage' => $attributes['amount_mode'] === 'percentage'
                        ? $attributes['amount_percentage']
                        : null,
                    'due_days_offset' => $attributes['due_days_offset'],
                    'session_quota_unlock' => $attributes['session_quota_unlock'] ?? 0,
                    'row_status' => 1,
                ])->save();
            }

            $program->installments()
                ->active()
                ->when($termNumbers !== [], fn ($query) => $query->whereNotIn('term_number', $termNumbers))
                ->when($termNumbers === [], fn ($query) => $query)
                ->update(['row_status' => 0]);

            $saved = $program->installments()->active()->orderBy('term_number')->get();
            $this->audit->handle(
                $program,
                'program.installments_synced',
                $actor,
                $reason,
                $before,
                $saved->toArray(),
            );

            return $saved;
        });
    }
}
