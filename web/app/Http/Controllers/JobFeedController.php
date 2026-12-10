<?php

namespace App\Http\Controllers;

use App\Models\AtsBoard;
use App\Models\JobApplication;
use App\Models\JobPosting;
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
        $filters = $this->filtersFrom($request);
        $userId = $request->user()->id;

        $query = JobPosting::query()
            ->where('is_active', true)
            ->whereHas('matches', fn ($q) => $q->where('user_id', $userId));

        if ($filters['search'] !== '') {
            $needle = '%'.$filters['search'].'%';
            $query->where(function ($q) use ($needle) {
                $q->where('title', 'like', $needle)
                    ->orWhere('company', 'like', $needle)
                    ->orWhere('location', 'like', $needle)
                    ->orWhere('tags', 'like', $needle);
            });
        }

        if ($filters['source'] !== '') {
            $query->where(function ($q) use ($filters) {
                $q->where('ats', $filters['source'])
                    ->orWhere('source', $filters['source']);
            });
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
            $selectedJob = JobPosting::query()
                ->whereKey($jobId)
                ->whereHas('matches', fn ($q) => $q->where('user_id', $userId))
                ->first();
            if ($selectedJob) {
                $selectedStatus = JobApplication::query()
                    ->where('user_id', $userId)
                    ->where('job_posting_id', $selectedJob->id)
                    ->value('status');
            }
        }

        $matchedActive = JobPosting::query()
            ->where('is_active', true)
            ->whereHas('matches', fn ($q) => $q->where('user_id', $userId));

        return Inertia::render('Jobs/Index', [
            'filters' => $filters,
            'jobs' => $jobs,
            'sources' => $this->sourceOptions($userId),
            'stats' => [
                'active_jobs' => (clone $matchedActive)->count(),
                'remote_jobs' => (clone $matchedActive)->where('work_arrangement', 'like', '%Remote%')->count(),
                'tracked_jobs' => JobApplication::query()->where('user_id', $userId)->where('status', '!=', 'dismissed')->count(),
                'active_boards' => AtsBoard::query()->where('is_active', true)->count(),
            ],
            'applicationStatuses' => $applicationStatuses,
            'selectedJob' => $selectedJob ? $this->presentJob($selectedJob, withDescription: true) : null,
            'selectedStatus' => $selectedStatus,
            'statuses' => JobApplication::STATUSES,
        ]);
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
     * @return array{search: string, source: string, work_arrangement: string, recency: string, sort: string, hide_dismissed: bool, hide_applied: bool}
     */
    private function filtersFrom(Request $request): array
    {
        $recency = $this->stringParam($request, 'recency');
        $sort = $this->stringParam($request, 'sort');

        return [
            'search' => $this->stringParam($request, 'search'),
            'source' => $this->stringParam($request, 'source'),
            'work_arrangement' => $this->stringParam($request, 'work_arrangement'),
            'recency' => in_array($recency, self::RECENCY, true) ? $recency : 'all',
            'sort' => in_array($sort, self::SORTS, true) ? $sort : 'posted_at_desc',
            'hide_dismissed' => $request->boolean('hide_dismissed', true),
            'hide_applied' => $request->boolean('hide_applied', false),
        ];
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function sourceOptions(int $userId): array
    {
        return JobPosting::query()
            ->where('is_active', true)
            ->whereHas('matches', fn ($q) => $q->where('user_id', $userId))
            ->selectRaw('COALESCE(ats, source) as value, source')
            ->distinct()
            ->orderBy('source')
            ->get()
            ->map(fn ($row) => ['value' => (string) $row->value, 'label' => (string) $row->source])
            ->values()
            ->all();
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
