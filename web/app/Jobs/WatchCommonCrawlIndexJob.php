<?php

namespace App\Jobs;

use App\Models\ScrapeRun;
use App\Services\PythonRunner;
use App\Services\ScrapeDispatcher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\File;

class WatchCommonCrawlIndexJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 1;

    public function __construct(
        public int $scrapeRunId,
        public bool $force = false,
    ) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('watch_common_crawl_index'))->dontRelease(),
        ];
    }

    public function handle(PythonRunner $runner, ScrapeDispatcher $dispatcher): void
    {
        $run = ScrapeRun::query()->findOrFail($this->scrapeRunId);
        $args = [];
        if ($this->force) {
            $args[] = '--force';
        }

        $runner->execute(
            run: $run,
            script: 'watch_common_crawl_index.py',
            scriptArgs: $args,
            timeoutKey: 'watch_common_crawl_index',
            onSuccess: function (string $outputPath, ?array $summary, string $log) use ($run, $runner, $dispatcher) {
                $payload = is_array($summary) ? $summary : [];
                if ($payload === [] && is_file($outputPath)) {
                    $decoded = json_decode((string) File::get($outputPath), true);
                    if (is_array($decoded)) {
                        $payload = $decoded;
                    }
                }

                $released = (bool) ($payload['released'] ?? false);
                $latestId = (string) ($payload['latest_id'] ?? '');
                $replacedId = (string) ($payload['replaced_id'] ?? $payload['previous_id'] ?? '');
                $discoveryRuns = 0;

                if ($released) {
                    // Drop queued discovery from the older index so the new
                    // release's discovery wave replaces it instead of stacking.
                    ScrapeRun::query()
                        ->where('type', ScrapeRun::TYPE_DISCOVER_ATS)
                        ->where('status', ScrapeRun::STATUS_QUEUED)
                        ->whereIn('triggered_by', ['schedule', 'common_crawl_index'])
                        ->update([
                            'status' => ScrapeRun::STATUS_FAILED,
                            'finished_at' => now(),
                            'error_message' => $replacedId !== ''
                                ? "Replaced by newer Common Crawl index {$latestId} (was {$replacedId})."
                                : "Replaced by newer Common Crawl index {$latestId}.",
                        ]);

                    $discoverable = array_diff(
                        array_keys(config('scraper.ats_providers', [])),
                        config('scraper.manual_providers', []),
                    );
                    foreach ($discoverable as $ats) {
                        $dispatcher->dispatchAtsDiscovery($ats, 'common_crawl_index');
                        $discoveryRuns++;
                    }
                }

                $run->update([
                    'target' => $latestId !== '' ? $latestId : $run->target,
                    'status' => ScrapeRun::STATUS_COMPLETED,
                    'finished_at' => now(),
                    'items_scanned' => $latestId !== '' ? 1 : 0,
                    'jobs_found' => $released ? 1 : 0,
                    'jobs_created' => $discoveryRuns,
                    'output_log' => $runner->truncateLog($log),
                ]);
            }
        );
    }
}
