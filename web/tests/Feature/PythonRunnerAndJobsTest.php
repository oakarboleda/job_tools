<?php

namespace Tests\Feature;

use App\Jobs\RunAtsCheckJob;
use App\Jobs\RunAtsDiscoveryJob;
use App\Jobs\RunSourceScrapeJob;
use App\Jobs\WatchCommonCrawlIndexJob;
use App\Models\AtsBoard;
use App\Models\ScrapeRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Tests\TestCase;

class PythonRunnerAndJobsTest extends TestCase
{
    use RefreshDatabase;

    public function test_run_ats_check_job_executes_python_and_ingests_output(): void
    {
        $board = AtsBoard::create([
            'ats' => 'ashby',
            'slug' => 'stripe-test',
            'board_url' => 'https://jobs.ashbyhq.com/stripe-test',
            'api_url' => 'https://api.ashbyhq.com/posting-api/job-board/stripe-test',
            'open_jobs' => 5,
            'is_active' => true,
        ]);

        $run = ScrapeRun::create([
            'type' => ScrapeRun::TYPE_CHECK_ATS,
            'target' => 'ashby',
            'status' => ScrapeRun::STATUS_QUEUED,
            'triggered_by' => 'manual',
        ]);

        Process::fake(function ($process) {
            $cmd = $process->command;
            $outputIdx = array_search('--output', $cmd, true);
            $outputPath = $cmd[$outputIdx + 1];

            file_put_contents($outputPath, json_encode([
                'boards' => [
                    [
                        'ats' => 'ashby',
                        'slug' => 'stripe-test',
                        'jobs' => [
                            [
                                'title' => 'Platform Software Engineer',
                                'company' => 'Stripe Test',
                                'url' => 'https://jobs.ashbyhq.com/stripe-test/job-1',
                                'location' => 'Remote - US',
                                'work_arrangement' => 'Remote',
                                'posted_at' => '2026-12-02 10:00:00',
                            ],
                        ],
                    ],
                ],
            ]));

            return Process::result(
                output: "Scanning 1 boards...\nRESULT_JSON:{\"type\":\"check_ats\",\"items_scanned\":1,\"jobs_found\":1}\n",
                exitCode: 0,
            );
        });

        RunAtsCheckJob::dispatchSync('ashby', $run->id, false, 10, [$board->id]);

        $run->refresh();
        $this->assertSame(ScrapeRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(1, $run->items_scanned);
        $this->assertSame(1, $run->jobs_found);
        $this->assertSame(1, $run->jobs_created);
        $this->assertDatabaseHas('job_postings', [
            'title' => 'Platform Software Engineer',
            'ats_board_id' => $board->id,
        ]);
    }

    public function test_run_ats_discovery_job_syncs_boards(): void
    {
        $run = ScrapeRun::create([
            'type' => ScrapeRun::TYPE_DISCOVER_ATS,
            'target' => 'lever',
            'status' => ScrapeRun::STATUS_QUEUED,
            'triggered_by' => 'schedule',
        ]);

        Process::fake(function ($process) {
            $cmd = $process->command;
            $outputIdx = array_search('--output', $cmd, true);
            $outputPath = $cmd[$outputIdx + 1];

            file_put_contents($outputPath, json_encode([
                'ats' => 'lever',
                'count' => 1,
                'boards' => [
                    [
                        'ats' => 'lever',
                        'slug' => 'exampleco',
                        'board_url' => 'https://jobs.lever.co/exampleco',
                        'api_url' => 'https://api.lever.co/v0/postings/exampleco?mode=json',
                        'open_jobs' => 14,
                    ],
                ],
            ]));

            return Process::result(
                output: "RESULT_JSON:{\"type\":\"discover_ats\",\"items_scanned\":42,\"boards_discovered\":1}\n",
                exitCode: 0,
            );
        });

        RunAtsDiscoveryJob::dispatchSync('lever', $run->id, 1);

        $run->refresh();
        $this->assertSame(ScrapeRun::STATUS_COMPLETED, $run->status);
        $this->assertSame(42, $run->items_scanned);
        $this->assertDatabaseHas('ats_boards', [
            'ats' => 'lever',
            'slug' => 'exampleco',
            'open_jobs' => 14,
        ]);
    }

    public function test_run_source_scrape_job_records_failure_on_nonzero_exit(): void
    {
        $run = ScrapeRun::create([
            'type' => ScrapeRun::TYPE_AGGREGATE_SOURCE,
            'target' => 'hnhiring',
            'status' => ScrapeRun::STATUS_QUEUED,
            'triggered_by' => 'manual',
        ]);

        Process::fake([
            '*' => Process::result(
                output: '[API] Running HNHIRING...',
                errorOutput: 'Connection timed out',
                exitCode: 1,
            ),
        ]);

        try {
            RunSourceScrapeJob::dispatchSync('hnhiring', $run->id);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Connection timed out', $e->getMessage());
        }

        $run->refresh();
        $this->assertSame(ScrapeRun::STATUS_FAILED, $run->status);
        $this->assertStringContainsString('Connection timed out', (string) $run->error_message);
    }

    public function test_watch_common_crawl_index_job_replaces_older_queued_discovery(): void
    {
        $stale = ScrapeRun::create([
            'type' => ScrapeRun::TYPE_DISCOVER_ATS,
            'target' => 'ashby',
            'status' => ScrapeRun::STATUS_QUEUED,
            'triggered_by' => 'schedule',
        ]);
        $watch = ScrapeRun::create([
            'type' => ScrapeRun::TYPE_WATCH_COMMON_CRAWL_INDEX,
            'target' => 'collinfo',
            'status' => ScrapeRun::STATUS_QUEUED,
            'triggered_by' => 'schedule',
        ]);

        Process::fake(function ($process) {
            $cmd = $process->command;
            $outputIdx = array_search('--output', $cmd, true);
            $outputPath = $cmd[$outputIdx + 1];

            file_put_contents($outputPath, json_encode([
                'type' => 'watch_common_crawl_index',
                'status' => 'released',
                'released' => true,
                'replaced' => true,
                'latest_id' => 'CC-MAIN-2026-47',
                'replaced_id' => 'CC-MAIN-2026-43',
                'previous_id' => 'CC-MAIN-2026-43',
            ]));

            return Process::result(
                output: "Replaced Common Crawl index: CC-MAIN-2026-43 → CC-MAIN-2026-47\nRESULT_JSON:{\"type\":\"watch_common_crawl_index\",\"status\":\"released\",\"released\":true,\"latest_id\":\"CC-MAIN-2026-47\",\"replaced_id\":\"CC-MAIN-2026-43\"}\n",
                exitCode: 0,
            );
        });

        WatchCommonCrawlIndexJob::dispatchSync($watch->id, true);

        $watch->refresh();
        $stale->refresh();
        $this->assertSame(ScrapeRun::STATUS_COMPLETED, $watch->status);
        $this->assertSame('CC-MAIN-2026-47', $watch->target);
        $this->assertSame(1, $watch->jobs_found);
        $this->assertGreaterThan(0, $watch->jobs_created);
        $this->assertSame(ScrapeRun::STATUS_FAILED, $stale->status);
        $this->assertStringContainsString('CC-MAIN-2026-47', (string) $stale->error_message);
        $this->assertDatabaseHas('scrape_runs', [
            'type' => ScrapeRun::TYPE_DISCOVER_ATS,
            'triggered_by' => 'common_crawl_index',
        ]);
    }
}
