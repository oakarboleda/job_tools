<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    public const DEFAULT_TITLE_INCLUDE_KEYWORDS = [
        'software engineer',
        'full stack engineer',
        'backend engineer',
        'frontend engineer',
        'platform engineer',
        'swe',
        'sde',
    ];

    public const DEFAULT_TITLE_EXCLUDE_KEYWORDS = [
        'intern',
        'internship',
        'qa',
        'quality assurance',
        'test engineer',
        'sales engineer',
        'solutions engineer',
        'customer',
        'support',
        'recruiter',
        'manager',
        'director',
        'vp',
    ];

    protected $fillable = [
        'user_id',
        'remote_only',
        'usa_only',
        'max_post_age_days',
        'max_workers',
        'title_include_regex',
        'title_exclude_regex',
        'search_keywords',
        'title_include_keywords',
        'title_exclude_keywords',
        'enabled_sources',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'remote_only' => 'boolean',
            'usa_only' => 'boolean',
            'max_post_age_days' => 'integer',
            'max_workers' => 'integer',
            'search_keywords' => 'array',
            'title_include_keywords' => 'array',
            'title_exclude_keywords' => 'array',
            'enabled_sources' => 'array',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaultAttributes(): array
    {
        $defaultSources = array_keys(array_filter(
            config('scraper.sources', []),
            fn (array $meta) => ! ($meta['requires_auth'] ?? false)
        ));

        return [
            'remote_only' => true,
            'usa_only' => true,
            'max_post_age_days' => 3,
            'max_workers' => 20,
            'title_include_regex' => self::DEFAULT_TITLE_INCLUDE_REGEX,
            'title_exclude_regex' => self::DEFAULT_TITLE_EXCLUDE_REGEX,
            'search_keywords' => self::DEFAULT_SEARCH_KEYWORDS,
            'title_include_keywords' => self::DEFAULT_TITLE_INCLUDE_KEYWORDS,
            'title_exclude_keywords' => self::DEFAULT_TITLE_EXCLUDE_KEYWORDS,
            'enabled_sources' => $defaultSources,
        ];
    }

    public static function forUser(User $user): self
    {
        return self::query()->firstOrCreate(
            ['user_id' => $user->id],
            self::defaultAttributes()
        );
    }

    /** Unsaved defaults for system runs (discovery / Common Crawl) with no owning user. */
    public static function systemDefaults(): self
    {
        return new self(self::defaultAttributes());
    }

    /**
     * @param  mixed  $raw
     * @param  list<string>  $fallback
     * @return list<string>
     */
    public static function normalizeKeywordList(mixed $raw, array $fallback = []): array
    {
        if (! is_array($raw)) {
            return $fallback;
        }

        $normalized = [];
        foreach ($raw as $keyword) {
            if (! is_string($keyword)) {
                continue;
            }
            $trimmed = trim($keyword);
            if ($trimmed === '') {
                continue;
            }
            $normalized[] = $trimmed;
        }

        $normalized = array_values(array_unique($normalized));

        return $normalized !== [] ? $normalized : $fallback;
    }

    /**
     * @return list<string>
     */
    public function normalizedKeywords(): array
    {
        return self::normalizeKeywordList($this->search_keywords, self::DEFAULT_SEARCH_KEYWORDS);
    }

    /**
     * @return list<string>
     */
    public function normalizedTitleIncludeKeywords(): array
    {
        return self::normalizeKeywordList($this->title_include_keywords, self::DEFAULT_TITLE_INCLUDE_KEYWORDS);
    }

    /**
     * @return list<string>
     */
    public function normalizedTitleExcludeKeywords(): array
    {
        return self::normalizeKeywordList($this->title_exclude_keywords, self::DEFAULT_TITLE_EXCLUDE_KEYWORDS);
    }

    /**
     * @param  list<string>  $keywords
     */
    public static function keywordsToRegex(array $keywords): string
    {
        $escaped = array_map(
            static fn (string $keyword) => preg_quote($keyword, '/'),
            $keywords
        );

        return implode('|', $escaped);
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
        $titleInclude = $this->normalizedTitleIncludeKeywords();
        $titleExclude = $this->normalizedTitleExcludeKeywords();

        return [
            'remote_only' => (bool) $this->remote_only,
            'usa_only' => (bool) $this->usa_only,
            'max_post_age_days' => (int) $this->max_post_age_days,
            'max_workers' => (int) $this->max_workers,
            'title_include_keywords' => $titleInclude,
            'title_exclude_keywords' => $titleExclude,
            'title_include_regex' => self::keywordsToRegex($titleInclude),
            'title_exclude_regex' => self::keywordsToRegex($titleExclude),
            'search_keywords' => $this->normalizedKeywords(),
            'enabled_sources' => $this->enabled_sources ?? [],
        ];
    }
}
