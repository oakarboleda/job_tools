<?php

namespace App\Services;

use App\Models\AtsBoard;
use App\Models\JobPosting;
use Carbon\Carbon;
use Throwable;

class JobIngestionService
{
    public function __construct(private JobIdentityResolver $identity) {}

    /**
     * Ingest a check_ats_matches.py JSON payload ({ boards: [{ ats, slug, jobs: [...] }] }).
     *
     * @param  array<string, mixed>  $payload
     * @return array{jobs_found: int, jobs_created: int, posting_ids: list<int>}
     */
    public function ingestAtsMatchesPayload(array $payload, ?string $defaultAts = null): array
    {
        $boards = $payload['boards'] ?? [];
        if (! is_array($boards) || $boards === []) {
            return ['jobs_found' => 0, 'jobs_created' => 0, 'posting_ids' => []];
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
     * @return array{jobs_found: int, jobs_created: int, posting_ids: list<int>}
     */
    public function ingestSourceJobsPayload(array $payload): array
    {
        $jobs = $payload['jobs'] ?? [];
        if (! is_array($jobs) || $jobs === []) {
            return ['jobs_found' => 0, 'jobs_created' => 0, 'posting_ids' => []];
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
     * Deduplicate and upsert normalized job rows using shared identity rules.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array{jobs_found: int, jobs_created: int, posting_ids: list<int>}
     */
    public function ingestNormalizedJobs(array $items): array
    {
        $seenHashes = [];
        $jobsFound = 0;
        $jobsCreated = 0;
        $postingIds = [];

        foreach ($items as $item) {
            $url = trim((string) ($item['url'] ?? ''));
            $title = trim((string) ($item['title'] ?? ''));
            if ($url === '' || $title === '') {
                continue;
            }

            $canonical = $this->identity->canonicalizeUrl($url);
            $hash = JobPosting::hashUrl($canonical);
            if (isset($seenHashes[$hash])) {
                continue;
            }
            $seenHashes[$hash] = true;
            $jobsFound++;

            $company = trim((string) ($item['company'] ?? 'Unknown')) ?: 'Unknown';
            $externalId = $this->nullableTruncate((string) ($item['external_id'] ?? ''), 255);

            $resolved = $this->identity->resolve([
                'url' => $url,
                'title' => $title,
                'company' => $company,
                'ats' => $item['ats'] ?? null,
                'ats_board_id' => $item['ats_board_id'] ?? null,
                'external_id' => $externalId,
                'requisition_id' => $externalId,
                'location' => $item['location'] ?? null,
                'work_arrangement' => $item['work_arrangement'] ?? null,
                'seniority' => $item['seniority'] ?? null,
                'employment_type' => $item['employment_type'] ?? null,
                'compensation' => $item['compensation'] ?? null,
                'ghost_score' => $item['ghost_score'] ?? null,
                'tags' => $item['tags'] ?? null,
                'description' => $item['description'] ?? null,
                'source' => $item['source'] ?? 'Unknown',
            ]);

            if ($resolved['created']) {
                $jobsCreated++;
            }

            if ($resolved['posting']) {
                $postingIds[] = (int) $resolved['posting']->id;
            }

            if ($resolved['posting'] && isset($item['posted_at'])) {
                $postedAt = $this->parseDate($item['posted_at']);
                if ($postedAt && ! $resolved['posting']->posted_at) {
                    $resolved['posting']->posted_at = $postedAt;
                    $resolved['posting']->save();
                }
            }

            if ($resolved['posting'] && isset($item['ghost_score'])) {
                $ghost = $this->nullableTruncate((string) $item['ghost_score'], 64);
                if ($ghost && ! $resolved['posting']->ghost_score) {
                    $resolved['posting']->ghost_score = $ghost;
                    $resolved['posting']->save();
                }
            }
        }

        return [
            'jobs_found' => $jobsFound,
            'jobs_created' => $jobsCreated,
            'posting_ids' => array_values(array_unique($postingIds)),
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
