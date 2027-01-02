<?php

use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(RolesSeeder::class);
});

it('does not expose user exports to database viewers without user-management permission', function (): void {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo(Permission::findByName('database-backup.view', 'web'));
    Sanctum::actingAs($viewer);

    $this->get('/api/v1/admin/database/spreadsheets/users/export')->assertForbidden();
});

it('exports only the approved user identity and editable columns', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('manage_users_global', 'web'));
    $user = User::factory()->create(['name' => 'Spreadsheet User', 'email' => 'spreadsheet@example.test']);
    Sanctum::actingAs($operator);

    $response = $this->get('/api/v1/admin/database/spreadsheets/users/export')->assertOk();
    $csv = $response->streamedContent();

    expect($csv)->toContain('id,email,name')
        ->toContain((string) $user->id)
        ->toContain('spreadsheet@example.test')
        ->toContain('Spreadsheet User')
        ->not->toContain('password')
        ->not->toContain('role');
});

it('neutralizes spreadsheet formulas in exported text fields', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('manage_users_global', 'web'));
    User::factory()->create(['name' => '=1+1']);
    Sanctum::actingAs($operator);

    $csv = $this->get('/api/v1/admin/database/spreadsheets/users/export')
        ->assertOk()
        ->streamedContent();

    expect($csv)->toContain(",'=1+1\r\n");
});

it('previews and applies a users CSV update without changing email or credentials', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('manage_users_global', 'web'));
    $user = User::factory()->create([
        'name' => 'Old User Name',
        'email' => 'unchanged@example.test',
        'password' => 'old-password-value',
    ]);
    $user->assignRole('student');
    $storedPassword = $user->password;
    Sanctum::actingAs($operator);
    $contents = "id,email,name\n{$user->id},unchanged@example.test,Updated Name\n";
    $file = UploadedFile::fake()->createWithContent('users.csv', $contents);

    $preview = $this->postJson('/api/v1/admin/database/spreadsheets/users/preview', [
        'file' => $file,
    ])->assertOk()
        ->assertJsonPath('data.error_count', 0)
        ->assertJsonPath('data.preview.0.changed_fields', ['name']);

    $this->postJson('/api/v1/admin/database/spreadsheets/users/apply', [
        'file' => UploadedFile::fake()->createWithContent('users.csv', $contents),
        'file_sha256' => hash('sha256', $contents),
        'preview_token' => $preview->json('data.preview_token'),
        'confirmation' => 'APPLY IMPORT',
    ])->assertOk()->assertJsonPath('data.updated', 1);

    expect($user->fresh()->name)->toBe('Updated Name')
        ->and($user->fresh()->email)->toBe('unchanged@example.test')
        ->and($user->fresh()->getRoleNames()->all())->toBe(['student'])
        ->and($user->fresh()->password)->toBe($storedPassword);
});

it('updates branch contact data by stable id and code without changing branch identity', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('manage_branches', 'web'));
    $branch = Branch::create([
        'name' => 'Old Branch',
        'code' => 'BR-001',
        'address' => 'Old address',
        'phone' => '021000000',
        'email' => 'old-branch@example.test',
        'is_active' => true,
    ]);
    Sanctum::actingAs($operator);
    $contents = "id,code,name,address,phone,email,is_active\n{$branch->id},BR-001,Updated Branch,New address,021111111,new@example.test,1\n";
    $file = UploadedFile::fake()->createWithContent('branches.csv', $contents);

    $preview = $this->postJson('/api/v1/admin/database/spreadsheets/branches/preview', [
        'file' => $file,
    ])->assertOk()
        ->assertJsonPath('data.error_count', 0);

    $this->postJson('/api/v1/admin/database/spreadsheets/branches/apply', [
        'file' => UploadedFile::fake()->createWithContent('branches.csv', $contents),
        'file_sha256' => hash('sha256', $contents),
        'preview_token' => $preview->json('data.preview_token'),
        'confirmation' => 'APPLY IMPORT',
    ])->assertOk()->assertJsonPath('data.updated', 1);

    expect($branch->fresh()->name)->toBe('Updated Branch')
        ->and($branch->fresh()->code)->toBe('BR-001')
        ->and($branch->fresh()->address)->toBe('New address');
});

it('rejects spreadsheet columns outside the user import allowlist', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('manage_users_global', 'web'));
    Sanctum::actingAs($operator);

    $this->postJson('/api/v1/admin/database/spreadsheets/users/preview', [
        'file' => UploadedFile::fake()->createWithContent(
            'users.csv',
            "id,email,name,password,role\n1,person@example.test,Person,plaintext,superadmin\n",
        ),
    ])->assertUnprocessable();
});

it('rejects a spreadsheet changed after preview without applying any row', function (): void {
    $operator = User::factory()->create();
    $operator->givePermissionTo(Permission::findByName('manage_users_global', 'web'));
    $user = User::factory()->create([
        'name' => 'Before',
        'email' => 'stable@example.test',
    ]);
    Sanctum::actingAs($operator);
    $previewContents = "id,email,name\n{$user->id},stable@example.test,After\n";
    $preview = $this->postJson('/api/v1/admin/database/spreadsheets/users/preview', [
        'file' => UploadedFile::fake()->createWithContent('users.csv', $previewContents),
    ])->assertOk();
    $changedContents = "id,email,name\n{$user->id},stable@example.test,Different\n";

    $this->postJson('/api/v1/admin/database/spreadsheets/users/apply', [
        'file' => UploadedFile::fake()->createWithContent('users.csv', $changedContents),
        'file_sha256' => hash('sha256', $previewContents),
        'preview_token' => $preview->json('data.preview_token'),
        'confirmation' => 'APPLY IMPORT',
    ])->assertStatus(409);

    expect($user->fresh()->name)->toBe('Before');
});
