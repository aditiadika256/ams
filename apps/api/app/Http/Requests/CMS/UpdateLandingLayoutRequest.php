<?php

namespace App\Http\Requests\CMS;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateLandingLayoutRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [
            'sections' => ['required', 'array', 'max:40'],
            'sections.*' => ['required', 'array'],
            'sections.*.id' => ['required', 'string', 'max:80', 'distinct'],
            'sections.*.type' => ['required', 'string', Rule::in([
                'hero',
                'features',
                'featured_programs',
                'exam_cta',
                'benefits',
                'content_showcase',
                'custom_code',
                'banner',
                'content_columns',
            ])],
            'sections.*.name' => ['required', 'string', 'max:120'],
            'sections.*.enabled' => ['sometimes', 'boolean'],
            'sections.*.order' => ['sometimes', 'integer', 'min:0'],
            'sections.*.column_span' => ['sometimes', Rule::in(['full', 'half', 'third'])],
            'sections.*.data' => ['sometimes', 'array'],
            'sections.*.data.badge_text' => ['sometimes', 'nullable', 'string', 'max:120'],
            'sections.*.data.headline' => ['sometimes', 'nullable', 'string', 'max:200'],
            'sections.*.data.highlight_word' => ['sometimes', 'nullable', 'string', 'max:80'],
            'sections.*.data.subheadline' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'sections.*.data.social_proof_text' => ['sometimes', 'nullable', 'string', 'max:160'],
            'sections.*.data.title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'sections.*.data.subtitle' => ['sometimes', 'nullable', 'string', 'max:500'],
            'sections.*.data.description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'sections.*.data.image_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'sections.*.data.limit' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'sections.*.data.selection_mode' => ['sometimes', Rule::in(['latest', 'filtered', 'manual'])],
            'sections.*.data.source_mode' => ['sometimes', Rule::in(['latest', 'manual'])],
            'sections.*.data.sort_by' => ['sometimes', Rule::in(['newest', 'popular'])],
            'sections.*.data.display_style' => ['sometimes', Rule::in(['cards', 'list'])],
            'sections.*.data.program_ids' => ['sometimes', 'array', 'max:10'],
            'sections.*.data.program_ids.*' => ['integer', 'distinct', Rule::exists('programs', 'id')],
            'sections.*.data.tag_ids' => ['sometimes', 'array', 'max:20'],
            'sections.*.data.tag_ids.*' => ['integer', 'distinct', Rule::exists('tags', 'id')],
            'sections.*.data.page_ids' => ['sometimes', 'array', 'max:12'],
            'sections.*.data.page_ids.*' => ['integer', 'distinct', Rule::exists('pages', 'id')],
            'sections.*.data.template' => ['sometimes', Rule::in([
                'centered',
                'split',
                'immersive',
                'square',
                'landscape',
                'full_width',
            ])],
            'sections.*.data.motion' => ['sometimes', Rule::in(['fade_up', 'slide_in', 'none'])],
            'sections.*.data.height_mode' => ['sometimes', Rule::in(['auto', 'fixed'])],
            'sections.*.data.min_height' => ['sometimes', 'integer', 'min:80', 'max:1200'],
            'sections.*.data.columns' => ['sometimes', 'array', 'min:1', 'max:2'],
            'sections.*.data.columns.*' => ['required', 'array:title,content,image_url'],
            'sections.*.data.columns.*.title' => ['sometimes', 'nullable', 'string', 'max:160'],
            'sections.*.data.columns.*.content' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'sections.*.data.columns.*.image_url' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'sections.*.data.html' => ['sometimes', 'nullable', 'string', 'max:30000'],
            'sections.*.data.css' => ['sometimes', 'nullable', 'string', 'max:30000'],
            'sections.*.data.js' => ['sometimes', 'nullable', 'string', 'max:30000'],
            'announcement_bar' => ['sometimes', 'nullable', 'array'],
            'popups' => ['sometimes', 'array', 'max:10'],
            'branding' => ['sometimes', 'nullable', 'array'],
            'footer' => ['sometimes', 'nullable', 'array'],
        ];

        foreach (['primary_cta', 'secondary_cta', 'secondary_cta_auth', 'cta'] as $field) {
            $rules = array_merge($rules, $this->linkRules("sections.*.data.{$field}"));
        }

        $sections = $this->input('sections', []);
        foreach (is_array($sections) ? $sections : [] as $index => $section) {
            if (! is_array($section)) {
                continue;
            }

            $dataPath = "sections.{$index}.data";

            if (($section['type'] ?? null) === 'features') {
                $itemsPath = "{$dataPath}.items";
                $rules[$itemsPath] = ['sometimes', 'array', 'max:12'];
                $rules["{$itemsPath}.*"] = ['required', 'array:id,icon,title,desc,accent,link'];
                $rules["{$itemsPath}.*.id"] = ['sometimes', 'string', 'max:80'];
                $rules["{$itemsPath}.*.icon"] = ['sometimes', 'nullable', 'string', Rule::in(['BookOpen', 'Users', 'Trophy', 'Sparkles'])];
                $rules["{$itemsPath}.*.title"] = ['sometimes', 'nullable', 'string', 'max:120'];
                $rules["{$itemsPath}.*.desc"] = ['sometimes', 'nullable', 'string', 'max:500'];
                $rules["{$itemsPath}.*.accent"] = ['sometimes', 'nullable', Rule::in(['chart-2', 'chart-3', 'chart-4'])];
                $rules = array_merge($rules, $this->linkRules("{$itemsPath}.*.link"));
            }

            if (($section['type'] ?? null) === 'benefits') {
                $itemsPath = "{$dataPath}.items";
                $statsPath = "{$dataPath}.stats";
                $rules[$itemsPath] = ['sometimes', 'array', 'max:20'];
                $rules["{$itemsPath}.*"] = ['nullable', 'string', 'max:300'];
                $rules[$statsPath] = ['sometimes', 'array', 'max:4'];
                $rules["{$statsPath}.*"] = ['required', 'array:id,icon,value,label'];
                $rules["{$statsPath}.*.id"] = ['sometimes', 'string', 'max:80'];
                $rules["{$statsPath}.*.icon"] = ['sometimes', 'nullable', 'string', 'max:80'];
                $rules["{$statsPath}.*.value"] = ['sometimes', 'nullable', 'string', 'max:80'];
                $rules["{$statsPath}.*.label"] = ['sometimes', 'nullable', 'string', 'max:120'];
            }
        }

        return $rules;
    }

    private function linkRules(string $path): array
    {
        return [
            $path => ['sometimes', 'nullable', 'array:label,source_type,page_id,url,page_title,page_status'],
            "{$path}.label" => ['sometimes', 'nullable', 'string', 'max:120'],
            "{$path}.source_type" => ['sometimes', 'nullable', Rule::in(['content_page', 'route', 'external'])],
            "{$path}.page_id" => ['sometimes', 'nullable', 'integer', Rule::exists('pages', 'id')],
            "{$path}.url" => ['sometimes', 'nullable', 'string', 'max:2048'],
            "{$path}.page_title" => ['sometimes', 'nullable', 'string', 'max:160'],
            "{$path}.page_status" => ['sometimes', 'nullable', 'string', 'max:40'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $sections = $this->input('sections', []);
                if (! is_array($sections)) {
                    return;
                }

                foreach ($sections as $index => $section) {
                    if (! is_array($section)) {
                        continue;
                    }

                    $data = is_array($section['data'] ?? null) ? $section['data'] : [];

                    if (($section['type'] ?? null) === 'featured_programs') {
                        $limit = (int) ($data['limit'] ?? 4);

                        if ($limit < 4 || $limit > 10) {
                            $validator->errors()->add(
                                "sections.{$index}.data.limit",
                                'Program gallery must display between 4 and 10 programs.'
                            );
                        }

                        $programIds = $data['program_ids'] ?? [];
                        if (($data['selection_mode'] ?? null) === 'manual'
                            && is_array($programIds)
                            && count($programIds) < 4) {
                            $validator->errors()->add(
                                "sections.{$index}.data.program_ids",
                                'Manual program galleries must select at least 4 programs.'
                            );
                        }
                    }

                    if (($section['type'] ?? null) === 'hero'
                        && ! in_array($data['template'] ?? 'centered', ['centered', 'split', 'immersive'], true)) {
                        $validator->errors()->add(
                            "sections.{$index}.data.template",
                            'The selected hero template is invalid.'
                        );
                    }

                    if (($section['type'] ?? null) === 'banner'
                        && ! in_array($data['template'] ?? 'full_width', ['square', 'landscape', 'full_width'], true)) {
                        $validator->errors()->add(
                            "sections.{$index}.data.template",
                            'The selected banner template is invalid.'
                        );
                    }
                }
            },
        ];
    }
}
