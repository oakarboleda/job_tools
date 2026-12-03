<?php

namespace App\Console\Commands;

use App\Services\BoardSyncService;
use App\Services\JobIngestionService;
use Illuminate\Console\Command;

class ImportLegacyJsonCommand extends Command
{
    protected $signature = 'scraper:import-legacy
                            {--dir= : Override path to scraper data directory (defaults to scraper/data)}';

    protected $description = 'Import legacy scraper/data/*.json boards and matched jobs into the Laravel database';

    public function handle(BoardSyncService $boardSync, JobIngestionService $jobIngestion): int
    {
        $dataDir = $this->option('dir') ?: rtrim(config('scraper.working_dir'), '/').'/data';

        if (! is_dir($dataDir)) {
            $this->error("Data directory not found: {$dataDir}");

            return self::FAILURE;
        }

        $atsKeys = array_keys(config('scraper.ats_providers', []));
        $totalBoards = 0;
        $createdBoards = 0;

        $this->info("Importing ATS boards from {$dataDir}...");
        foreach ($atsKeys as $ats) {
            $path = "{$dataDir}/{$ats}.json";
            if (! is_file($path)) {
                continue;
            }
            $payload = json_decode((string) file_get_contents($path), true);
            $boards = is_array($payload) ? ($payload['boards'] ?? []) : [];
            if (! is_array($boards) || $boards === []) {
                continue;
            }

            $res = $boardSync->syncBoards($boards, $ats);
            $totalBoards += $res['total'];
            $createdBoards += $res['created'];
            $this->line("  [{$ats}] {$res['total']} boards ({$res['created']} new)");
        }

        $totalJobs = 0;
        $createdJobs = 0;

        $this->info('Importing ATS matched jobs...');
        foreach ($atsKeys as $ats) {
            $path = "{$dataDir}/{$ats}_matches.json";
            if (! is_file($path)) {
                continue;
            }
            $payload = json_decode((string) file_get_contents($path), true);
            if (! is_array($payload)) {
                continue;
            }

            $res = $jobIngestion->ingestAtsMatchesPayload($payload, $ats);
            $totalJobs += $res['jobs_found'];
            $createdJobs += $res['jobs_created'];
            $this->line("  [{$ats}_matches] {$res['jobs_found']} jobs ({$res['jobs_created']} new)");
        }

        $jobsJson = "{$dataDir}/jobs.json";
        if (is_file($jobsJson)) {
            $payload = json_decode((string) file_get_contents($jobsJson), true);
            if (is_array($payload)) {
                $res = $jobIngestion->ingestSourceJobsPayload($payload);
                $totalJobs += $res['jobs_found'];
                $createdJobs += $res['jobs_created'];
                $this->line("  [jobs.json] {$res['jobs_found']} jobs ({$res['jobs_created']} new)");
            }
        }

        $this->newLine();
        $this->info("Import complete: {$totalBoards} boards ({$createdBoards} new), {$totalJobs} jobs ({$createdJobs} new).");

        return self::SUCCESS;
    }
}
