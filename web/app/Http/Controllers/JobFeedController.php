<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateScrapeFiltersRequest;
use App\Models\AtsBoard;
use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\ScraperSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class JobFeedController extends Controller
{
    private const RECENCY = ['all', '24h', '3d', '7d'];

    private const SORTS = ['posted_at_desc', 'posted_at_asc', 'company', 'title'];

    public function index(Request $request): Response
    {
        $settings = ScraperSetting::current();
        $filters = $this->filtersFrom($request, $settings);
        $userId = $request->user()->id;

        $query = JobPosting::query()->where('is_active', true);

        if ($filters['keywords'] !== []) {
            $query->where(function ($outer) use ($filters) {
                foreach ($filters['keywords'] as $keyword) {
                    $needle = '%'.$keyword.'%';
                    $outer->orWhere(function ($q) use ($needle) {
                        $q->where('title', 'like', $needle)
                            ->orWhere('company', 'like', $needle)
                            ->orWhere('location', 'like', $needle)
                            ->orWhere('tags', 'like', $needle);
                    });
                }
            });
        }

        if ($filters['sources'] !== []) {
            $this->applySourceFilter($query, $filters['sources']);
        }

        if ($filters['work_arrangement'] !== '') {
            $query->where('work_arrangement', 'like', '%'.$filters['work_arrangement'].'%');
        }

        if ($filters['recency'] !== 'all') {
            $cutoff = match ($filters['recency']) {
                '24h' => now()->subDay(),
                '3d' => now()->subDays(3),
                '7d' => now()->subDays(7),
            };
            $query->where(function ($q) use ($cutoff) {
                $q->where('posted_at', '>=', $cutoff)
                    ->orWhere(function ($q2) use ($cutoff) {
                        $q2->whereNull('posted_at')->where('first_seen_at', '>=', $cutoff);
                    });
            });
        }

        $excludedStatuses = [];
        if ($filters['hide_dismissed']) {
            $excludedStatuses[] = 'dismissed';
        }
        if ($filters['hide_applied']) {
            $excludedStatuses[] = 'applied';
        }
        if ($excludedStatuses !== []) {
            $query->whereDoesntHave('applications', function ($q) use ($userId, $excludedStatuses) {
                $q->where('user_id', $userId)->whereIn('status', $excludedStatuses);
            });
        }

        match ($filters['sort']) {
            'posted_at_asc' => $query->orderByRaw('COALESCE(posted_at, first_seen_at) ASC'),
            'company' => $query->orderBy('company')->orderBy('title'),
            'title' => $query->orderBy('title'),
            default => $query->orderByRaw('COALESCE(posted_at, first_seen_at) DESC'),
        };

        $jobs = $query->paginate(25)
            ->withQueryString()
            ->through(fn (JobPosting $job) => $this->presentJob($job));

        $applicationStatuses = JobApplication::query()
            ->where('user_id', $userId)
            ->whereIn('job_posting_id', collect($jobs->items())->pluck('id'))
            ->pluck('status', 'job_posting_id')
            ->all();

        $selectedJob = null;
        $selectedStatus = null;
        if ($jobId = $request->integer('job')) {
            $selectedJob = JobPosting::query()->find($jobId);
            if ($selectedJob) {
                $selectedStatus = JobApplication::query()
                    ->where('user_id', $userId)
                    ->where('job_posting_id', $selectedJob->id)
                    ->value('status');
            }
        }

        return Inertia::render('Jobs/Index', [
            'filters' => $filters,
            'jobs' => $jobs,
            'scrapeSources' => $this->scrapeSourceOptions(),
            'stats' => [
                'active_jobs' => JobPosting::query()->where('is_active', true)->count(),
                'remote_jobs' => JobPosting::query()->where('is_active', true)->where('work_arrangement', 'like', '%Remote%')->count(),
                'tracked_jobs' => JobApplication::query()->where('user_id', $userId)->where('status', '!=', 'dismissed')->count(),
                'active_boards' => AtsBoard::query()->where('is_active', true)->count(),
            ],
            'applicationStatuses' => $applicationStatuses,
            'selectedJob' => $selectedJob ? $this->presentJob($selectedJob, withDescription: true) : null,
            'selectedStatus' => $selectedStatus,
            'statuses' => JobApplication::STATUSES,
        ]);
    }

    public function updateScrapeFilters(UpdateScrapeFiltersRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $validSources = array_keys(config('scraper.sources', []));

        ScraperSetting::current()->update([
            'search_keywords' => array_values($data['keywords']),
            'remote_only' => ($data['work_arrangement'] ?? '') === 'remote',
            'max_post_age_days' => ScraperSetting::maxAgeFromRecency($data['recency']),
            'enabled_sources' => array_values(array_intersect($data['enabled_sources'] ?? [], $validSources)),
        ]);

        return back()->with('success', 'Scrape filters saved. Upcoming runs will use these settings.');
    }

    public function prepareResume(Request $request, JobPosting $job): RedirectResponse
    {
        $application = $request->user()->jobApplications()->firstOrCreate(
            ['job_posting_id' => $job->id],
            ['status' => 'saved'],
        );

        return to_route('applications.resume', $application);
    }

    public function setStatus(Request $request, JobPosting $job): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(JobApplication::STATUSES))],
        ]);

        $userId = $request->user()->id;
        $status = $data['status'];
        $existing = JobApplication::query()
            ->where('user_id', $userId)
            ->where('job_posting_id', $job->id)
            ->first();

        // Clicking the active status again clears it, matching the previous Livewire behaviour.
        if ($existing && $existing->status === $status) {
            $existing->delete();

            return back();
        }

        JobApplication::query()->updateOrCreate(
            ['user_id' => $userId, 'job_posting_id' => $job->id],
            [
                'status' => $status,
                'applied_at' => $status === 'applied'
                    ? ($existing?->applied_at ?? now())
                    : $existing?->applied_at,
            ]
        );

        return back();
    }

    /**
     * @return array{
     *     keywords: list<string>,
     *     sources: list<string>,
     *     work_arrangement: string,
     *     recency: string,
     *     sort: string,
     *     hide_dismissed: bool,
     *     hide_applied: bool
     * }
     */
    private function filtersFrom(Request $request, ScraperSetting $settings): array
    {
        $hasScrapeOverrides = $request->query->has('keywords')
            || $request->query->has('search')
            || $request->query->has('sources')
            || $request->query->has('source')
            || $request->query->has('work_arrangement')
            || $request->query->has('recency');

        $keywords = $this->keywordsFromRequest($request);
        $sources = $this->sourcesFromRequest($request);
        $workArrangement = $this->stringParam($request, 'work_arrangement');
        $recency = $this->stringParam($request, 'recency');
        $sort = $this->stringParam($request, 'sort');

        if (! $hasScrapeOverrides) {
            $keywords = $settings->normalizedKeywords();
            $sources = array_values(array_filter(
                $settings->enabled_sources ?? [],
                fn ($key) => is_string($key) && array_key_exists($key, config('scraper.sources', []))
            ));
            $workArrangement = $settings->remote_only ? 'remote' : '';
            $recency = ScraperSetting::recencyFromMaxAge((int) $settings->max_post_age_days);
        } else {
            if ($keywords === [] && ! $request->query->has('keywords') && ! $request->query->has('search')) {
                $keywords = $settings->normalizedKeywords();
            }
            if ($sources === [] && ! $request->query->has('sources') && ! $request->query->has('source')) {
                $sources = array_values(array_filter(
                    $settings->enabled_sources ?? [],
                    fn ($key) => is_string($key) && array_key_exists($key, config('scraper.sources', []))
                ));
            }
            if ($workArrangement === '' && ! $request->query->has('work_arrangement')) {
                $workArrangement = $settings->remote_only ? 'remote' : '';
            }
            if ($recency === '' && ! $request->query->has('recency')) {
                $recency = ScraperSetting::recencyFromMaxAge((int) $settings->max_post_age_days);
            }
        }

        return [
            'keywords' => $keywords,
            'sources' => $sources,
            'work_arrangement' => $workArrangement,
            'recency' => in_array($recency, self::RECENCY, true) ? $recency : 'all',
            'sort' => in_array($sort, self::SORTS, true) ? $sort : 'posted_at_desc',
            'hide_dismissed' => $request->boolean('hide_dismissed', true),
            'hide_applied' => $request->boolean('hide_applied', false),
        ];
    }

    /**
     * @return list<string>
     */
    private function keywordsFromRequest(Request $request): array
    {
        $raw = $request->query('keywords');
        $keywords = [];

        if (is_array($raw)) {
            foreach ($raw as $keyword) {
                if (is_string($keyword) && trim($keyword) !== '') {
                    $keywords[] = trim($keyword);
                }
            }
        } elseif (is_string($raw) && trim($raw) !== '') {
            foreach (preg_split('/\s*,\s*/', $raw) ?: [] as $keyword) {
                if ($keyword !== '') {
                    $keywords[] = $keyword;
                }
            }
        }

        $legacySearch = $this->stringParam($request, 'search');
        if ($legacySearch !== '') {
            $keywords[] = $legacySearch;
        }

        return array_values(array_unique($keywords));
    }

    /**
     * @return list<string>
     */
    private function sourcesFromRequest(Request $request): array
    {
        $valid = array_keys(config('scraper.sources', []));
        $raw = $request->query('sources');
        $sources = [];

        if (is_array($raw)) {
            foreach ($raw as $source) {
                if (is_string($source) && in_array($source, $valid, true)) {
                    $sources[] = $source;
                }
            }
        } elseif (is_string($raw) && $raw !== '') {
            foreach (preg_split('/\s*,\s*/', $raw) ?: [] as $source) {
                if (in_array($source, $valid, true)) {
                    $sources[] = $source;
                }
            }
        }

        $legacy = $this->stringParam($request, 'source');
        if ($legacy !== '' && in_array($legacy, $valid, true)) {
            $sources[] = $legacy;
        }

        return array_values(array_unique($sources));
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<\App\Models\JobPosting>  $query
     * @param  list<string>  $sourceKeys
     */
    private function applySourceFilter($query, array $sourceKeys): void
    {
        $atsProviders = array_keys(config('scraper.ats_providers', []));
        $sourceMeta = config('scraper.sources', []);

        $query->where(function ($outer) use ($sourceKeys, $atsProviders, $sourceMeta) {
            foreach ($sourceKeys as $key) {
                if ($key === 'ats_direct') {
                    $outer->orWhere(function ($q) use ($atsProviders) {
                        $q->whereIn('ats', $atsProviders)
                            ->orWhereIn('source', $atsProviders);
                    });

                    continue;
                }

                $name = (string) ($sourceMeta[$key]['name'] ?? $key);
                $outer->orWhere(function ($q) use ($key, $name) {
                    $q->where('ats', $key)
                        ->orWhere('source', $key)
                        ->orWhere('ats', $name)
                        ->orWhere('source', $name);
                });
            }
        });
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function scrapeSourceOptions(): array
    {
        $options = [];
        foreach (config('scraper.sources', []) as $key => $meta) {
            $options[] = [
                'value' => (string) $key,
                'label' => (string) ($meta['name'] ?? $key),
            ];
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentJob(JobPosting $job, bool $withDescription = false): array
    {
        return [
            'id' => $job->id,
            'title' => $job->title,
            'company' => $job->company,
            'location' => $job->location,
            'work_arrangement' => $job->work_arrangement,
            'source' => $job->source,
            'compensation' => $job->compensation,
            'url' => $job->url,
            'tags' => $job->tags,
            'apply_domain' => $job->apply_domain,
            'posted_at' => $job->posted_at?->toIso8601String(),
            'first_seen_at' => $job->first_seen_at?->toIso8601String(),
            'description' => $withDescription ? $job->description : null,
        ];
    }

    private function stringParam(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }
}
