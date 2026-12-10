<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateScraperSettingsRequest;
use App\Models\ScraperSetting;
use App\Support\UsStates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FilterSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        $groups = ['api' => [], 'public_browser' => [], 'auth_browser' => []];
        foreach (config('scraper.sources', []) as $key => $meta) {
            $groups[$meta['group'] ?? 'api'][] = ['key' => $key, 'name' => $meta['name']];
        }

        $settings = ScraperSetting::forUser($request->user());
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
        ]);
    }

    public function update(UpdateScraperSettingsRequest $request): RedirectResponse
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

        return back()->with('success', 'Scraper filter saved. Upcoming scrape runs will use these rules.');
    }
}
