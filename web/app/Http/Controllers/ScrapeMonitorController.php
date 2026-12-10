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

        $providers = array_keys(config('scraper.ats_providers', []));
        $data = $request->validate([
            'ats' => ['required', Rule::in(array_merge(['all'], $providers))],
            'limit' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'all_ages' => ['nullable', 'boolean'],
        ]);

        $targets = $data['ats'] === 'all' ? $providers : [$data['ats']];
        $runs = [];
        foreach ($targets as $ats) {
            $runs[] = $dispatcher->dispatchAtsCheck(
                $ats,
                'manual',
                (bool) ($data['all_ages'] ?? false),
                $data['limit'] ?? null,
                null,
                $request->user(),
            );
        }

        return back()->with('success', $this->queuedMessage('ATS Check', $runs, $data['ats']));
    }

    public function atsDiscovery(Request $request, ScrapeDispatcher $dispatcher): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);

        $providers = array_keys(config('scraper.ats_providers', []));
        $data = $request->validate([
            'ats' => ['required', Rule::in(array_merge(['all'], $providers))],
            'max_pages' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $targets = $data['ats'] === 'all'
            ? array_values(array_diff($providers, config('scraper.manual_providers', [])))
            : [$data['ats']];

        $runs = [];
        foreach ($targets as $ats) {
            $runs[] = $dispatcher->dispatchAtsDiscovery($ats, 'manual', $data['max_pages'] ?? null);
        }

        return back()->with('success', $this->queuedMessage('ATS Discovery', $runs, $data['ats']));
    }

    public function source(Request $request, ScrapeDispatcher $dispatcher): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);

        $sources = array_keys(config('scraper.sources', []));
        $data = $request->validate([
            'source' => ['required', Rule::in(array_merge(['all'], $sources))],
            'headed' => ['sometimes', 'boolean'],
        ]);

        $targets = $data['source'] === 'all' ? $sources : [$data['source']];
        $runs = [];
        foreach ($targets as $source) {
            $requiresBrowser = (bool) config("scraper.sources.{$source}.requires_browser", false);
            // Bulk "all" scrapes stay headless for browser sources unless headed is forced.
            $headed = $requiresBrowser
                ? ($data['source'] === 'all' ? $request->boolean('headed', false) : $request->boolean('headed', true))
                : false;

            $runs[] = $dispatcher->dispatchSourceScrape($source, 'manual', $headed, $request->user());
        }

        $suffix = count($runs) === 1 && ($runs[0]->target ?? null)
            && (bool) config("scraper.sources.{$runs[0]->target}.requires_browser", false)
            && $request->boolean('headed', true)
                ? ' with a visible browser'
                : '';

        return back()->with('success', $this->queuedMessage('Source Scrape', $runs, $data['source']).$suffix);
    }

    /**
     * @param  list<ScrapeRun>  $runs
     */
    private function queuedMessage(string $label, array $runs, string $requested): string
    {
        if ($runs === []) {
            return "No {$label} runs were queued.";
        }

        if (count($runs) === 1) {
            $run = $runs[0];

            return "Queued {$label} run #{$run->id} ({$run->target}).";
        }

        $ids = collect($runs)->pluck('id')->implode(', #');

        return "Queued ".count($runs)." {$label} runs for {$requested}: #{$ids}.";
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
