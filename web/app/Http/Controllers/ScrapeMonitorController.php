<?php

namespace App\Http\Controllers;

use App\Models\ScrapeRun;
use App\Services\ScrapeDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ScrapeMonitorController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->is_admin, 403);

        $runsQuery = ScrapeRun::query()
            ->select([
                'id', 'user_id', 'type', 'target', 'status', 'triggered_by', 'items_scanned',
                'jobs_found', 'jobs_created', 'started_at', 'finished_at',
                'error_message', 'created_at',
            ])
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if ($user->is_admin) {
                    $q->orWhereNull('user_id');
                }
            })
            ->latest('id')
            ->limit(50);

        $runs = $runsQuery
            ->get()
            ->map(fn (ScrapeRun $run) => $this->presentRun($run))
            ->values()
            ->all();

        $selectedRun = null;
        if ($runId = $request->integer('run')) {
            $run = ScrapeRun::query()
                ->whereKey($runId)
                ->where(function ($q) use ($user) {
                    $q->where('user_id', $user->id);
                    if ($user->is_admin) {
                        $q->orWhereNull('user_id');
                    }
                })
                ->first();
            if ($run) {
                $selectedRun = $this->presentRun($run) + ['output_log' => $run->output_log];
            }
        }

        return Inertia::render('Runs/Index', [
            'runs' => $runs,
            'selectedRun' => $selectedRun,
            'providers' => config('scraper.ats_providers', []),
            'sources' => config('scraper.sources', []),
            'canInitiateScrapes' => (bool) $user->is_admin,
        ]);
    }

    public function atsCheck(Request $request, ScrapeDispatcher $dispatcher): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);

        $data = $request->validate([
            'ats' => ['required', Rule::in(array_keys(config('scraper.ats_providers', [])))],
            'limit' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'all_ages' => ['nullable', 'boolean'],
        ]);

        $run = $dispatcher->dispatchAtsCheck(
            $data['ats'],
            'manual',
            (bool) ($data['all_ages'] ?? false),
            $data['limit'] ?? null,
            null,
            $request->user(),
        );

        return back()->with('success', "Queued ATS Check run #{$run->id} ({$data['ats']}).");
    }

    public function atsDiscovery(Request $request, ScrapeDispatcher $dispatcher): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);

        $data = $request->validate([
            'ats' => ['required', Rule::in(array_keys(config('scraper.ats_providers', [])))],
            'max_pages' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $run = $dispatcher->dispatchAtsDiscovery($data['ats'], 'manual', $data['max_pages'] ?? null);

        return back()->with('success', "Queued ATS Discovery run #{$run->id} ({$data['ats']}).");
    }

    public function source(Request $request, ScrapeDispatcher $dispatcher): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);

        $data = $request->validate([
            'source' => ['required', Rule::in(array_keys(config('scraper.sources', [])))],
            'headed' => ['sometimes', 'boolean'],
        ]);

        $source = $data['source'];
        $requiresBrowser = (bool) config("scraper.sources.{$source}.requires_browser", false);
        $headed = $requiresBrowser ? $request->boolean('headed', true) : false;

        $run = $dispatcher->dispatchSourceScrape($source, 'manual', $headed, $request->user());

        $suffix = $headed ? ' with a visible browser' : '';

        return back()->with('success', "Queued Source Scrape run #{$run->id} ({$source}){$suffix}.");
    }

    /**
     * @return array<string, mixed>
     */
    private function presentRun(ScrapeRun $run): array
    {
        return [
            'id' => $run->id,
            'type' => $run->type,
            'target' => $run->target,
            'status' => $run->status,
            'triggered_by' => $run->triggered_by,
            'items_scanned' => $run->items_scanned,
            'jobs_found' => $run->jobs_found,
            'jobs_created' => $run->jobs_created,
            'duration_seconds' => $run->durationSeconds(),
            'created_ago' => $run->created_at?->diffForHumans(),
            'error_message' => $run->error_message,
            'is_system' => $run->user_id === null,
        ];
    }
}
