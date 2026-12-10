<?php

namespace App\Jobs;

use App\Models\ScrapeRun;
use App\Models\UserJobMatch;
use App\Services\JobIngestionService;
use App\Services\PythonRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class RunSourceScrapeJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 700;

    public int $tries = 1;

    public function __construct(
        public string $source,
        public int $scrapeRunId,
        public bool $headed = false,
    ) {
        $requiresBrowser = (bool) config("scraper.sources.{$source}.requires_browser", false);
        if ($requiresBrowser) {
            $this->onQueue('browser');
        }
    }

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        $run = ScrapeRun::query()->find($this->scrapeRunId);
        $ownerKey = $run?->user_id ? ":u{$run->user_id}" : '';

        return [
            (new WithoutOverlapping("aggregate_source:{$this->source}{$ownerKey}"))->dontRelease(),
        ];
    }

    public function handle(PythonRunner $runner, JobIngestionService $ingestion): void
    {
        $run = ScrapeRun::query()->findOrFail($this->scrapeRunId);

        $scriptArgs = ['--source', $this->source];
        if ($this->headed) {
            $scriptArgs[] = '--headed';
        }

        $runner->execute(
            run: $run,
            script: 'main.py',
            scriptArgs: $scriptArgs,
            timeoutKey: 'aggregate_source',
            onSuccess: function (string $outputPath, ?array $summary, string $log) use ($run, $ingestion, $runner) {
                $stats = ['jobs_found' => 0, 'jobs_created' => 0, 'posting_ids' => []];
                if (is_file($outputPath)) {
                    $decoded = json_decode((string) file_get_contents($outputPath), true);
                    if (is_array($decoded)) {
                        $stats = $ingestion->ingestSourceJobsPayload($decoded);
                    }
                }

                if ($run->user_id) {
                    UserJobMatch::recordForUser(
                        (int) $run->user_id,
                        $stats['posting_ids'] ?? [],
                        $run->id,
                    );
                }

                $run->update([
                    'status' => ScrapeRun::STATUS_COMPLETED,
                    'finished_at' => now(),
                    'items_scanned' => (int) ($summary['items_scanned'] ?? 1),
                    'jobs_found' => $stats['jobs_found'],
                    'jobs_created' => $stats['jobs_created'],
                    'output_log' => $runner->truncateLog($log),
                ]);
            }
        );
    }
}
