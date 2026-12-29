<?php

namespace App\Domain\CMS;

use App\Http\Controllers\Controller;
use App\Models\LandingLayoutSetting;
use App\Models\LandingSection;
use App\Models\Page;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicLandingController extends Controller
{
    public function pages(): JsonResponse
    {
        $pages = Page::query()
            ->published()
            ->orderByDesc('updated_at')
            ->get(['id', 'title', 'slug', 'excerpt', 'content_format', 'template', 'show_in_footer', 'meta_title', 'meta_description', 'updated_at']);

        return $this->successResponse($pages, 'Public pages retrieved successfully');
    }

    public function page(string $slug): JsonResponse
    {
        $page = Page::query()
            ->published()
            ->where('slug', $slug)
            ->first();

        if (! $page) {
            return response()->json([
                'success' => false,
                'message' => 'Page not found',
                'data' => null,
            ], 404);
        }

        return $this->successResponse($page, 'Public page retrieved successfully');
    }

    public function landingLayout(Request $request): JsonResponse
    {
        $settings = LandingLayoutSetting::query()->latest()->first();
        $sections = LandingSection::query()
            ->where('is_enabled', true)
            ->orderBy('sort_order')
            ->get();

        $announcement = $settings?->announcement_bar ?? [
            'enabled' => false,
            'text' => '',
            'accent' => 'chart-4',
            'cta' => null,
            'dismissible' => true,
            'starts_at' => '',
            'ends_at' => '',
            'revision_key' => 'rev-default-1',
        ];

        $popups = collect($settings?->popups ?? [])
            ->filter(fn (array $popup): bool => ($popup['enabled'] ?? false) === true)
            ->filter(fn (array $popup): bool => $this->isWithinSchedule(
                $popup['starts_at'] ?? null,
                $popup['ends_at'] ?? null,
            ))
            ->values();

        return $this->successResponse([
            'sections' => $sections->map(fn (LandingSection $section): array => [
                'id' => $section->section_key,
                'type' => $section->type,
                'name' => $section->name,
                'order' => $section->sort_order,
                'column_span' => $section->column_span,
                'enabled' => $section->is_enabled,
                'data' => $section->data ?? [],
            ]),
            'announcement_bar' => $announcement,
            'popups' => $popups,
            'branding' => $settings?->branding ?? [
                'site_name' => 'Arkanin',
                'tagline' => 'Platform Belajar Masa Depan',
                'logo_url' => '/logo/arkanin-logo.png',
                'favicon_url' => '/favicon.ico',
                'show_icon_bg' => true,
            ],
            'footer' => $settings?->footer ?? [
                'show_cta_banner' => true,
                'show_contact' => true,
                'show_social' => true,
                'show_bottom_bar' => true,
            ],
        ], 'Public landing layout retrieved successfully');
    }

    private function isWithinSchedule(?string $startsAt, ?string $endsAt): bool
    {
        $now = now();

        if ($startsAt && $now->lt(\Illuminate\Support\Carbon::parse($startsAt))) {
            return false;
        }

        if ($endsAt && $now->gt(\Illuminate\Support\Carbon::parse($endsAt))) {
            return false;
        }

        return true;
    }
}
