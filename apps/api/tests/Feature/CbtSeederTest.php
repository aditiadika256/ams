<?php

use App\Enums\QuestionType;
use App\Models\ExamPackage;
use App\Models\ExamSection;
use App\Models\Question;
use Database\Seeders\CbtSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('cbt seeder creates questions with a valid standardized question type', function (): void {
    $this->seed(CbtSeeder::class);

    expect(Question::query()->count())->toBe(5)
        ->and(Question::query()->where('type', QuestionType::SingleChoice)->count())->toBe(5)
        ->and(ExamPackage::query()->count())->toBe(1)
        ->and(ExamSection::query()->count())->toBe(1);
});
