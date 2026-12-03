<?php

namespace App\Services;

use App\Models\AtsBoard;
use App\Models\JobPosting;
use Carbon\Carbon;
use Throwable;

class JobIngestionService
{
    /**
     * Ingest a check_ats_matches.py JSON payload ({ boards: [{ ats, slug, jobs: [...] }] }).
     *
     * @param  array<string, mixed>  $payload
     * @return array{jobs_found: int, jobs_created: int}
     */
    public function ingestAtsMatchesPayload(array $payload, ?string $defaultAts = null): array
    {
        $boards = $payload['boards'] ?? [];
        if (! is_array($boards) || $boards === []) {
            return ['jobs_found' => 0, 'jobs_created' => 0];
        }

        // Preload matching AtsBoard IDs keyed by "ats::slug"
        $atsSet = [];
        $slugSet = [];
        foreach ($boards as $board) {
            $ats = strtolower(trim((string) ($board['ats'] ?? $defaultAts ?? '')));
            $slug = trim((string) ($board['slug'] ?? ''));
            if ($ats !== '' && $slug !== '') {
                $atsSet[$ats] = true;
                $slugSet[$slug] = true;
            }
        }

        $boardMap = [];
        if ($atsSet !== [] && $slugSet !== []) {
            $existingBoards = AtsBoard::query()
                ->whereIn('ats', array_keys($atsSet))
                ->whereIn('slug', array_keys($slugSet))
                ->get(['id', 'ats', 'slug']);

            foreach ($existingBoards as $b) {
                $boardMap[$b->ats.'::'.$b->slug] = $b->id;
            }
        }

        $items = [];
        $checkedBoardIds = [];
        foreach ($boards as $board) {
            if (! is_array($board)) {
                continue;
            }
            $ats = strtolower(trim((string) ($board['ats'] ?? $defaultAts ?? '')));
            $slug = trim((string) ($board['slug'] ?? ''));
            $boardId = $boardMap[$ats.'::'.$slug] ?? null;
            if ($boardId !== null) {
                $checkedBoardIds[] = $boardId;
            }

            foreach (($board['jobs'] ?? []) as $job) {
                if (! is_array($job)) {
                    continue;
                }
                $items[] = [
                    'ats_board_id' => $boardId,
                    'source' => config("scraper.ats_providers.{$ats}", ucfirst($ats ?: 'ATS')),
                    'ats' => $ats ?: null,
                    'external_id' => (string) ($job['external_id'] ?? ''),
                    'title' => (string) ($job['title'] ?? ''),
                    'company' => (string) (($job['company'] ?? '') !== '' ? $job['company'] : $slug),
                    'url' => (string) ($job['url'] ?? ''),
                    'location' => (string) ($job['location'] ?? ''),
                    'work_arrangement' => (string) ($job['work_arrangement'] ?? ''),
                    'seniority' => (string) ($job['seniority'] ?? ''),
                    'employment_type' => (string) ($job['employment_type'] ?? ''),
                    'posted_at' => $job['posted_at'] ?? null,
                    'compensation' => (string) ($job['compensation'] ?? ''),
                    'ghost_score' => (string) ($job['ghost_score'] ?? ''),
                    'tags' => (string) ($job['department'] ?? $job['tags'] ?? ''),
                    'description' => (string) ($job['description'] ?? ''),
                ];
            }
        }

        if ($checkedBoardIds !== []) {
            AtsBoard::query()
                ->whereIn('id', array_unique($checkedBoardIds))
                ->update(['last_checked_at' => now()]);
        }

        return $this->ingestNormalizedJobs($items);
    }

    /**
     * Ingest a main.py JSON payload ({ jobs: [JobPost...] }).
     *
     * @param  array<string, mixed>  $payload
     * @return array{jobs_found: int, jobs_created: int}
     */
    public function ingestSourceJobsPayload(array $payload): array
    {
        $jobs = $payload['jobs'] ?? [];
        if (! is_array($jobs) || $jobs === []) {
            return ['jobs_found' => 0, 'jobs_created' => 0];
        }

        $items = [];
        foreach ($jobs as $job) {
            if (! is_array($job)) {
                continue;
            }
            $source = trim((string) ($job['source'] ?? 'Other'));
            $items[] = [
                'ats_board_id' => null,
                'source' => $source !== '' ? $source : 'Other',
                'ats' => $job['ats'] ?? null,
                'external_id' => (string) ($job['external_id'] ?? ''),
                'title' => (string) ($job['title'] ?? ''),
                'company' => (string) ($job['company'] ?? ''),
                'url' => (string) ($job['url'] ?? ''),
                'location' => (string) ($job['location'] ?? ''),
                'work_arrangement' => (string) ($job['work_arrangement'] ?? ''),
                'seniority' => (string) ($job['seniority'] ?? ''),
                'employment_type' => (string) ($job['employment_type'] ?? ''),
                'posted_at' => $job['posted_at'] ?? null,
                'compensation' => (string) ($job['compensation'] ?? ''),
                'ghost_score' => (string) ($job['ghost_score'] ?? ''),
                'tags' => (string) ($job['tags'] ?? ''),
                'description' => (string) ($job['description'] ?? ''),
            ];
        }

        return $this->ingestNormalizedJobs($items);
    }

