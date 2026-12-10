<?php

namespace App\Services;

use App\Models\ScrapeRun;
use App\Models\ScraperSetting;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class PythonRunner
{
    /**
     * Execute a Python scraper script in the scraper working directory.
     *
     * @param  array<int, string>  $scriptArgs
     * @param  callable(string, ?array<string, mixed>, string): void  $onSuccess
     */
    public function execute(
        ScrapeRun $run,
        string $script,
        array $scriptArgs,
        string $timeoutKey,
        callable $onSuccess,
        ?array $inputPayload = null,
        ?string $inputFlag = null,
    ): void {
        $runsDir = config('scraper.runs_dir', storage_path('app/scraper-runs'));
        File::ensureDirectoryExists($runsDir);

        $prefix = "run_{$run->id}_".bin2hex(random_bytes(4));
        $configPath = "{$runsDir}/{$prefix}_config.json";
        $outputPath = "{$runsDir}/{$prefix}_output.json";
        $inputPath = $inputPayload !== null ? "{$runsDir}/{$prefix}_input.json" : null;

        $owner = $run->user_id ? User::query()->find($run->user_id) : null;
        $settings = $owner ? ScraperSetting::forUser($owner) : ScraperSetting::systemDefaults();

        File::put($configPath, json_encode($settings->toPythonConfig(), JSON_PRETTY_PRINT));

        if ($inputPath !== null) {
            File::put($inputPath, json_encode($inputPayload, JSON_PRETTY_PRINT));
        }

        $command = array_merge(
            [config('scraper.python_bin', 'python3'), $script],
            $scriptArgs,
            ['--config', $configPath, '--output', $outputPath]
        );

        if ($inputPath !== null && $inputFlag !== null) {
            $command[] = $inputFlag;
            $command[] = $inputPath;
        }

        $run->update([
            'status' => ScrapeRun::STATUS_RUNNING,
            'started_at' => now(),
            'error_message' => null,
        ]);

        try {
            $timeout = (int) config("scraper.timeouts.{$timeoutKey}", 1800);
            $workingDir = config('scraper.working_dir', base_path('../scraper'));

            $result = Process::path($workingDir)
                ->timeout($timeout)
                ->run($command);

            $combinedLog = trim($result->output().($result->errorOutput() !== '' ? "\n--- STDERR ---\n".$result->errorOutput() : ''));
            $summary = $this->parseSummary($result->output());

            if (! $result->successful()) {
                $error = trim($result->errorOutput()) ?: "Python process exited with status {$result->exitCode()}";
                $run->update([
                    'status' => ScrapeRun::STATUS_FAILED,
                    'finished_at' => now(),
                    'output_log' => $this->truncateLog($combinedLog),
                    'error_message' => mb_substr($error, 0, 2000),
                ]);

                throw new RuntimeException($error);
            }

            $onSuccess($outputPath, $summary, $combinedLog);
        } catch (\Throwable $e) {
            if ($run->fresh()?->status !== ScrapeRun::STATUS_FAILED) {
                $run->update([
                    'status' => ScrapeRun::STATUS_FAILED,
                    'finished_at' => now(),
                    'error_message' => mb_substr($e->getMessage(), 0, 2000),
                ]);
            }

            throw $e;
        } finally {
            foreach (array_filter([$configPath, $outputPath, $inputPath]) as $tmp) {
                if (is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }
    }

    /**
     * Extract the trailing RESULT_JSON:{...} summary emitted by Python workers.
     *
     * @return array<string, mixed>|null
     */
    public function parseSummary(string $stdout): ?array
    {
        $lines = preg_split('/\r\n|\r|\n/', $stdout) ?: [];
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $line = trim($lines[$i]);
            if (str_starts_with($line, 'RESULT_JSON:')) {
                $decoded = json_decode(substr($line, strlen('RESULT_JSON:')), true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return null;
    }

    public function truncateLog(string $log, int $maxBytes = 200000): string
    {
        if (strlen($log) <= $maxBytes) {
            return $log;
        }

        return substr($log, 0, $maxBytes)."\n... [truncated]";
    }
}
