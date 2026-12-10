<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateScraperSettingsRequest;
use App\Models\ScraperSetting;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class FilterSettingsController extends Controller
{
    public function edit(): Response
    {
        $groups = ['api' => [], 'public_browser' => [], 'auth_browser' => []];
        foreach (config('scraper.sources', []) as $key => $meta) {
            $groups[$meta['group'] ?? 'api'][] = ['key' => $key, 'name' => $meta['name']];
        }

        return Inertia::render('Settings/Index', [
            'settings' => ScraperSetting::current()->toPythonConfig(),
            'defaults' => [
                'title_include_regex' => ScraperSetting::DEFAULT_TITLE_INCLUDE_REGEX,
                'title_exclude_regex' => ScraperSetting::DEFAULT_TITLE_EXCLUDE_REGEX,
            ],
            'groups' => $groups,
        ]);
    }

    public function update(UpdateScraperSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $validSources = array_keys(config('scraper.sources', []));

        ScraperSetting::current()->update([
            'remote_only' => $data['remote_only'],
            'usa_only' => $data['usa_only'],
            'max_post_age_days' => $data['max_post_age_days'],
            'max_workers' => $data['max_workers'],
            'title_include_regex' => trim($data['title_include_regex']),
            'title_exclude_regex' => trim($data['title_exclude_regex']),
            'search_keywords' => array_values($data['search_keywords']),
            'enabled_sources' => array_values(array_intersect($data['enabled_sources'] ?? [], $validSources)),
        ]);

        return back()->with('success', 'Settings saved. Upcoming scrape runs will use these filters.');
    }
}
