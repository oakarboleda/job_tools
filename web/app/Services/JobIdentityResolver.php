<?php

namespace App\Services;

use App\Models\JobIdentityReview;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Support\Str;

class JobIdentityResolver
{
    /**
     * @param  array{
     *     url?: string,
     *     title?: string,
     *     company?: string,
     *     ats?: string|null,
     *     ats_board_id?: int|null,
     *     external_id?: string|null,
     *     requisition_id?: string|null,
     *     location?: string|null,
     *     description?: string|null,
     *     source?: string|null,
     *     work_arrangement?: string|null,
     *     seniority?: string|null,
     *     employment_type?: string|null,
     *     compensation?: string|null,
     *     tags?: string|null,
     * }  $input
     * @return array{posting: JobPosting|null, created: bool, ambiguous: bool, review: JobIdentityReview|null}
     */
    public function resolve(array $input, ?User $user = null): array
    {
        $url = trim((string) ($input['url'] ?? ''));
        $title = trim((string) ($input['title'] ?? ''));
        $company = trim((string) ($input['company'] ?? ''));

        if ($url === '' || $title === '') {
            return ['posting' => null, 'created' => false, 'ambiguous' => false, 'review' => null];
        }

        $canonicalUrl = $this->canonicalizeUrl($url);
        $urlHash = JobPosting::hashUrl($canonicalUrl);
        $companyNormalized = $this->normalizeCompany($company);
        $externalId = $this->nullableString($input['external_id'] ?? null);
        $requisitionId = $this->nullableString($input['requisition_id'] ?? $externalId);
        $ats = $this->nullableLower($input['ats'] ?? null);
        $atsBoardId = isset($input['ats_board_id']) ? (int) $input['ats_board_id'] : null;

        $matches = collect();

        if ($atsBoardId && $externalId) {
            $matches = $matches->merge(
                JobPosting::query()
                    ->where('ats_board_id', $atsBoardId)
                    ->where('external_id', $externalId)
                    ->get()
            );
        }

        if ($ats && $externalId) {
            $matches = $matches->merge(
                JobPosting::query()
                    ->where('ats', $ats)
                    ->where('external_id', $externalId)
                    ->get()
            );
        }

        if ($companyNormalized && $requisitionId) {
            $matches = $matches->merge(
                JobPosting::query()
                    ->where('company_normalized', $companyNormalized)
                    ->where('requisition_id', $requisitionId)
                    ->get()
            );
        }

        $byHash = JobPosting::query()->where('url_hash', $urlHash)->first();
        if ($byHash) {
            $matches = $matches->push($byHash);
        }

        $unique = $matches->unique('id')->values();

        if ($unique->count() > 1) {
            $review = JobIdentityReview::query()->create([
                'user_id' => $user?->id,
                'candidate_job_posting_ids' => $unique->pluck('id')->all(),
                'reason' => 'ambiguous_identity_match',
                'payload' => array_merge($input, [
                    'canonical_url' => $canonicalUrl,
                    'url_hash' => $urlHash,
                ]),
                'status' => JobIdentityReview::STATUS_PENDING,
            ]);

            return ['posting' => null, 'created' => false, 'ambiguous' => true, 'review' => $review];
        }

        if ($unique->count() === 1) {
            /** @var JobPosting $posting */
            $posting = $unique->first();
            $this->mergeSharedFields($posting, $input, $canonicalUrl, $urlHash, $companyNormalized, $externalId, $requisitionId, $ats, $atsBoardId);

            return ['posting' => $posting->fresh(), 'created' => false, 'ambiguous' => false, 'review' => null];
        }

        $now = now();
        $posting = JobPosting::query()->create([
            'ats_board_id' => $atsBoardId ?: null,
            'source' => mb_substr(trim((string) ($input['source'] ?? 'Extension')), 0, 120) ?: 'Extension',
            'ats' => $ats,
            'external_id' => $externalId,
            'requisition_id' => $requisitionId,
            'title' => mb_substr($title, 0, 500),
            'company' => mb_substr($company !== '' ? $company : 'Unknown', 0, 255),
            'company_normalized' => $companyNormalized,
            'url' => $canonicalUrl,
            'url_hash' => $urlHash,
            'source_urls' => [$url],
            'apply_domain' => $this->hostFromUrl($canonicalUrl),
            'location' => $this->nullableTruncate($input['location'] ?? null, 500),
            'work_arrangement' => $this->nullableTruncate($input['work_arrangement'] ?? null, 64),
            'seniority' => $this->nullableTruncate($input['seniority'] ?? null, 120),
            'employment_type' => $this->nullableTruncate($input['employment_type'] ?? null, 120),
            'compensation' => $this->nullableTruncate($input['compensation'] ?? null, 255),
            'tags' => $this->nullableTruncate($input['tags'] ?? null, 2000),
            'description' => $this->cleanDescription((string) ($input['description'] ?? '')),
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'is_active' => true,
        ]);

        return ['posting' => $posting, 'created' => true, 'ambiguous' => false, 'review' => null];
    }

