<?php

namespace App\Jobs;

use App\Models\ScrapeRun;
use App\Services\BoardSyncService;
use App\Services\PythonRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class RunAtsDiscoveryJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3700;

    public int $tries = 1;

    public function __construct(
        public string $ats,
        public int $scrapeRunId,
        public ?int $maxPages = null,
    ) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping("discover_ats:{$this->ats}"))->dontRelease(),
        ];
    }

    public function handle(PythonRunner $runner, BoardSyncService $boardSync): void
    {
        $run = ScrapeRun::query()->findOrFail($this->scrapeRunId);
        if ($run->status === ScrapeRun::STATUS_FAILED) {
            // Superseded when a newer Common Crawl index replaced this wave.
            return;
        }

        $args = ['--ats', $this->ats];
        if ($this->maxPages !== null) {
            $args[] = '--max-pages';
            $args[] = (string) $this->maxPages;
        }

        $runner->execute(
            run: $run,
            script: 'discover_ats_slugs.py',
            scriptArgs: $args,
            timeoutKey: 'discover_ats',
            onSuccess: function (string $outputPath, ?array $summary, string $log) use ($run, $boardSync, $runner) {
                $boards = [];
                if (is_file($outputPath)) {
                    $decoded = json_decode((string) file_get_contents($outputPath), true);
                    if (is_array($decoded) && is_array($decoded['boards'] ?? null)) {
                        $boards = $decoded['boards'];
                    }
                }

                $synced = $boardSync->syncBoards($boards, $this->ats);

                $run->update([
                    'status' => ScrapeRun::STATUS_COMPLETED,
                    'finished_at' => now(),
                    'items_scanned' => (int) ($summary['items_scanned'] ?? $synced['total']),
                    'jobs_found' => $synced['total'],
                    'jobs_created' => $synced['created'],
                    'output_log' => $runner->truncateLog($log),
                ]);
            }
        );
    }
}
