<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use App\Models\JobPosting;
use App\Models\TrackerCell;
use App\Models\TrackerColumn;
use App\Models\UserJobMatch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ApplicationTrackerController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $userId = $user->id;

        $requested = $request->query('status', 'all');
        $statusFilter = is_string($requested)
            && ($requested === 'all' || array_key_exists($requested, JobApplication::STATUSES))
                ? $requested
                : 'all';

        $counts = JobApplication::query()
            ->where('user_id', $userId)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total)
            ->all();

        $query = JobApplication::query()
            ->with(['jobPosting', 'trackerCells'])
            ->where('user_id', $userId)
            ->latest('updated_at');

        if ($statusFilter === 'all') {
            $query->where('status', '!=', 'dismissed');
        } else {
            $query->where('status', $statusFilter);
        }

        $columns = $user->trackerColumns()
            ->get(['id', 'name', 'position'])
            ->map(fn (TrackerColumn $column) => [
                'id' => $column->id,
                'name' => $column->name,
                'position' => $column->position,
            ])
            ->values()
            ->all();

        $applications = $query->get()->map(fn (JobApplication $app) => [
            'id' => $app->id,
            'status' => $app->status,
            'interest' => $app->interest,
            'notes' => $app->notes,
            'resume_version' => $app->resume_version,
            'resume_url' => $app->resume_url,
            'applied_at' => $app->applied_at?->toIso8601String(),
            'cells' => $app->trackerCells
                ->mapWithKeys(fn (TrackerCell $cell) => [(string) $cell->tracker_column_id => $cell->value])
                ->all(),
            'job' => [
                'id' => $app->jobPosting->id,
                'title' => $app->jobPosting->title,
                'company' => $app->jobPosting->company,
                'location' => $app->jobPosting->location,
                'source' => $app->jobPosting->source,
                'url' => $app->jobPosting->url,
            ],
        ])->values()->all();

        return Inertia::render('Tracker/Index', [
            'statusFilter' => $statusFilter,
            'counts' => $counts,
            'statuses' => JobApplication::STATUSES,
            'columns' => $columns,
            'applications' => $applications,
        ]);
    }

    public function storeRow(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:500'],
            'company' => ['required', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:500'],
            'status' => ['nullable', Rule::in(array_keys(JobApplication::STATUSES))],
            'notes' => ['nullable', 'string', 'max:5000'],
            'url' => ['nullable', 'url', 'max:2000'],
        ]);

        $status = $data['status'] ?? 'saved';
        $url = trim((string) ($data['url'] ?? ''));
        if ($url === '') {
            $url = 'careersift://manual/'.Str::uuid()->toString();
        }

        $posting = JobPosting::create([
            'source' => 'manual',
            'ats' => 'manual',
            'title' => trim($data['title']),
            'company' => trim($data['company']),
            'url' => $url,
            'url_hash' => JobPosting::hashUrl($url),
            'location' => trim((string) ($data['location'] ?? '')) ?: null,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
            'is_active' => true,
        ]);

        UserJobMatch::recordForUser($request->user()->id, [(int) $posting->id]);

        JobApplication::create([
            'user_id' => $request->user()->id,
            'job_posting_id' => $posting->id,
            'status' => $status,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'applied_at' => $status === 'applied' ? now() : null,
        ]);

        return back();
    }

    public function updateJob(Request $request, JobApplication $application): RedirectResponse
    {
        $this->ensureOwner($request, $application);

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:500'],
            'company' => ['sometimes', 'required', 'string', 'max:255'],
            'location' => ['sometimes', 'nullable', 'string', 'max:500'],
            'url' => ['sometimes', 'nullable', 'url', 'max:2000'],
        ]);

        $posting = $application->jobPosting;
        $updates = [];

        if (array_key_exists('title', $data)) {
            $updates['title'] = trim($data['title']);
        }
        if (array_key_exists('company', $data)) {
            $updates['company'] = trim($data['company']);
        }
        if (array_key_exists('location', $data)) {
            $updates['location'] = trim((string) ($data['location'] ?? '')) ?: null;
        }
        if (array_key_exists('url', $data) && filled($data['url'])) {
            $url = trim((string) $data['url']);
            $updates['url'] = $url;
            $updates['url_hash'] = JobPosting::hashUrl($url);
        }

        if ($updates !== []) {
            $posting->update($updates);
        }

        return back();
    }

    public function storeColumn(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $userId = $request->user()->id;
        $name = trim($data['name']);

        $nextPosition = (int) TrackerColumn::query()
            ->where('user_id', $userId)
            ->max('position') + 1;

        TrackerColumn::create([
            'user_id' => $userId,
            'name' => $name,
            'position' => $nextPosition,
        ]);

        return back();
    }

    public function updateColumn(Request $request, TrackerColumn $column): RedirectResponse
    {
        abort_unless($column->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
        ]);

        $column->update([
            'name' => trim($data['name']),
        ]);

        return back();
    }

    public function destroyColumn(Request $request, TrackerColumn $column): RedirectResponse
    {
        abort_unless($column->user_id === $request->user()->id, 403);

        $column->delete();

        return back();
    }

    public function updateCell(Request $request, JobApplication $application, TrackerColumn $column): RedirectResponse
    {
        $this->ensureOwner($request, $application);
        abort_unless($column->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'value' => ['nullable', 'string', 'max:5000'],
        ]);

        $value = trim((string) ($data['value'] ?? ''));

        TrackerCell::query()->updateOrCreate(
            [
                'job_application_id' => $application->id,
                'tracker_column_id' => $column->id,
            ],
            [
                'value' => $value === '' ? null : $value,
            ],
        );

        return back();
    }

    public function updateStatus(Request $request, JobApplication $application): RedirectResponse
    {
        $this->ensureOwner($request, $application);

        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(JobApplication::STATUSES))],
        ]);

        $application->update([
            'status' => $data['status'],
            'applied_at' => $data['status'] === 'applied' && ! $application->applied_at
                ? now()
                : $application->applied_at,
        ]);

        return back();
    }

    public function updateNotes(Request $request, JobApplication $application): RedirectResponse
    {
        $this->ensureOwner($request, $application);

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $application->update([
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ]);

        return back();
    }

    public function destroy(Request $request, JobApplication $application): RedirectResponse
    {
        $this->ensureOwner($request, $application);

        $application->delete();

        return back();
    }

    private function ensureOwner(Request $request, JobApplication $application): void
    {
        abort_unless($application->user_id === $request->user()->id, 403);
    }
}
