<?php

use App\Models\AtsBoard;
use App\Models\JobPosting;
use App\Models\ScraperSetting;
use App\Models\User;
use App\Services\ScrapeDispatcher;
use Illuminate\Support\Facades\Schedule;

// Daily: each user gets one ATS check per active provider (fills their own feed).
// Admins can also kick off scrapes manually from the UI.
Schedule::call(function (ScrapeDispatcher $dispatcher) {
    $activeAts = AtsBoard::query()
        ->where('is_active', true)
        ->distinct()
        ->pluck('ats')
        ->all();

    $allSources = config('scraper.sources', []);

    User::query()
        ->whereHas('scraperSetting')
        ->orderBy('id')
        ->each(function (User $user) use ($dispatcher, $activeAts, $allSources) {
            foreach ($activeAts as $ats) {
                $dispatcher->dispatchAtsCheck($ats, 'schedule', user: $user);
            }

            // Enabled non-ATS sources still run daily with the user's filters.
            $enabledSources = ScraperSetting::forUser($user)->enabled_sources ?? [];
            foreach ($enabledSources as $source) {
                if (! isset($allSources[$source]) || $source === 'ats_direct') {
                    continue;
                }
                $dispatcher->dispatchSourceScrape($source, 'schedule', user: $user);
            }
        });
})->dailyAt('04:00')->name('scraper:daily-user-checks');

// Daily at 06:00 UTC on the 1st–7th: watch for a new Common Crawl monthly index.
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

Schedule::command('horizon:snapshot')->everyFiveMinutes();
