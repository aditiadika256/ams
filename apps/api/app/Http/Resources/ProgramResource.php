<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class ProgramResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'short_description' => $this->short_description,
            'description' => $this->description,
            'thumbnail_url' => $this->thumbnail_url,
            'cover_url' => $this->cover_url,
            'base_price' => $this->base_price,
            'currency' => $this->currency,
            'visibility' => $this->visibility->value,
            'status' => $this->status->value,
            'published_at' => $this->published_at?->toIso8601String(),
            'tags' => $this->whenLoaded('tags', fn () => $this->tags->map(fn ($tag): array => [
                'id' => $tag->id,
                'code' => $tag->code,
                'name' => $tag->name,
            ])->values()),
            'components' => $this->whenLoaded('components', fn () => $this->components->map(fn ($component): array => [
                'code' => $component->definition->code,
                'name' => $component->definition->name,
                'label' => $component->label,
                'sort_order' => $component->sort_order,
            ])->values()),
            'batches' => $this->whenLoaded('batches', fn () => $this->batches->map(fn ($batch): array => [
                'id' => $batch->id,
                'name' => $batch->name,
                'code' => $batch->code,
                'starts_at' => $batch->starts_at?->toIso8601String(),
                'ends_at' => $batch->ends_at?->toIso8601String(),
                'capacity' => $batch->capacity,
                'enrolled_count' => $batch->enrolled_count,
                'mode' => $batch->mode->value,
                'status' => $batch->status->value,
                'price_override' => $batch->price_override,
                'installment_overrides' => $batch->relationLoaded('installmentOverrides')
                    ? $batch->installmentOverrides->map(fn ($override): array => [
                        'program_installment_id' => $override->program_installment_id,
                        'amount_mode' => $override->amount_mode,
                        'amount' => $override->amount,
                        'amount_percentage' => $override->amount_percentage,
                        'due_days_offset' => $override->due_days_offset,
                        'session_quota_unlock' => $override->session_quota_unlock,
                    ])->values()
                    : [],
            ])->values()),
            'installments' => $this->whenLoaded('installments', fn () => $this->installments->map(fn ($term): array => [
                'id' => $term->id,
                'term_number' => $term->term_number,
                'title' => $term->title,
                'amount_mode' => $term->amount_mode,
                'amount' => $term->amount,
                'amount_percentage' => $term->amount_percentage,
                'due_days_offset' => $term->due_days_offset,
                'session_quota_unlock' => $term->session_quota_unlock,
            ])->values()),
        ];
    }

    public function with(Request $request): array
    {
        return [];
    }
}