    public function canonicalizeUrl(string $url): string
    {
        $trimmed = trim($url);
        $parts = parse_url($trimmed);
        if ($parts === false || ! isset($parts['host'])) {
            return $trimmed;
        }

        $scheme = strtolower($parts['scheme'] ?? 'https');
        $host = strtolower($parts['host']);
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '';
        if ($path !== '/' && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        $query = [];
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $query);
            foreach (array_keys($query) as $key) {
                $lower = strtolower((string) $key);
                if (
                    str_starts_with($lower, 'utm_')
                    || in_array($lower, ['gh_src', 'lever-source', 'fbclid', 'gclid', 'mc_cid', 'mc_eid'], true)
                ) {
                    unset($query[$key]);
                }
            }
            ksort($query);
        }

        $queryString = http_build_query($query);

        return $scheme.'://'.$host.$port.$path.($queryString !== '' ? '?'.$queryString : '');
    }

    public function normalizeCompany(string $company): ?string
    {
        $normalized = Str::lower(trim($company));
        $normalized = preg_replace('/\s+/', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace('/[^\p{L}\p{N}\s&.-]/u', '', $normalized) ?? $normalized;
        $normalized = trim($normalized);

        return $normalized !== '' ? mb_substr($normalized, 0, 255) : null;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function mergeSharedFields(
        JobPosting $posting,
        array $input,
        string $canonicalUrl,
        string $urlHash,
        ?string $companyNormalized,
        ?string $externalId,
        ?string $requisitionId,
        ?string $ats,
        ?int $atsBoardId,
    ): void {
        $sourceUrls = collect($posting->source_urls ?? [])
            ->push($input['url'] ?? $canonicalUrl)
            ->filter()
            ->unique()
            ->values()
            ->all();

        $updates = [
            'last_seen_at' => now(),
            'is_active' => true,
            'source_urls' => $sourceUrls,
            'url' => $posting->url ?: $canonicalUrl,
            'url_hash' => $posting->url_hash ?: $urlHash,
        ];

        foreach ([
            'ats_board_id' => $atsBoardId,
            'ats' => $ats,
            'external_id' => $externalId,
            'requisition_id' => $requisitionId,
            'company_normalized' => $companyNormalized,
            'location' => $this->nullableTruncate($input['location'] ?? null, 500),
            'work_arrangement' => $this->nullableTruncate($input['work_arrangement'] ?? null, 64),
            'seniority' => $this->nullableTruncate($input['seniority'] ?? null, 120),
            'employment_type' => $this->nullableTruncate($input['employment_type'] ?? null, 120),
            'compensation' => $this->nullableTruncate($input['compensation'] ?? null, 255),
            'tags' => $this->nullableTruncate($input['tags'] ?? null, 2000),
        ] as $field => $value) {
            if ($this->isEmpty($posting->{$field}) && ! $this->isEmpty($value)) {
                $updates[$field] = $value;
            }
        }

        $incomingTitle = trim((string) ($input['title'] ?? ''));
        if ($this->isEmpty($posting->title) && $incomingTitle !== '') {
            $updates['title'] = mb_substr($incomingTitle, 0, 500);
        }

        $incomingCompany = trim((string) ($input['company'] ?? ''));
        if (($this->isEmpty($posting->company) || $posting->company === 'Unknown') && $incomingCompany !== '') {
            $updates['company'] = mb_substr($incomingCompany, 0, 255);
        }

        $incomingDescription = $this->cleanDescription((string) ($input['description'] ?? ''));
        if ($incomingDescription !== null) {
            $existing = (string) ($posting->description ?? '');
            if ($existing === '' || mb_strlen($incomingDescription) > mb_strlen($existing) + 100) {
                $updates['description'] = $incomingDescription;
            }
        }

        $posting->fill($updates);
        $posting->save();
    }

    private function cleanDescription(string $raw): ?string
    {
        $stripped = trim(preg_replace('/\s+/u', ' ', strip_tags($raw)) ?? '');
        if ($stripped === '') {
            return null;
        }

        return mb_substr($stripped, 0, 5000);
    }

    private function hostFromUrl(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? mb_substr($host, 0, 255) : null;
    }

    private function nullableString(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? mb_substr($trimmed, 0, 255) : null;
    }

    private function nullableLower(mixed $value): ?string
    {
        $value = $this->nullableString($value);

        return $value !== null ? strtolower($value) : null;
    }

    private function nullableTruncate(mixed $value, int $max): ?string
    {
        $trimmed = trim((string) ($value ?? ''));
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, $max);
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}