    /**
     * Deduplicate and upsert normalized job rows using url_hash.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{jobs_found: int, jobs_created: int}
     */
    public function ingestNormalizedJobs(array $items): array
    {
        $now = now();
        $rowsByHash = [];

        foreach ($items as $item) {
            $url = trim((string) ($item['url'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            if ($url === '' || $title === '') {
                continue;
            }

            $hash = JobPosting::hashUrl($url);
            if (isset($rowsByHash[$hash])) {
                continue;
            }

            $host = parse_url($url, PHP_URL_HOST);
            $description = $this->cleanDescription((string) ($item['description'] ?? ''));

            $rowsByHash[$hash] = [
                'ats_board_id' => $item['ats_board_id'] ?? null,
                'source' => mb_substr(trim((string) ($item['source'] ?? 'Unknown')), 0, 120),
                'ats' => isset($item['ats']) && $item['ats'] !== '' ? mb_substr(strtolower((string) $item['ats']), 0, 64) : null,
                'external_id' => $this->nullableTruncate((string) ($item['external_id'] ?? ''), 255),
                'title' => mb_substr($title, 0, 500),
                'company' => mb_substr(trim((string) ($item['company'] ?? 'Unknown')), 0, 255) ?: 'Unknown',
                'url' => $url,
                'url_hash' => $hash,
                'apply_domain' => is_string($host) ? mb_substr($host, 0, 255) : null,
                'location' => $this->nullableTruncate((string) ($item['location'] ?? ''), 500),
                'work_arrangement' => $this->nullableTruncate((string) ($item['work_arrangement'] ?? ''), 64),
                'seniority' => $this->nullableTruncate((string) ($item['seniority'] ?? ''), 120),
                'employment_type' => $this->nullableTruncate((string) ($item['employment_type'] ?? ''), 120),
                'posted_at' => $this->parseDate($item['posted_at'] ?? null),
                'compensation' => $this->nullableTruncate((string) ($item['compensation'] ?? ''), 255),
                'ghost_score' => $this->nullableTruncate((string) ($item['ghost_score'] ?? ''), 64),
                'tags' => $this->nullableTruncate((string) ($item['tags'] ?? ''), 2000),
                'description' => $description !== '' ? $description : null,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rowsByHash === []) {
            return ['jobs_found' => 0, 'jobs_created' => 0];
        }

        $hashes = array_keys($rowsByHash);
        $existingHashes = [];
        foreach (array_chunk($hashes, 500) as $chunk) {
            $found = JobPosting::query()
                ->whereIn('url_hash', $chunk)
                ->pluck('url_hash')
                ->all();
            foreach ($found as $h) {
                $existingHashes[$h] = true;
            }
        }

        $createdCount = count($rowsByHash) - count($existingHashes);

        foreach (array_chunk(array_values($rowsByHash), 300) as $chunk) {
            JobPosting::query()->upsert(
                $chunk,
                ['url_hash'],
                [
                    'ats_board_id',
                    'source',
                    'ats',
                    'external_id',
                    'title',
                    'company',
                    'location',
                    'work_arrangement',
                    'seniority',
                    'employment_type',
                    'posted_at',
                    'compensation',
                    'ghost_score',
                    'tags',
                    'description',
                    'last_seen_at',
                    'is_active',
                    'updated_at',
                ]
            );
        }

        return [
            'jobs_found' => count($rowsByHash),
            'jobs_created' => max(0, $createdCount),
        ];
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            $ts = (float) $value;
            if ($ts > 1e12) {
                $ts /= 1000.0;
            }
            try {
                return Carbon::createFromTimestampUTC((int) $ts);
            } catch (Throwable) {
                return null;
            }
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        try {
            return Carbon::parse($raw)->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function cleanDescription(string $raw): string
    {
        $stripped = trim(preg_replace('/\s+/u', ' ', strip_tags($raw)) ?? '');

        return mb_substr($stripped, 0, 5000);
    }

    private function nullableTruncate(string $value, int $max): ?string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return mb_substr($trimmed, 0, $max);
    }
}
