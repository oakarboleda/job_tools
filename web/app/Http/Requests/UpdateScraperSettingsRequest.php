<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateScraperSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'remote_only' => ['required', 'boolean'],
            'usa_only' => ['required', 'boolean'],
            'max_post_age_days' => ['required', 'integer', 'min:1', 'max:365'],
            'max_workers' => ['required', 'integer', 'min:1', 'max:64'],
            'search_keywords' => ['required', 'array', 'min:1'],
            'search_keywords.*' => ['string', 'max:120'],
            'title_include_keywords' => ['required', 'array', 'min:1'],
            'title_include_keywords.*' => ['string', 'max:120'],
            'title_exclude_keywords' => ['nullable', 'array'],
            'title_exclude_keywords.*' => ['string', 'max:120'],
            'enabled_sources' => ['nullable', 'array'],
            'enabled_sources.*' => ['string', Rule::in(array_keys(config('scraper.sources', [])))],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'search_keywords' => $this->normalizeList($this->input('search_keywords', [])),
            'title_include_keywords' => $this->normalizeList($this->input('title_include_keywords', [])),
            'title_exclude_keywords' => $this->normalizeList($this->input('title_exclude_keywords', [])),
        ]);
    }

    /**
     * @param  mixed  $raw
     * @return list<string>
     */
    private function normalizeList(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        $normalized = [];
        foreach ($raw as $keyword) {
            if (! is_string($keyword)) {
                continue;
            }
            $trimmed = trim($keyword);
            if ($trimmed !== '') {
                $normalized[] = $trimmed;
            }
        }

        return array_values(array_unique($normalized));
    }
}
