<?php

namespace App\Domain\CMS;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProgramResource;
use App\Models\LandingLayoutSetting;
use App\Models\LandingSection;
use App\Models\Page;
use App\Models\Program;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
                'data' => $this->resolveSectionData($section),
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

    private function resolveSectionData(LandingSection $section): array
    {
        $data = $section->data ?? [];

        return match ($section->type) {
            'content_showcase' => [...$data, 'pages' => $this->contentPages($data)],
            'featured_programs' => [...$data, 'programs' => $this->featuredPrograms($data)],
            default => $data,
        };
    }

    private function contentPages(array $data): array
    {
        $limit = min(12, max(1, (int) ($data['limit'] ?? 6)));
        $query = Page::query()
            ->published()
            ->select(['id', 'title', 'slug', 'excerpt', 'created_at', 'updated_at']);

        if (($data['source_mode'] ?? 'latest') === 'manual') {
            $ids = collect($data['page_ids'] ?? [])
                ->map(fn ($id): int => (int) $id)
                ->filter(fn (int $id): bool => $id > 0)
                ->unique()
                ->take($limit)
                ->values();

            $pages = $query->whereIn('id', $ids)->get()->keyBy('id');

            return $ids->map(fn (int $id) => $pages->get($id))
                ->filter()
                ->values()
                ->toArray();
        }

        return $query->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->toArray();
    }

    private function featuredPrograms(array $data): array
    {
        $limit = min(10, max(4, (int) ($data['limit'] ?? 4)));
        $query = Program::query()
            ->visibleInCatalog()
            ->with(['tags' => fn (BelongsToMany $tags) => $tags
                ->active()
                ->select(['tags.id', 'tags.code', 'tags.name'])
                ->orderBy('sort_order')
                ->orderBy('id')]);
        $selectionMode = $data['selection_mode'] ?? 'latest';

        if ($selectionMode === 'manual') {
            $ids = collect($data['program_ids'] ?? [])
                ->map(fn ($id): int => (int) $id)
                ->filter(fn (int $id): bool => $id > 0)
                ->unique()
                ->take($limit)
                ->values();

            $programs = $query->whereIn('id', $ids)
                ->get(['id', 'name', 'slug', 'short_description', 'description', 'thumbnail_url', 'cover_url', 'base_price', 'currency', 'visibility', 'status', 'published_at'])
                ->keyBy('id');

            return ProgramResource::collection(
                $ids->map(fn (int $id) => $programs->get($id))->filter()->values()
            )->resolve();
        }

        if ($selectionMode === 'filtered' && ! empty($data['tag_ids'])) {
            $tagIds = collect($data['tag_ids'])
                ->map(fn ($id): int => (int) $id)
                ->filter(fn (int $id): bool => $id > 0)
                ->unique()
                ->all();

            $query->whereHas('tags', fn (Builder $tags) => $tags->active()->whereIn('tags.id', $tagIds));
        }

        if (($data['sort_by'] ?? 'newest') === 'popular') {
            $query->withCount([
                'orderItems as paid_order_items_count' => fn (Builder $items) => $items->whereHas(
                    'order',
                    fn (Builder $orders) => $orders->withoutGlobalScopes()->where('orders.status', 'paid')
                ),
            ])->orderByDesc('paid_order_items_count');
        }

        $programs = $query
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['id', 'name', 'slug', 'short_description', 'description', 'thumbnail_url', 'cover_url', 'base_price', 'currency', 'visibility', 'status', 'published_at']);

        return ProgramResource::collection($programs)->resolve();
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
