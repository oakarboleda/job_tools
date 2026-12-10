<?php

use App\Models\AtsBoard;
use App\Models\JobPosting;
use App\Models\ScraperSetting;
use App\Services\ScrapeDispatcher;
use Illuminate\Support\Facades\Schedule;

// Every 4 hours: scan active ATS boards and enabled non-auth sources
Schedule::call(function (ScrapeDispatcher $dispatcher) {
    $activeAts = AtsBoard::query()
        ->where('is_active', true)
        ->distinct()
        ->pluck('ats')
        ->all();

    foreach ($activeAts as $ats) {
        $dispatcher->dispatchAtsCheck($ats, 'schedule');
    }

    $settings = ScraperSetting::current();
    $enabledSources = $settings->enabled_sources ?? [];
    $allSources = config('scraper.sources', []);

    foreach ($enabledSources as $source) {
        if (! isset($allSources[$source])) {
            continue;
        }
        // Skip ats_direct here because per-ATS check jobs already cover it with granular retries
        if ($source === 'ats_direct') {
            continue;
        }
        $dispatcher->dispatchSourceScrape($source, 'schedule');
    }
})->everyFourHours()->name('scraper:periodic-checks');

// Daily at 06:00 UTC on the 1st–7th: watch for a new Common Crawl monthly index.
// When a new index is detected, WatchCommonCrawlIndexJob dispatches ATS discovery.
Schedule::call(function (ScrapeDispatcher $dispatcher) {
    $dispatcher->dispatchCommonCrawlIndexWatch('schedule');
})->dailyAt('06:00')
    ->when(fn () => now('UTC')->day >= 1 && now('UTC')->day <= 7)
    ->name('scraper:watch-common-crawl-index');

// Weekly on Sundays at 03:00 UTC: refresh discovered ATS boards from Common Crawl / registries
Schedule::call(function (ScrapeDispatcher $dispatcher) {
    $discoverable = array_diff(
        array_keys(config('scraper.ats_providers', [])),
        config('scraper.manual_providers', []),
    );

    foreach ($discoverable as $ats) {
        $dispatcher->dispatchAtsDiscovery($ats, 'schedule');
    }
})->weeklyOn(0, '03:00')->name('scraper:weekly-discovery');

// Daily at 02:00 UTC: deactivate postings not seen in 14+ days
Schedule::call(function () {
    JobPosting::query()
        ->where('is_active', true)
        ->where('last_seen_at', '<', now()->subDays(14))
        ->update(['is_active' => false]);
})->dailyAt('02:00')->name('scraper:deactivate-stale');

// Every 5 minutes: record Horizon queue & job metrics snapshots
Schedule::command('horizon:snapshot')->everyFiveMinutes();
