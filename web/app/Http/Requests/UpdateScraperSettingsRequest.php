<?php

namespace App\Http\Requests;

use App\Models\ScraperSetting;
use App\Support\UsStates;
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
        $locationOptions = array_merge(['', 'US'], UsStates::codes());

        return [
            'location_code' => ['nullable', 'string', Rule::in($locationOptions)],
            'work_arrangements' => ['required', 'array', 'min:1'],
            'work_arrangements.*' => ['string', Rule::in(ScraperSetting::WORK_ARRANGEMENTS)],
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
        $location = $this->input('location_code');
        $rawArrangements = $this->input('work_arrangements', []);
        $arrangements = is_array($rawArrangements)
            ? array_values(array_filter(
                array_map(static fn ($value) => is_string($value) ? trim($value) : '', $rawArrangements),
                static fn (string $value) => $value !== '',
            ))
            : [];

        $this->merge([
            'location_code' => is_string($location) ? strtoupper(trim($location)) : '',
            'work_arrangements' => $arrangements,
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
