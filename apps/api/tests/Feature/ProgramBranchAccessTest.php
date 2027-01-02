<?php

use App\Models\Branch;
use App\Enums\ComponentHandlerTemplate;
use App\Models\ComponentDefinition;
use App\Models\MediaAsset;
use App\Models\Program;
use App\Models\ProgramBatch;
use App\Models\ProgramComponent;
use App\Models\ProgramComponentContent;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(LazilyRefreshDatabase::class);

it('limits program and media access for branch users to programs with a batch in their branch', function (): void {
    $branchA = Branch::create(['name' => 'Cabang A', 'code' => 'PBA', 'is_active' => true]);
    $branchB = Branch::create(['name' => 'Cabang B', 'code' => 'PBB', 'is_active' => true]);
    $programA = Program::factory()->create();
    $programB = Program::factory()->create();
    $unbatchedProgram = Program::factory()->create();
    ProgramBatch::factory()->for($programA)->create(['branch_id' => $branchA->id]);
    ProgramBatch::factory()->for($programB)->create(['branch_id' => $branchB->id]);
    $definition = ComponentDefinition::query()->create([
        'code' => 'branch_content',
        'name' => 'Branch Content',
        'handler_template' => ComponentHandlerTemplate::Information,
    ]);
    $componentB = ProgramComponent::query()->create([
        'program_id' => $programB->id,
        'component_definition_id' => $definition->id,
    ]);
    ProgramComponentContent::query()->create([
        'program_component_id' => $componentB->id,
        'title' => 'Private branch content',
        'slug' => 'private-branch-content',
    ]);

    $assetA = MediaAsset::query()->create([
        'program_id' => $programA->id,
        'disk' => 'private',
        'object_key' => 'program-a/file.pdf',
        'original_name' => 'file-a.pdf',
        'mime_type' => 'application/pdf',
        'extension' => 'pdf',
        'size_bytes' => 100,
        'checksum_sha256' => str_repeat('a', 64),
    ]);
    $assetB = MediaAsset::query()->create([
        'program_id' => $programB->id,
        'disk' => 'private',
        'object_key' => 'program-b/file.pdf',
        'original_name' => 'file-b.pdf',
        'mime_type' => 'application/pdf',
        'extension' => 'pdf',
        'size_bytes' => 100,
        'checksum_sha256' => str_repeat('b', 64),
    ]);
    $unassignedAsset = MediaAsset::query()->create([
        'program_id' => null,
        'disk' => 'private',
        'object_key' => 'unassigned/file.pdf',
        'original_name' => 'file-unassigned.pdf',
        'mime_type' => 'application/pdf',
        'extension' => 'pdf',
        'size_bytes' => 100,
        'checksum_sha256' => str_repeat('c', 64),
    ]);

    $branchUser = User::factory()->create(['branch_id' => $branchA->id]);
    $branchUser->givePermissionTo(Permission::findOrCreate('program.view', 'web'));
    $branchUser->givePermissionTo(Permission::findOrCreate('program-content.view', 'web'));
    Sanctum::actingAs($branchUser);

    $list = $this->getJson('/api/v1/admin/programs')->assertOk();
    $listedProgramIds = collect($list->json('data.data'))->pluck('id')->all();
    expect($listedProgramIds)->toBe([$programA->id]);

    $this->getJson("/api/v1/admin/programs/{$programB->id}")->assertForbidden();
    $this->getJson("/api/v1/admin/programs/{$unbatchedProgram->id}")->assertForbidden();
    $this->getJson("/api/v1/admin/programs/{$programB->id}/components/{$componentB->id}/contents")
        ->assertForbidden();
    $this->getJson("/api/v1/admin/programs/{$programA->id}/media-assets")
        ->assertOk()
        ->assertJsonPath('data.0.id', $assetA->id);
    $this->getJson("/api/v1/admin/programs/{$programB->id}/media-assets")->assertNotFound();

    $library = $this->getJson('/api/v1/admin/media-library')->assertOk();
    $listedAssetIds = collect($library->json('data'))->pluck('id')->all();
    expect($listedAssetIds)->toBe([$assetA->id])
        ->and($listedAssetIds)->not->toContain($assetB->id, $unassignedAsset->id);
});
