<?php

namespace App\Http\Requests;

use Closure;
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
            'title_include_regex' => ['required', 'string', $this->validRegex('The title include pattern is not a valid regular expression.')],
            'title_exclude_regex' => ['required', 'string', $this->validRegex('The title exclude pattern is not a valid regular expression.')],
            'search_keywords' => ['required', 'array', 'min:1'],
            'search_keywords.*' => ['string', 'max:120'],
            'enabled_sources' => ['nullable', 'array'],
            'enabled_sources.*' => ['string', Rule::in(array_keys(config('scraper.sources', [])))],
        ];
    }

    protected function prepareForValidation(): void
    {
        $keywords = $this->input('search_keywords', []);
        if (! is_array($keywords)) {
            $keywords = [];
        }

        $normalized = [];
        foreach ($keywords as $keyword) {
            if (! is_string($keyword)) {
                continue;
            }
            $trimmed = trim($keyword);
            if ($trimmed !== '') {
                $normalized[] = $trimmed;
            }
        }

        $this->merge(['search_keywords' => array_values(array_unique($normalized))]);
    }

    private function validRegex(string $message): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($message) {
            if (@preg_match('/'.str_replace('/', '\/', (string) $value).'/i', '') === false) {
                $fail($message);
            }
        };
    }
}
