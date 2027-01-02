<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->backfillFromCreator('assessment_contexts');
        $this->backfillFromCreator('question_banks');
        $this->backfillFromCreator('exam_packages');

        $this->backfillFromParent('questions', 'bank_id', 'question_banks');
        $this->backfillFromCreator('questions');

        $this->backfill('exam_sessions', function ($rows) {
            $accesses = DB::table('program_accesses')
                ->whereIn('id', $rows->pluck('program_access_id')->filter()->unique())
                ->get(['id', 'program_batch_id'])
                ->keyBy('id');
            $batchBranches = DB::table('program_batches')
                ->whereIn('id', $accesses->pluck('program_batch_id')->filter()->unique())
                ->pluck('branch_id', 'id');
            $packageBranches = DB::table('exam_packages')
                ->whereIn('id', $rows->pluck('package_id')->filter()->unique())
                ->pluck('branch_id', 'id');
            $creatorBranches = DB::table('users')
                ->whereIn('id', $rows->pluck('created_by')->filter()->unique())
                ->pluck('branch_id', 'id');
            $userBranches = DB::table('users')
                ->whereIn('id', $rows->pluck('user_id')->filter()->unique())
                ->pluck('branch_id', 'id');

            return $rows->mapWithKeys(function ($row) use ($accesses, $batchBranches, $packageBranches, $creatorBranches, $userBranches) {
                $batchId = $accesses->get($row->program_access_id)?->program_batch_id;
                $branchId = $batchBranches->get($batchId)
                    ?? $packageBranches->get($row->package_id)
                    ?? $creatorBranches->get($row->created_by)
                    ?? $userBranches->get($row->user_id);

                return [$row->id => $branchId];
            });
        });

        $this->backfill('exam_attempts', function ($rows) {
            $sessionBranches = DB::table('exam_sessions')
                ->whereIn('id', $rows->pluck('session_id')->unique())
                ->pluck('branch_id', 'id');

            return $rows->mapWithKeys(fn ($row) => [$row->id => $sessionBranches->get($row->session_id)]);
        });

        $this->backfill('exam_session_tokens', function ($rows) {
            $sessionBranches = DB::table('exam_sessions')
                ->whereIn('id', $rows->pluck('session_id')->filter()->unique())
                ->pluck('branch_id', 'id');
            $packageBranches = DB::table('exam_packages')
                ->whereIn('id', $rows->pluck('package_id')->filter()->unique())
                ->pluck('branch_id', 'id');
            $creatorBranches = DB::table('users')
                ->whereIn('id', $rows->pluck('created_by')->filter()->unique())
                ->pluck('branch_id', 'id');

            return $rows->mapWithKeys(function ($row) use ($sessionBranches, $packageBranches, $creatorBranches) {
                $branchId = $sessionBranches->get($row->session_id)
                    ?? $packageBranches->get($row->package_id)
                    ?? $creatorBranches->get($row->created_by);

                return [$row->id => $branchId];
            });
        });

        $this->backfill('exam_room_sessions', function ($rows) {
            $batchBranches = DB::table('program_batches')
                ->whereIn('id', $rows->pluck('batch_id')->filter()->unique())
                ->pluck('branch_id', 'id');
            $roomBranches = DB::table('physical_rooms')
                ->whereIn('id', $rows->pluck('physical_room_id')->filter()->unique())
                ->pluck('branch_id', 'id');
            $creatorBranches = DB::table('users')
                ->whereIn('id', $rows->pluck('created_by')->filter()->unique())
                ->pluck('branch_id', 'id');
            $packageBranches = DB::table('exam_packages')
                ->whereIn('id', $rows->pluck('exam_package_id')->unique())
                ->pluck('branch_id', 'id');

            return $rows->mapWithKeys(function ($row) use ($batchBranches, $roomBranches, $creatorBranches, $packageBranches) {
                $branchId = $batchBranches->get($row->batch_id)
                    ?? $roomBranches->get($row->physical_room_id)
                    ?? $creatorBranches->get($row->created_by)
                    ?? $packageBranches->get($row->exam_package_id);

                return [$row->id => $branchId];
            });
        });
    }

    public function down(): void
    {
        // Ownership assignments are intentionally irreversible to preserve later manual corrections.
    }

    private function backfillFromCreator(string $tableName): void
    {
        $this->backfill($tableName, function ($rows) {
            $creatorBranches = DB::table('users')
                ->whereIn('id', $rows->pluck('created_by')->filter()->unique())
                ->pluck('branch_id', 'id');

            return $rows->mapWithKeys(fn ($row) => [$row->id => $creatorBranches->get($row->created_by)]);
        });
    }

    private function backfillFromParent(string $tableName, string $foreignKey, string $parentTable): void
    {
        $this->backfill($tableName, function ($rows) use ($foreignKey, $parentTable) {
            $branches = DB::table($parentTable)
                ->whereIn('id', $rows->pluck($foreignKey)->filter()->unique())
                ->pluck('branch_id', 'id');

            return $rows->mapWithKeys(fn ($row) => [$row->id => $branches->get($row->{$foreignKey})]);
        });
    }

    private function backfill(string $tableName, callable $resolveBranches): void
    {
        DB::table($tableName)
            ->whereNull('branch_id')
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($tableName, $resolveBranches): void {
                $assignments = [];
                foreach ($resolveBranches($rows) as $rowId => $branchId) {
                    if ($branchId !== null) {
                        $assignments[$branchId][] = $rowId;
                    }
                }

                foreach ($assignments as $branchId => $rowIds) {
                    DB::table($tableName)
                        ->whereIn('id', $rowIds)
                        ->whereNull('branch_id')
                        ->update(['branch_id' => $branchId]);
                }
            });
    }
};
