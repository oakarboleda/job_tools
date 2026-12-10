<?php

namespace App\Models;

use App\Support\UsStates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScraperSetting extends Model
{
    public const WORK_ARRANGEMENTS = ['Remote', 'Hybrid', 'On-site'];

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
        'preferred_state',
        'work_arrangements',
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
            'work_arrangements' => 'array',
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
            'preferred_state' => null,
            'work_arrangements' => ['Remote'],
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
     * Empty lists are preserved (no keyword filter). Non-array/null uses $fallback when provided.
     *
     * @param  mixed  $raw
     * @param  list<string>|null  $fallback
     * @return list<string>
     */
    public static function normalizeKeywordList(mixed $raw, ?array $fallback = null): array
    {
        if (! is_array($raw)) {
            return $fallback ?? [];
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

        return array_values(array_unique($normalized));
    }

    /**
     * @return list<string>
     */
    public function normalizedKeywords(): array
    {
        return self::normalizeKeywordList($this->search_keywords);
    }

    /**
     * @return list<string>
     */
    public function normalizedTitleIncludeKeywords(): array
    {
        return self::normalizeKeywordList($this->title_include_keywords);
    }

    /**
     * @return list<string>
     */
    public function normalizedTitleExcludeKeywords(): array
    {
        return self::normalizeKeywordList($this->title_exclude_keywords);
    }

    /**
     * @param  list<string>  $keywords
     */
    public static function keywordsToRegex(array $keywords): ?string
    {
        if ($keywords === []) {
            return null;
        }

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

    /**
     * @param  mixed  $raw
     * @return list<string>
     */
    public static function normalizeWorkArrangements(mixed $raw): array
    {
        if (! is_array($raw)) {
            return ['Remote'];
        }

        $allowed = array_flip(self::WORK_ARRANGEMENTS);
        $normalized = [];
        foreach ($raw as $value) {
            if (! is_string($value)) {
                continue;
            }
            $trimmed = trim($value);
            if ($trimmed !== '' && isset($allowed[$trimmed]) && ! in_array($trimmed, $normalized, true)) {
                $normalized[] = $trimmed;
            }
        }

        return $normalized !== [] ? $normalized : ['Remote'];
    }

    /**
     * @return list<string>
     */
    public function normalizedWorkArrangements(): array
    {
        if ($this->work_arrangements === null) {
            return $this->remote_only ? ['Remote'] : self::WORK_ARRANGEMENTS;
        }

        return self::normalizeWorkArrangements($this->work_arrangements);
    }

    /** Form value: empty = anywhere, US = any US state, or a 2-letter state code. */
    public function locationCode(): string
    {
        if (UsStates::isValidCode($this->preferred_state)) {
            return strtoupper((string) $this->preferred_state);
        }

        return $this->usa_only ? 'US' : '';
    }

    /**
     * @return array{usa_only: bool, preferred_state: string|null, remote_only: bool, work_arrangements: list<string>}
     */
    public static function locationFieldsFromForm(string $locationCode, array $workArrangements): array
    {
        $code = strtoupper(trim($locationCode));
        $arrangements = self::normalizeWorkArrangements($workArrangements);

        if (UsStates::isValidCode($code)) {
            return [
                'usa_only' => true,
                'preferred_state' => $code,
                'remote_only' => $arrangements === ['Remote'],
                'work_arrangements' => $arrangements,
            ];
        }

        if ($code === 'US') {
            return [
                'usa_only' => true,
                'preferred_state' => null,
                'remote_only' => $arrangements === ['Remote'],
                'work_arrangements' => $arrangements,
            ];
        }

        return [
            'usa_only' => false,
            'preferred_state' => null,
            'remote_only' => $arrangements === ['Remote'],
            'work_arrangements' => $arrangements,
        ];
    }

    public function toPythonConfig(): array
    {
        $titleInclude = $this->normalizedTitleIncludeKeywords();
        $titleExclude = $this->normalizedTitleExcludeKeywords();
        $workArrangements = $this->normalizedWorkArrangements();
        $preferredState = UsStates::isValidCode($this->preferred_state)
            ? strtoupper((string) $this->preferred_state)
            : null;

        return [
            'remote_only' => $workArrangements === ['Remote'],
            'usa_only' => (bool) $this->usa_only,
            'preferred_state' => $preferredState,
            'work_arrangements' => $workArrangements,
            'location_code' => $this->locationCode(),
            'max_post_age_days' => (int) $this->max_post_age_days,
            'max_workers' => (int) $this->max_workers,
            'title_include_keywords' => $titleInclude,
            'title_exclude_keywords' => $titleExclude,
            'title_include_regex' => self::keywordsToRegex($titleInclude),
            'title_exclude_regex' => self::keywordsToRegex($titleExclude) ?? '(?!)',
            'search_keywords' => $this->normalizedKeywords(),
            'enabled_sources' => $this->enabled_sources ?? [],
        ];
    }
}
