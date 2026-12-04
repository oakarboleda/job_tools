<?php

namespace Tests\Feature;

use App\Models\AtsBoard;
use App\Models\JobPosting;
use App\Services\BoardSyncService;
use App\Services\JobIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobIngestionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_ingests_ats_matches_and_deduplicates_by_url_hash(): void
    {
        $boardSync = app(BoardSyncService::class);
        $syncResult = $boardSync->syncBoards([
            [
                'ats' => 'ashby',
                'slug' => 'acme',
                'board_url' => 'https://jobs.ashbyhq.com/acme',
                'api_url' => 'https://api.ashbyhq.com/posting-api/job-board/acme',
                'open_jobs' => 12,
            ],
        ], 'ashby');

        $this->assertSame(1, $syncResult['total']);
        $this->assertSame(1, $syncResult['created']);

        $board = AtsBoard::query()->where('ats', 'ashby')->where('slug', 'acme')->firstOrFail();

        $payload = [
            'boards' => [
                [
                    'ats' => 'ashby',
                    'slug' => 'acme',
                    'jobs' => [
                        [
                            'title' => 'Senior Backend Engineer',
                            'company' => 'Acme Corp',
                            'url' => 'https://jobs.ashbyhq.com/acme/12345',
                            'location' => 'Remote - US',
                            'work_arrangement' => 'Remote',
                            'department' => 'Engineering',
                            'posted_at' => '2026-12-01 12:00:00',
                            'compensation' => '$180k - $210k',
                        ],
                        [
                            'title' => 'Duplicate URL Role',
                            'company' => 'Acme Corp',
                            'url' => 'https://jobs.ashbyhq.com/acme/12345',
                            'location' => 'Remote - US',
                            'work_arrangement' => 'Remote',
                        ],
                    ],
                ],
            ],
        ];

        $ingestion = app(JobIngestionService::class);
        $first = $ingestion->ingestAtsMatchesPayload($payload, 'ashby');

        $this->assertSame(1, $first['jobs_found']);
        $this->assertSame(1, $first['jobs_created']);
        $this->assertDatabaseCount('job_postings', 1);

        $job = JobPosting::query()->firstOrFail();
        $this->assertSame($board->id, $job->ats_board_id);
        $this->assertSame('jobs.ashbyhq.com', $job->apply_domain);
        $this->assertSame(JobPosting::hashUrl('https://jobs.ashbyhq.com/acme/12345'), $job->url_hash);

        // Re-running with the same payload should update without duplicating
        $second = $ingestion->ingestAtsMatchesPayload($payload, 'ashby');
        $this->assertSame(1, $second['jobs_found']);
        $this->assertSame(0, $second['jobs_created']);
        $this->assertDatabaseCount('job_postings', 1);
    }

    public function test_ingests_source_jobs_payload(): void
    {
        $ingestion = app(JobIngestionService::class);
        $result = $ingestion->ingestSourceJobsPayload([
            'jobs' => [
                [
                    'source' => 'HNHIRING / HN Who is Hiring',
                    'title' => 'Staff Full Stack Engineer',
                    'company' => 'LaunchCo',
                    'url' => 'https://news.ycombinator.com/item?id=999999',
                    'location' => 'Remote (US)',
                    'work_arrangement' => 'Remote',
                    'description' => '<p>Build distributed systems in Python and PHP.</p>',
                ],
            ],
        ]);

        $this->assertSame(1, $result['jobs_found']);
        $this->assertSame(1, $result['jobs_created']);

        $job = JobPosting::query()->firstOrFail();
        $this->assertSame('Build distributed systems in Python and PHP.', $job->description);
    }
}
