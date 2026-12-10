<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ScraperSetting extends Model
{
    public const DEFAULT_TITLE_INCLUDE_REGEX = '\b(software|full[- ]?stack|back[- ]?end|front[- ]?end|platform|systems|infrastructure|distributed|web|product|staff|principal|founding)\b.*\b(engineer|developer|architect)\b|\b(swe|sde)\b';

    public const DEFAULT_TITLE_EXCLUDE_REGEX = '\b(intern|internship|qa|quality assurance|test engineer|sales engineer|solutions engineer|customer|support|recruiter|manager|director|vp)\b';

    public const DEFAULT_SEARCH_KEYWORDS = [
        'software engineer',
        'full stack engineer',
        'backend engineer',
        'frontend engineer',
        'platform engineer',
    ];

    protected $fillable = [
        'remote_only',
        'usa_only',
        'max_post_age_days',
        'max_workers',
        'title_include_regex',
        'title_exclude_regex',
        'search_keywords',
        'enabled_sources',
    ];

    protected function casts(): array
    {
        return [
            'remote_only' => 'boolean',
            'usa_only' => 'boolean',
            'max_post_age_days' => 'integer',
            'max_workers' => 'integer',
            'search_keywords' => 'array',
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
            'search_keywords' => self::DEFAULT_SEARCH_KEYWORDS,
            'enabled_sources' => $defaultSources,
        ]);
    }

    /**
     * @return list<string>
     */
    public function normalizedKeywords(): array
    {
        $keywords = $this->search_keywords ?? [];
        if (! is_array($keywords) || $keywords === []) {
            return self::DEFAULT_SEARCH_KEYWORDS;
        }

        $normalized = [];
        foreach ($keywords as $keyword) {
            if (! is_string($keyword)) {
                continue;
            }
            $trimmed = trim($keyword);
            if ($trimmed === '') {
                continue;
            }
            $normalized[] = $trimmed;
        }

        return $normalized !== [] ? array_values(array_unique($normalized)) : self::DEFAULT_SEARCH_KEYWORDS;
    }

    public static function maxAgeFromRecency(string $recency): int
    {
        return match ($recency) {
            '24h' => 1,
            '3d' => 3,
            '7d' => 7,
            default => 14,
        };
    }

    public static function recencyFromMaxAge(int $days): string
    {
        return match (true) {
            $days <= 1 => '24h',
            $days <= 3 => '3d',
            $days <= 7 => '7d',
            default => 'all',
        };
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
            'search_keywords' => $this->normalizedKeywords(),
            'enabled_sources' => $this->enabled_sources ?? [],
        ];
    }
}
