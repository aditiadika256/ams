<?php

use App\Models\Question;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('hides answer_key from default question serialization', function (): void {
    $question = new Question([
        'stem' => '1 + 1',
        'answer_key' => ['correct' => '2'],
    ]);

    expect($question->toArray())->not()->toHaveKey('answer_key');
});
