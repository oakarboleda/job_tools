<?php

namespace App\Http\Controllers;

use App\Models\AtsBoard;
use App\Services\ScrapeDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BoardDirectoryController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $this->stringParam($request, 'search');
        $ats = $this->stringParam($request, 'ats');
        $activeFilter = $this->stringParam($request, 'active_filter');
        if (! in_array($activeFilter, ['all', 'active', 'inactive'], true)) {
            $activeFilter = 'all';
        }

        $query = AtsBoard::query();

        if ($search !== '') {
            $query->where('slug', 'like', '%'.$search.'%');
        }

        if ($ats !== '') {
            $query->where('ats', $ats);
        }

        if ($activeFilter === 'active') {
            $query->where('is_active', true);
        } elseif ($activeFilter === 'inactive') {
            $query->where('is_active', false);
        }

        $boards = $query
            ->orderByDesc('open_jobs')
            ->orderBy('slug')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (AtsBoard $board) => [
                'id' => $board->id,
                'ats' => $board->ats,
                'slug' => $board->slug,
                'board_url' => $board->board_url,
                'open_jobs' => $board->open_jobs,
                'is_active' => $board->is_active,
                'last_checked_at' => $board->last_checked_at?->diffForHumans(),
            ]);

        // CASE expression instead of `is_active = 1` so the query also works on Postgres booleans.
        $summary = AtsBoard::query()
            ->selectRaw('ats, count(*) as total_boards, sum(case when is_active then 1 else 0 end) as active_boards, sum(open_jobs) as total_open')
            ->groupBy('ats')
            ->get()
            ->mapWithKeys(fn ($row) => [
                $row->ats => [
                    'total_boards' => (int) $row->total_boards,
                    'active_boards' => (int) $row->active_boards,
                    'total_open' => (int) $row->total_open,
                ],
            ])
            ->all();

        return Inertia::render('Boards/Index', [
            'filters' => [
                'search' => $search,
                'ats' => $ats,
                'active_filter' => $activeFilter,
            ],
            'boards' => $boards,
            'providers' => config('scraper.ats_providers', []),
            'summary' => $summary,
            'canManageBoards' => (bool) $request->user()->is_admin,
            'canInitiateScrapes' => (bool) $request->user()->is_admin,
        ]);
    }

    public function toggle(Request $request, AtsBoard $board): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);

        $board->update(['is_active' => ! $board->is_active]);

        return back();
    }

    public function checkBoard(Request $request, AtsBoard $board, ScrapeDispatcher $dispatcher): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);

        $run = $dispatcher->dispatchAtsCheck(
            $board->ats,
            'manual',
            false,
            null,
            [$board->id],
            $request->user(),
        );

        return back()->with('success', "Queued ATS check run #{$run->id} for {$board->ats}/{$board->slug}.");
    }

    public function checkProvider(Request $request, string $ats, ScrapeDispatcher $dispatcher): RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        abort_unless(array_key_exists($ats, config('scraper.ats_providers', [])), 404);

        $run = $dispatcher->dispatchAtsCheck($ats, 'manual', user: $request->user());

        return back()->with('success', "Queued full ATS check run #{$run->id} for {$ats}.");
    }

    private function stringParam(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim($value) : '';
    }
}
