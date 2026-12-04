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
            'enabled_sources' => ['nullable', 'array'],
            'enabled_sources.*' => ['string', Rule::in(array_keys(config('scraper.sources', [])))],
        ];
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
