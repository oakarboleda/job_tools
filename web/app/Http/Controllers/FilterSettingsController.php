<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateScraperSettingsRequest;
use App\Models\AtsBoard;
use App\Models\ScrapeRun;
use App\Models\ScraperSetting;
use App\Models\User;
use App\Services\ScrapeDispatcher;
use App\Support\UsStates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FilterSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $groups = ['api' => [], 'public_browser' => [], 'auth_browser' => []];
        foreach (config('scraper.sources', []) as $key => $meta) {
            $groups[$meta['group'] ?? 'api'][] = ['key' => $key, 'name' => $meta['name']];
        }

        $settings = ScraperSetting::forUser($user);
        $config = $settings->toPythonConfig();

        return Inertia::render('Settings/Index', [
            'settings' => $config,
            'defaults' => [
                'search_keywords' => ScraperSetting::DEFAULT_SEARCH_KEYWORDS,
                'title_include_keywords' => ScraperSetting::DEFAULT_TITLE_INCLUDE_KEYWORDS,
                'title_exclude_keywords' => ScraperSetting::DEFAULT_TITLE_EXCLUDE_KEYWORDS,
            ],
            'groups' => $groups,
            'states' => UsStates::all(),
            'workArrangementOptions' => ScraperSetting::WORK_ARRANGEMENTS,
            'canStartFirstAtsScrape' => $user->canStartFirstAtsScrape(),
            'firstScrapeProgress' => $this->firstScrapeProgress($user),
        ]);
    }

    public function update(UpdateScraperSettingsRequest $request): RedirectResponse
    {
        $this->persistSettings($request);

        return back()->with('success', 'Scraper filter saved. Upcoming scrape runs will use these rules.');
    }

    public function startFirstScrape(
        UpdateScraperSettingsRequest $request,
        ScrapeDispatcher $dispatcher,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user->canStartFirstAtsScrape(), 403);

        $this->persistSettings($request);

        $targets = AtsBoard::query()
            ->where('is_active', true)
            ->distinct()
            ->orderBy('ats')
            ->pluck('ats')
            ->all();

        if ($targets === []) {
            $targets = array_keys(config('scraper.ats_providers', []));
        }

        $runs = [];
        foreach ($targets as $ats) {
            $runs[] = $dispatcher->dispatchAtsCheck(
                $ats,
                'first_scrape',
                false,
                null,
                null,
                $user,
            );
        }

        $count = count($runs);

        return redirect()
            ->route('settings.index')
            ->with('success', $count === 0
                ? 'Filters saved, but no ATS providers were available to scrape yet.'
                : "Filters saved. Your one-time ATS scrape queued {$count} provider ".($count === 1 ? 'run' : 'runs').'.');
    }

    private function persistSettings(UpdateScraperSettingsRequest $request): void
    {
        $data = $request->validated();
        $validSources = array_keys(config('scraper.sources', []));
        $searchKeywords = array_values($data['search_keywords'] ?? []);
        $titleInclude = array_values($data['title_include_keywords'] ?? []);
        $titleExclude = array_values($data['title_exclude_keywords'] ?? []);
        $location = ScraperSetting::locationFieldsFromForm(
            (string) ($data['location_code'] ?? ''),
            $data['work_arrangements'],
        );

        ScraperSetting::forUser($request->user())->update([
            ...$location,
            'max_post_age_days' => $data['max_post_age_days'],
            'max_workers' => $data['max_workers'],
            'search_keywords' => $searchKeywords,
            'title_include_keywords' => $titleInclude,
            'title_exclude_keywords' => $titleExclude,
            'title_include_regex' => ScraperSetting::keywordsToRegex($titleInclude),
            'title_exclude_regex' => ScraperSetting::keywordsToRegex($titleExclude) ?? '(?!)',
            'enabled_sources' => array_values(array_intersect($data['enabled_sources'] ?? [], $validSources)),
        ]);
    }

    /**
     * @return array{total: int, completed: int, running: int, queued: int, failed: int, percent: int, done: bool, jobs_found: int}|null
     */
    private function firstScrapeProgress(User $user): ?array
    {
        $runs = ScrapeRun::query()
            ->where('user_id', $user->id)
            ->where('type', ScrapeRun::TYPE_CHECK_ATS)
            ->where('triggered_by', 'first_scrape')
            ->get(['status', 'jobs_found']);

        if ($runs->isEmpty()) {
            return null;
        }

        $total = $runs->count();
        $completed = $runs->where('status', ScrapeRun::STATUS_COMPLETED)->count();
        $failed = $runs->where('status', ScrapeRun::STATUS_FAILED)->count();
        $running = $runs->where('status', ScrapeRun::STATUS_RUNNING)->count();
        $queued = $runs->where('status', ScrapeRun::STATUS_QUEUED)->count();
        $finished = $completed + $failed;

        return [
            'total' => $total,
            'completed' => $completed,
            'running' => $running,
            'queued' => $queued,
            'failed' => $failed,
            'percent' => $total > 0 ? (int) round(($finished / $total) * 100) : 0,
            'done' => $finished >= $total,
            'jobs_found' => (int) $runs->sum('jobs_found'),
        ];
    }
}
