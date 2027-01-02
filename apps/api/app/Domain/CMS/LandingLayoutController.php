<?php

namespace App\Domain\CMS;

use App\Http\Controllers\Controller;
use App\Http\Requests\CMS\UpdateLandingLayoutRequest;
use App\Http\Resources\ProgramResource;
use App\Models\LandingLayoutSetting;
use App\Models\LandingSection;
use App\Models\Page;
use App\Models\Program;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LandingLayoutController extends Controller
{
    public function show(): JsonResponse
    {
        $settings = LandingLayoutSetting::query()->latest()->first();

        return $this->successResponse([
            'sections' => LandingSection::query()->orderBy('sort_order')->get()->map(fn (LandingSection $section): array => [
                'id' => $section->section_key,
                'type' => $section->type,
                'name' => $section->name,
                'enabled' => $section->is_enabled,
                'order' => $section->sort_order,
                'column_span' => $section->column_span,
                'data' => $section->data ?? [],
            ]),
            'announcement_bar' => $settings?->announcement_bar,
            'popups' => $settings?->popups ?? [],
            'branding' => $settings?->branding,
            'footer' => $settings?->footer,
            'available_pages' => Page::query()->published()
                ->orderBy('title')
                ->get(['id', 'title', 'slug', 'status']),
            'available_programs' => ProgramResource::collection(
                Program::query()
                    ->visibleInCatalog()
                    ->with(['tags' => fn ($query) => $query->active()->orderBy('sort_order')])
                    ->orderBy('name')
                    ->get()
            )->resolve(),
            'reserved_routes' => [
                ['label' => 'Beranda', 'url' => '/'],
                ['label' => 'Autentikasi', 'url' => '/auth'],
                ['label' => 'Program', 'url' => '/programs'],
                ['label' => 'Workspace', 'url' => '/workspace'],
                ['label' => 'Store', 'url' => '/store'],
                ['label' => 'Ujian', 'url' => '/exams'],
                ['label' => 'Admin', 'url' => '/admin'],
            ],
            'updated_at' => $settings?->updated_at,
            'updated_by' => $settings?->updated_by,
        ], 'Landing layout retrieved successfully');
    }

    public function update(UpdateLandingLayoutRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $layout = DB::transaction(function () use ($validated, $request): array {
            $settings = LandingLayoutSetting::query()->latest()->firstOrNew();
            $announcement = $validated['announcement_bar'] ?? $settings->announcement_bar ?? [];

            if (($settings->announcement_bar['revision_key'] ?? null) !== ($announcement['revision_key'] ?? null)
                || (($settings->announcement_bar['text'] ?? null) !== ($announcement['text'] ?? null))) {
                $announcement['revision_key'] = 'rev-'.substr(hash('sha256', json_encode($announcement)), 0, 12);
            }

            $settings->fill([
                'announcement_bar' => $announcement,
                'popups' => $validated['popups'] ?? $settings->popups ?? [],
                'branding' => $validated['branding'] ?? $settings->branding ?? [],
                'footer' => $validated['footer'] ?? $settings->footer ?? [],
                'updated_by' => $request->user()?->id,
            ]);
            $settings->save();

            LandingSection::query()->delete();

            $sections = collect($validated['sections'])->values()->map(function (array $section, int $index) use ($request): LandingSection {
                return LandingSection::query()->create([
                    'section_key' => $section['id'],
                    'type' => $section['type'],
                    'name' => $section['name'],
                    'column_span' => $section['column_span'] ?? 'full',
                    'sort_order' => $section['order'] ?? $index,
                    'is_enabled' => $section['enabled'] ?? true,
                    'data' => $section['data'] ?? [],
                    'updated_by' => $request->user()?->id,
                ]);
            });

            return [
                'sections' => $sections->map(fn (LandingSection $section): array => [
                    'id' => $section->section_key,
                    'type' => $section->type,
                    'name' => $section->name,
                    'enabled' => $section->is_enabled,
                    'order' => $section->sort_order,
                    'column_span' => $section->column_span,
                    'data' => $section->data ?? [],
                ]),
                'announcement_bar' => $settings->announcement_bar,
                'popups' => $settings->popups ?? [],
                'branding' => $settings->branding,
                'footer' => $settings->footer,
                'updated_at' => $settings->updated_at,
                'updated_by' => $settings->updated_by,
            ];
        });

        return $this->successResponse($layout, 'Landing layout updated successfully');
    }

    public function reset(Request $request): JsonResponse
    {
        DB::transaction(function (): void {
            LandingSection::query()->delete();
            LandingLayoutSetting::query()->delete();
        });

        return $this->successResponse([
            'sections' => [],
            'announcement_bar' => null,
            'popups' => [],
            'branding' => null,
            'footer' => null,
        ], 'Landing layout reset successfully');
    }
}
