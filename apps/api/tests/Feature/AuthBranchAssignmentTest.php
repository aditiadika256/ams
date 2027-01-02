<?php

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('does not allow users to change their own branch through profile updates', function (): void {
    $branchA = Branch::create(['name' => 'Cabang Profil A', 'code' => 'CPA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang Profil B', 'code' => 'CPB', 'is_active' => true]);
    $user = User::factory()->create(['branch_id' => $branchA->id]);
    Sanctum::actingAs($user);

    $this->putJson('/api/v1/auth/profile', [
        'branch_id' => $branchB->id,
    ])->assertUnprocessable();

    expect($user->fresh()->branch_id)->toBe($branchA->id);
});
