<?php

namespace App\Http\Controllers;

use App\Models\JobApplication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ApplicationTrackerController extends Controller
{
    public function index(Request $request): Response
    {
        $userId = $request->user()->id;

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
            ->with('jobPosting')
            ->where('user_id', $userId)
            ->latest('updated_at');

        if ($statusFilter === 'all') {
            $query->where('status', '!=', 'dismissed');
        } else {
            $query->where('status', $statusFilter);
        }

        $applications = $query->get()->map(fn (JobApplication $app) => [
            'id' => $app->id,
            'status' => $app->status,
            'interest' => $app->interest,
            'notes' => $app->notes,
            'resume_version' => $app->resume_version,
            'resume_url' => $app->resume_url,
            'applied_at' => $app->applied_at?->toIso8601String(),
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
            'applications' => $applications,
        ]);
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
