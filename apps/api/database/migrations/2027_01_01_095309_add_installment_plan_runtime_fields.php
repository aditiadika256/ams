<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_installments', function (Blueprint $table): void {
            $table->string('amount_mode', 20)->default('fixed');
            $table->decimal('amount_percentage', 7, 4)->nullable();
            $table->unsignedInteger('session_quota_unlock')->default(0);
        });

        Schema::table('enrollment_installment_trackers', function (Blueprint $table): void {
            $table->decimal('amount_due', 12, 2)->nullable();
            $table->unsignedInteger('term_number_snapshot')->nullable();
            $table->string('title_snapshot', 150)->nullable();
        });

        DB::table('enrollment_installment_trackers')
            ->orderBy('id')
            ->chunkById(100, function ($trackers): void {
                $definitions = DB::table('program_installments')
                    ->whereIn('id', $trackers->pluck('program_installment_id'))
                    ->get(['id', 'term_number', 'title', 'amount'])
                    ->keyBy('id');

                foreach ($trackers as $tracker) {
                    $definition = $definitions->get($tracker->program_installment_id);
                    if ($definition === null) {
                        continue;
                    }

                    DB::table('enrollment_installment_trackers')
                        ->where('id', $tracker->id)
                        ->update([
                            'amount_due' => $definition->amount,
                            'term_number_snapshot' => $definition->term_number,
                            'title_snapshot' => $definition->title,
                        ]);
                }
            });

        Schema::create('program_batch_installment_overrides', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_batch_id')->constrained('program_batches')->cascadeOnDelete();
            $table->foreignId('program_installment_id')->constrained('program_installments')->cascadeOnDelete();
            $table->string('amount_mode', 20)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->decimal('amount_percentage', 7, 4)->nullable();
            $table->unsignedInteger('due_days_offset')->nullable();
            $table->unsignedInteger('session_quota_unlock')->nullable();
            $table->timestamps();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unique(['program_batch_id', 'program_installment_id'], 'batch_installment_override_unique');
            $table->index('program_installment_id', 'batch_installment_override_term_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_batch_installment_overrides');
        Schema::table('enrollment_installment_trackers', function (Blueprint $table): void {
            $table->dropColumn(['amount_due', 'term_number_snapshot', 'title_snapshot']);
        });
        Schema::table('program_installments', function (Blueprint $table): void {
            $table->dropColumn(['amount_mode', 'amount_percentage', 'session_quota_unlock']);
        });
    }
};
