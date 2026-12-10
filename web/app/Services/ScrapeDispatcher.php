<?php

namespace App\Services;

use App\Jobs\RunAtsCheckJob;
use App\Jobs\RunAtsDiscoveryJob;
use App\Jobs\RunSourceScrapeJob;
use App\Jobs\WatchCommonCrawlIndexJob;
use App\Models\ScrapeRun;
use App\Models\User;

class ScrapeDispatcher
{
    public function dispatchAtsDiscovery(string $ats, string $triggeredBy = 'manual', ?int $maxPages = null): ScrapeRun
    {
        $run = ScrapeRun::create([
            'user_id' => null,
            'type' => ScrapeRun::TYPE_DISCOVER_ATS,
            'target' => $ats,
            'status' => ScrapeRun::STATUS_QUEUED,
            'triggered_by' => $triggeredBy,
        ]);

        RunAtsDiscoveryJob::dispatch($ats, $run->id, $maxPages);

        return $run;
    }

    /**
     * @param  array<int, int>|null  $boardIds
     */
    public function dispatchAtsCheck(
        string $ats,
        string $triggeredBy = 'manual',
        bool $allAges = false,
        ?int $limit = null,
        ?array $boardIds = null,
        ?User $user = null,
    ): ScrapeRun {
        $run = ScrapeRun::create([
            'user_id' => $user?->id,
            'type' => ScrapeRun::TYPE_CHECK_ATS,
            'target' => $ats,
            'status' => ScrapeRun::STATUS_QUEUED,
            'triggered_by' => $triggeredBy,
        ]);

        RunAtsCheckJob::dispatch($ats, $run->id, $allAges, $limit, $boardIds);

        return $run;
    }

    public function dispatchSourceScrape(
        string $source,
        string $triggeredBy = 'manual',
        bool $headed = false,
        ?User $user = null,
    ): ScrapeRun {
        $run = ScrapeRun::create([
            'user_id' => $user?->id,
            'type' => ScrapeRun::TYPE_AGGREGATE_SOURCE,
            'target' => $source,
            'status' => ScrapeRun::STATUS_QUEUED,
            'triggered_by' => $triggeredBy,
        ]);

        RunSourceScrapeJob::dispatch($source, $run->id, $headed);

        return $run;
    }

    public function dispatchCommonCrawlIndexWatch(string $triggeredBy = 'schedule', bool $force = false): ScrapeRun
    {
        $run = ScrapeRun::create([
            'user_id' => null,
            'type' => ScrapeRun::TYPE_WATCH_COMMON_CRAWL_INDEX,
            'target' => 'collinfo',
            'status' => ScrapeRun::STATUS_QUEUED,
            'triggered_by' => $triggeredBy,
        ]);

        WatchCommonCrawlIndexJob::dispatch($run->id, $force);

        return $run;
    }
}
