<?php

namespace App\Jobs;

use App\Models\AtsBoard;
use App\Models\ScrapeRun;
use App\Models\UserJobMatch;
use App\Services\JobIngestionService;
use App\Services\PythonRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

class RunAtsCheckJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1900;

    public int $tries = 1;

    /**
     * @param  array<int, int>|null  $boardIds
     */
    public function __construct(
        public string $ats,
        public int $scrapeRunId,
        public bool $allAges = false,
        public ?int $limit = null,
        public ?array $boardIds = null,
    ) {}

    /**
     * @return array<int, object>
     */
    public function middleware(): array
    {
        $run = ScrapeRun::query()->find($this->scrapeRunId);
        $ownerKey = $run?->user_id ? ":u{$run->user_id}" : '';

        return [
            (new WithoutOverlapping("check_ats:{$this->ats}{$ownerKey}"))->dontRelease(),
        ];
    }

    public function handle(PythonRunner $runner, JobIngestionService $ingestion): void
    {
        $run = ScrapeRun::query()->findOrFail($this->scrapeRunId);

        $boardQuery = AtsBoard::query()
            ->where('ats', $this->ats)
            ->where('is_active', true)
            ->orderByDesc('open_jobs');

        if ($this->boardIds !== null && $this->boardIds !== []) {
            $boardQuery->whereIn('id', $this->boardIds);
        }

        if ($this->limit !== null) {
            $boardQuery->limit($this->limit);
        }

        $boards = $boardQuery->get();

        if ($boards->isEmpty()) {
            $run->update([
                'status' => ScrapeRun::STATUS_COMPLETED,
                'started_at' => now(),
                'finished_at' => now(),
                'output_log' => "No active boards found in database for ATS '{$this->ats}'. Run ATS Discovery or import legacy JSON first.",
            ]);

            return;
        }

        $inputPayload = [
            'ats' => $this->ats,
            'count' => $boards->count(),
            'boards' => $boards->map(fn (AtsBoard $b) => $b->toScraperArray())->all(),
        ];

        $args = ['--ats', $this->ats];
        if ($this->allAges) {
            $args[] = '--all-ages';
        }

        $runner->execute(
            run: $run,
            script: 'check_ats_matches.py',
            scriptArgs: $args,
            timeoutKey: 'check_ats',
            inputPayload: $inputPayload,
            inputFlag: '--input',
            onSuccess: function (string $outputPath, ?array $summary, string $log) use ($run, $ingestion, $runner, $boards) {
                $stats = ['jobs_found' => 0, 'jobs_created' => 0, 'posting_ids' => []];
                if (is_file($outputPath)) {
                    $decoded = json_decode((string) file_get_contents($outputPath), true);
                    if (is_array($decoded)) {
                        $stats = $ingestion->ingestAtsMatchesPayload($decoded, $this->ats);
                    }
                }

                if ($run->user_id) {
                    UserJobMatch::recordForUser(
                        (int) $run->user_id,
                        $stats['posting_ids'] ?? [],
                        $run->id,
                    );
                }

                AtsBoard::query()
                    ->whereIn('id', $boards->pluck('id'))
                    ->update(['last_checked_at' => now()]);

                $run->update([
                    'status' => ScrapeRun::STATUS_COMPLETED,
                    'finished_at' => now(),
                    'items_scanned' => (int) ($summary['items_scanned'] ?? $boards->count()),
                    'jobs_found' => $stats['jobs_found'],
                    'jobs_created' => $stats['jobs_created'],
                    'output_log' => $runner->truncateLog($log),
                ]);
            }
        );
    }
}
