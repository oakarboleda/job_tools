import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import Pagination from '../../Components/Pagination';
import { cardClass, inputClass, secondaryButtonClass, selectClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import type { Board, BoardFilters, BoardSummary, Paginated } from '../../types';

type Props = {
    filters: BoardFilters;
    boards: Paginated<Board>;
    providers: Record<string, string>;
    summary: Record<string, BoardSummary>;
    canManageBoards: boolean;
    canInitiateScrapes: boolean;
};

const EMPTY_SUMMARY: BoardSummary = { total_boards: 0, active_boards: 0, total_open: 0 };

export default function Index({ filters, boards, providers, summary, canManageBoards, canInitiateScrapes }: Props) {
    const [search, setSearch] = useState(filters.search);

    const visit = (next: Partial<BoardFilters>) => {
        router.get('/boards', { ...filters, ...next }, { preserveState: true, preserveScroll: true, replace: true });
    };

    useEffect(() => {
        if (search === filters.search) {
            return;
        }

        const timer = window.setTimeout(() => visit({ search }), 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const toggleBoard = (boardId: number) => {
        router.patch(`/boards/${boardId}/toggle`, {}, { preserveScroll: true });
    };

    const checkBoard = (boardId: number) => {
        router.post(`/boards/${boardId}/check`, {}, { preserveScroll: true });
    };

    const checkProvider = (ats: string) => {
        router.post(`/boards/providers/${ats}/check`, {}, { preserveScroll: true });
    };

    return (
        <AppLayout title="ATS Boards">
            <header className="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-xl font-semibold text-slate-900">ATS boards</h1>
                    <p className="text-sm text-slate-500">
                        Shared board directory
                        {canInitiateScrapes
                            ? '. Admins can re-check boards and mute noisy ones for everyone.'
                            : '. Active boards are scraped daily into your feed.'}
                    </p>
                </div>
            </header>

            <section className="mb-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {Object.entries(providers).map(([ats, label]) => {
                    const stats = summary[ats] ?? EMPTY_SUMMARY;

                    return (
                        <div key={ats} className={`${cardClass} flex flex-col gap-3 p-4`}>
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <p className="font-semibold text-slate-900">{label}</p>
                                    <p className="text-xs text-slate-500">
                                        {stats.active_boards.toLocaleString()} of {stats.total_boards.toLocaleString()}{' '}
                                        boards active · {stats.total_open.toLocaleString()} open jobs
                                    </p>
                                </div>
                                {canInitiateScrapes && (
                                    <button
                                        type="button"
                                        onClick={() => checkProvider(ats)}
                                        className={secondaryButtonClass}
                                    >
                                        Check all
                                    </button>
                                )}
                            </div>
                        </div>
                    );
                })}
            </section>

            <div className="mb-4 grid gap-3 md:grid-cols-[1fr_12rem_12rem]">
                <input
                    type="search"
                    placeholder="Search by slug…"
                    className={inputClass}
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <select
                    className={selectClass}
                    value={filters.ats}
                    onChange={(e) => visit({ ats: e.target.value })}
                    aria-label="ATS provider"
                >
                    <option value="">All providers</option>
                    {Object.entries(providers).map(([ats, label]) => (
                        <option key={ats} value={ats}>
                            {label}
                        </option>
                    ))}
                </select>
                <select
                    className={selectClass}
                    value={filters.active_filter}
                    onChange={(e) => visit({ active_filter: e.target.value })}
                    aria-label="Active filter"
                >
                    <option value="all">All boards</option>
                    <option value="active">Active only</option>
                    <option value="inactive">Muted only</option>
                </select>
            </div>

            <div className={`${cardClass} overflow-hidden`}>
                <table className="min-w-full divide-y divide-slate-200 text-sm">
                    <thead className="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500">
                        <tr>
                            <th className="px-4 py-3">Board</th>
                            <th className="px-4 py-3">Provider</th>
                            <th className="px-4 py-3 text-right">Open jobs</th>
                            <th className="px-4 py-3">Last checked</th>
                            <th className="px-4 py-3">Status</th>
                            <th className="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {boards.data.length === 0 && (
                            <tr>
                                <td colSpan={6} className="px-4 py-10 text-center text-slate-500">
                                    No boards match these filters.
                                </td>
                            </tr>
                        )}

                        {boards.data.map((board) => (
                            <tr key={board.id} className={board.is_active ? '' : 'bg-slate-50 text-slate-500'}>
                                <td className="px-4 py-3">
                                    {board.board_url ? (
                                        <a
                                            href={board.board_url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="font-medium text-slate-900 hover:text-indigo-600"
                                        >
                                            {board.slug}
                                        </a>
                                    ) : (
                                        <span className="font-medium text-slate-900">{board.slug}</span>
                                    )}
                                </td>
                                <td className="px-4 py-3">{providers[board.ats] ?? board.ats}</td>
                                <td className="px-4 py-3 text-right tabular-nums">{board.open_jobs}</td>
                                <td className="px-4 py-3">{board.last_checked_at ?? 'Never'}</td>
                                <td className="px-4 py-3">
                                    <span
                                        className={
                                            board.is_active
                                                ? 'rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700'
                                                : 'rounded-full bg-slate-200 px-2 py-0.5 text-xs font-medium text-slate-600'
                                        }
                                    >
                                        {board.is_active ? 'Active' : 'Muted'}
                                    </span>
                                </td>
                                <td className="px-4 py-3">
                                    <div className="flex justify-end gap-2">
                                        {canInitiateScrapes && (
                                            <button
                                                type="button"
                                                onClick={() => checkBoard(board.id)}
                                                className={secondaryButtonClass}
                                            >
                                                Check
                                            </button>
                                        )}
                                        {canManageBoards && (
                                            <button
                                                type="button"
                                                onClick={() => toggleBoard(board.id)}
                                                className={secondaryButtonClass}
                                            >
                                                {board.is_active ? 'Mute' : 'Unmute'}
                                            </button>
                                        )}
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <div className="mt-4">
                <Pagination paginator={boards} />
            </div>
        </AppLayout>
    );
}
