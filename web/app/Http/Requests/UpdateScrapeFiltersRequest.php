<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateScrapeFiltersRequest extends FormRequest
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
            'keywords' => ['required', 'array', 'min:1'],
            'keywords.*' => ['string', 'max:120'],
            'work_arrangement' => ['nullable', 'string', Rule::in(['', 'remote', 'hybrid', 'onsite'])],
            'recency' => ['required', 'string', Rule::in(['all', '24h', '3d', '7d'])],
            'enabled_sources' => ['nullable', 'array'],
            'enabled_sources.*' => ['string', Rule::in(array_keys(config('scraper.sources', [])))],
        ];
    }

    protected function prepareForValidation(): void
    {
        $keywords = $this->input('keywords', []);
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

        $this->merge([
            'keywords' => array_values(array_unique($normalized)),
            'work_arrangement' => (string) ($this->input('work_arrangement') ?? ''),
        ]);
    }
}
