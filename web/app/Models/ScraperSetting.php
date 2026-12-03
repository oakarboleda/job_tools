<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScraperSetting extends Model
{
    public const DEFAULT_TITLE_INCLUDE_REGEX = '\b(software|full[- ]?stack|back[- ]?end|front[- ]?end|platform|systems|infrastructure|distributed|web|product|staff|principal|founding)\b.*\b(engineer|developer|architect)\b|\b(swe|sde)\b';

    public const DEFAULT_TITLE_EXCLUDE_REGEX = '\b(intern|internship|qa|quality assurance|test engineer|sales engineer|solutions engineer|customer|support|recruiter|manager|director|vp)\b';

    protected $fillable = [
        'remote_only',
        'usa_only',
        'max_post_age_days',
        'max_workers',
        'title_include_regex',
        'title_exclude_regex',
        'enabled_sources',
    ];

    protected function casts(): array
    {
        return [
            'remote_only' => 'boolean',
            'usa_only' => 'boolean',
            'max_post_age_days' => 'integer',
            'max_workers' => 'integer',
            'enabled_sources' => 'array',
        ];
    }

    public static function current(): self
    {
        $existing = self::query()->first();
        if ($existing) {
            return $existing;
        }

        $defaultSources = array_keys(array_filter(
            config('scraper.sources', []),
            fn (array $meta) => ! ($meta['requires_auth'] ?? false)
        ));

        return self::create([
            'remote_only' => true,
            'usa_only' => true,
            'max_post_age_days' => 3,
            'max_workers' => 20,
            'title_include_regex' => self::DEFAULT_TITLE_INCLUDE_REGEX,
            'title_exclude_regex' => self::DEFAULT_TITLE_EXCLUDE_REGEX,
            'enabled_sources' => $defaultSources,
        ]);
    }

    public function toPythonConfig(): array
    {
        return [
            'remote_only' => (bool) $this->remote_only,
            'usa_only' => (bool) $this->usa_only,
            'max_post_age_days' => (int) $this->max_post_age_days,
            'max_workers' => (int) $this->max_workers,
            'title_include_regex' => $this->title_include_regex ?: self::DEFAULT_TITLE_INCLUDE_REGEX,
            'title_exclude_regex' => $this->title_exclude_regex ?: self::DEFAULT_TITLE_EXCLUDE_REGEX,
            'enabled_sources' => $this->enabled_sources ?? [],
        ];
    }
}
