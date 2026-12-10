import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import FirstScrapeSetupModal from '../../Components/FirstScrapeSetupModal';
import Pagination from '../../Components/Pagination';
import { formatDateTime, timeAgo } from '../../Components/format';
import {
    cardClass,
    dangerButtonClass,
    inputClass,
    primaryButtonClass,
    secondaryButtonClass,
    selectClass,
} from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import type { JobDetail, JobFilters, JobStats, JobSummary, Option, Paginated, SharedProps } from '../../types';

const FIRST_SCRAPE_MODAL_KEY = 'careersift:first-scrape-modal-dismissed';

type Props = {
    filters: JobFilters;
    jobs: Paginated<JobSummary>;
    sources: Option[];
    stats: JobStats;
    applicationStatuses: Record<string, string>;
    selectedJob: JobDetail | null;
    selectedStatus: string | null;
    statuses: Record<string, string>;
};

const RECENCY_OPTIONS = [
    { value: 'all', label: 'Any time' },
    { value: '24h', label: 'Last 24 hours' },
    { value: '3d', label: 'Last 3 days' },
    { value: '7d', label: 'Last 7 days' },
];

const SORT_OPTIONS = [
    { value: 'posted_at_desc', label: 'Newest first' },
    { value: 'posted_at_asc', label: 'Oldest first' },
    { value: 'company', label: 'Company A–Z' },
    { value: 'title', label: 'Title A–Z' },
];

const ARRANGEMENT_OPTIONS = [
    { value: '', label: 'Any arrangement' },
    { value: 'remote', label: 'Remote' },
    { value: 'hybrid', label: 'Hybrid' },
    { value: 'onsite', label: 'On-site' },
];

export default function Index({
    filters,
    jobs,
    sources,
    stats,
    applicationStatuses,
    selectedJob,
    selectedStatus,
    statuses,
}: Props) {
    const { auth } = usePage<SharedProps>().props;
    const isAdmin = Boolean(auth.user?.is_admin);
    const canStartFirstAtsScrape = Boolean(auth.can?.startFirstAtsScrape);
    const [search, setSearch] = useState(filters.search);
    const [showFirstScrapeModal, setShowFirstScrapeModal] = useState(false);

    useEffect(() => {
        if (!canStartFirstAtsScrape) {
            setShowFirstScrapeModal(false);
            return;
        }

        try {
            if (window.sessionStorage.getItem(FIRST_SCRAPE_MODAL_KEY) === '1') {
                return;
            }
        } catch {
            // sessionStorage may be unavailable; still show the modal.
        }

        setShowFirstScrapeModal(true);
    }, [canStartFirstAtsScrape]);

    const dismissFirstScrapeModal = () => {
        try {
            window.sessionStorage.setItem(FIRST_SCRAPE_MODAL_KEY, '1');
        } catch {
            // Ignore storage failures.
        }
        setShowFirstScrapeModal(false);
    };

    // `job` keeps the detail drawer open while filters change; pass undefined to close it.
    const visit = (next: Partial<JobFilters>, job?: number) => {
        const query: Record<string, string | number | boolean> = { ...filters, ...next };

        if (job !== undefined) {
            query.job = job;
        }

        router.get('/jobs', query, { preserveState: true, preserveScroll: true, replace: true });
    };

    const keepJob = selectedJob?.id;

    useEffect(() => {
        if (search === filters.search) {
            return;
        }

        const timer = window.setTimeout(() => visit({ search }, keepJob), 300);

        return () => window.clearTimeout(timer);
    }, [search]);

    const setStatus = (jobId: number, status: string) => {
        router.post(`/jobs/${jobId}/status`, { status }, { preserveScroll: true, preserveState: true });
    };

    const statusButtons = (job: { id: number }, currentStatus: string | undefined) => (
        <div className="flex flex-wrap gap-1.5">
            {(['saved', 'applied', 'dismissed'] as const).map((status) => {
                const active = currentStatus === status;

                return (
                    <button
                        key={status}
                        type="button"
                        onClick={() => setStatus(job.id, status)}
                        className={
                            active
                                ? 'cursor-pointer rounded-md bg-indigo-600 px-2.5 py-1 text-xs font-medium text-white'
                                : 'cursor-pointer rounded-md border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50'
                        }
                        title={active ? 'Click again to clear' : `Mark as ${statuses[status]}`}
                    >
                        {statuses[status]}
                    </button>
                );
            })}
        </div>
    );

    const resetFilters = () => {
        router.get('/jobs', {}, { preserveState: true, replace: true });
    };

    return (
        <AppLayout title="Job Feed">
            <FirstScrapeSetupModal open={showFirstScrapeModal} onDismiss={dismissFirstScrapeModal} />

            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-slate-500">
                    Browse jobs already found by scrapes. Change what gets collected on{' '}
                    <Link href="/settings" className="font-medium text-indigo-600 hover:text-indigo-500">
                        Scraper Filter
                    </Link>
                    .
                </p>
                {canStartFirstAtsScrape && !showFirstScrapeModal && (
                    <button
                        type="button"
                        className={secondaryButtonClass}
                        onClick={() => {
                            try {
                                window.sessionStorage.removeItem(FIRST_SCRAPE_MODAL_KEY);
                            } catch {
                                // Ignore storage failures.
                            }
                            setShowFirstScrapeModal(true);
                        }}
                    >
                        Start first ATS scrape
                    </button>
                )}
            </div>

            <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
                {[
                    { label: 'Active jobs', value: stats.active_jobs },
                    { label: 'Remote', value: stats.remote_jobs },
                    { label: 'Tracked', value: stats.tracked_jobs },
                    { label: 'Active boards', value: stats.active_boards },
                ].map((card) => (
                    <div key={card.label} className={`${cardClass} p-4`}>
                        <p className="text-xs font-medium uppercase tracking-wide text-slate-500">{card.label}</p>
                        <p className="mt-1 text-2xl font-semibold text-slate-900">{card.value.toLocaleString()}</p>
                    </div>
                ))}
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-[18rem_1fr]">
                <aside className={`${cardClass} h-fit space-y-4 p-4`}>
                    <p className="text-xs font-medium uppercase tracking-wide text-slate-500">Browse filters</p>

                    <div>
                        <label htmlFor="search" className="mb-1 block text-xs font-medium text-slate-600">
                            Search
                        </label>
                        <input
                            id="search"
                            type="search"
                            placeholder="Title, company, location…"
                            className={inputClass}
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                    </div>

                    <div>
                        <label htmlFor="source" className="mb-1 block text-xs font-medium text-slate-600">
                            Source
                        </label>
                        <select
                            id="source"
                            className={selectClass}
                            value={filters.source}
                            onChange={(e) => visit({ source: e.target.value }, keepJob)}
                        >
                            <option value="">All sources</option>
                            {sources.map((source) => (
                                <option key={source.value} value={source.value}>
                                    {source.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="work_arrangement" className="mb-1 block text-xs font-medium text-slate-600">
                            Work arrangement
                        </label>
                        <select
                            id="work_arrangement"
                            className={selectClass}
                            value={filters.work_arrangement}
                            onChange={(e) => visit({ work_arrangement: e.target.value }, keepJob)}
                        >
                            {ARRANGEMENT_OPTIONS.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="recency" className="mb-1 block text-xs font-medium text-slate-600">
                            Posted
                        </label>
                        <select
                            id="recency"
                            className={selectClass}
                            value={filters.recency}
                            onChange={(e) => visit({ recency: e.target.value }, keepJob)}
                        >
                            {RECENCY_OPTIONS.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="sort" className="mb-1 block text-xs font-medium text-slate-600">
                            Sort by
                        </label>
                        <select
                            id="sort"
                            className={selectClass}
                            value={filters.sort}
                            onChange={(e) => visit({ sort: e.target.value }, keepJob)}
                        >
                            {SORT_OPTIONS.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="space-y-2 text-sm text-slate-700">
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300"
                                checked={filters.hide_dismissed}
                                onChange={(e) => visit({ hide_dismissed: e.target.checked }, keepJob)}
                            />
                            Hide dismissed
                        </label>
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300"
                                checked={filters.hide_applied}
                                onChange={(e) => visit({ hide_applied: e.target.checked }, keepJob)}
                            />
                            Hide applied
                        </label>
                    </div>

                    <button type="button" onClick={resetFilters} className={`${secondaryButtonClass} w-full`}>
                        Reset browse filters
                    </button>
                </aside>

                <section className="space-y-4">
                    <div className="flex items-center justify-between text-sm text-slate-500">
                        <span>{jobs.total.toLocaleString()} matching jobs</span>
                    </div>

                    {jobs.data.length === 0 && (
                        <div className={`${cardClass} space-y-3 p-10 text-center text-sm text-slate-500`}>
                            <p>No jobs match these browse filters yet.</p>
                            <p>
                                Set what to collect on{' '}
                                <Link href="/settings" className="font-medium text-indigo-600 hover:text-indigo-500">
                                    Scraper Filter
                                </Link>
                                {isAdmin ? (
                                    <>
                                        , then run a scrape from the{' '}
                                        <Link href="/runs" className="font-medium text-indigo-600 hover:text-indigo-500">
                                            Scrape Monitor
                                        </Link>
                                    </>
                                ) : (
                                    '. Matching jobs appear after the daily ATS scrape'
                                )}
                                .
                            </p>
                        </div>
                    )}

                    {jobs.data.map((job) => {
                        const currentStatus = applicationStatuses[job.id];
                        const posted = timeAgo(job.posted_at ?? job.first_seen_at);
                        const isSelected = selectedJob?.id === job.id;

                        return (
                            <article
                                key={job.id}
                                className={`${cardClass} p-4 transition ${isSelected ? 'ring-2 ring-indigo-500' : ''}`}
                            >
                                <div className="flex flex-wrap items-start justify-between gap-3">
                                    <div className="min-w-0 flex-1">
                                        <button
                                            type="button"
                                            onClick={() => visit({}, job.id)}
                                            className="cursor-pointer text-left text-base font-semibold text-slate-900 hover:text-indigo-600"
                                        >
                                            {job.title}
                                        </button>
                                        <p className="text-sm text-slate-600">
                                            {job.company}
                                            {job.location ? ` · ${job.location}` : ''}
                                        </p>
                                        <div className="mt-2 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                            <span className="rounded bg-slate-100 px-2 py-0.5 font-medium text-slate-700">
                                                {job.source}
                                            </span>
                                            {job.work_arrangement && (
                                                <span className="rounded bg-emerald-50 px-2 py-0.5 text-emerald-700">
                                                    {job.work_arrangement}
                                                </span>
                                            )}
                                            {job.compensation && <span>{job.compensation}</span>}
                                            {posted && <span>Posted {posted}</span>}
                                            {currentStatus && (
                                                <span className="rounded bg-indigo-50 px-2 py-0.5 font-medium text-indigo-700">
                                                    {statuses[currentStatus] ?? currentStatus}
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    <div className="flex flex-col items-end gap-2">
                                        <a
                                            href={job.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className={secondaryButtonClass}
                                        >
                                            Open posting ↗
                                        </a>
                                    </div>
                                </div>

                                <div className="mt-3 border-t border-slate-100 pt-3">{statusButtons(job, currentStatus)}</div>
                            </article>
                        );
                    })}

                    <Pagination paginator={jobs} />
                </section>
            </div>

            {selectedJob && (
                <div className="fixed inset-0 z-30 flex justify-end bg-slate-900/30" onClick={() => visit({}, undefined)}>
                    <aside
                        className="flex h-full w-full max-w-2xl flex-col overflow-hidden bg-white shadow-xl"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <div className="flex items-start justify-between gap-4 border-b border-slate-200 p-5">
                            <div className="min-w-0">
                                <h2 className="text-lg font-semibold text-slate-900">{selectedJob.title}</h2>
                                <p className="text-sm text-slate-600">
                                    {selectedJob.company}
                                    {selectedJob.location ? ` · ${selectedJob.location}` : ''}
                                </p>
                                <p className="mt-1 text-xs text-slate-500">
                                    Source: {selectedJob.source} · First seen {formatDateTime(selectedJob.first_seen_at)}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={() => visit({}, undefined)}
                                className="cursor-pointer rounded-md px-2 py-1 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                                aria-label="Close"
                            >
                                ✕
                            </button>
                        </div>

                        <div className="flex-1 space-y-5 overflow-y-auto p-5">
                            <div className="flex flex-wrap gap-2">
                                <a href={selectedJob.url} target="_blank" rel="noreferrer" className={primaryButtonClass}>
                                    Open posting ↗
                                </a>
                                <button type="button" className={secondaryButtonClass}
                                    onClick={() => router.post(`/jobs/${selectedJob.id}/resume`)}>
                                    Prepare résumé
                                </button>
                                {selectedStatus === 'applied' && (
                                    <span className="inline-flex items-center rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700">
                                        Applied
                                    </span>
                                )}
                            </div>

                            <div>
                                <p className="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500">
                                    Track this job
                                </p>
                                {statusButtons(selectedJob, selectedStatus ?? undefined)}
                            </div>

                            <dl className="grid grid-cols-2 gap-3 text-sm">
                                <div>
                                    <dt className="text-xs text-slate-500">Arrangement</dt>
                                    <dd>{selectedJob.work_arrangement ?? 'Unspecified'}</dd>
                                </div>
                                <div>
                                    <dt className="text-xs text-slate-500">Compensation</dt>
                                    <dd>{selectedJob.compensation ?? 'Not listed'}</dd>
                                </div>
                                <div>
                                    <dt className="text-xs text-slate-500">Posted</dt>
                                    <dd>{formatDateTime(selectedJob.posted_at)}</dd>
                                </div>
                                <div>
                                    <dt className="text-xs text-slate-500">Apply domain</dt>
                                    <dd>{selectedJob.apply_domain ?? '—'}</dd>
                                </div>
                            </dl>

                            {selectedJob.tags && (
                                <div className="flex flex-wrap gap-1.5">
                                    {selectedJob.tags.split(',').map((tag) => (
                                        <span
                                            key={tag}
                                            className="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-600"
                                        >
                                            {tag.trim()}
                                        </span>
                                    ))}
                                </div>
                            )}

                            <div>
                                <p className="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500">
                                    Description
                                </p>
                                <div className="whitespace-pre-wrap text-sm leading-relaxed text-slate-700">
                                    {selectedJob.description || 'No description was captured for this posting.'}
                                </div>
                            </div>
                        </div>

                        {selectedStatus && (
                            <div className="border-t border-slate-200 p-4">
                                <button
                                    type="button"
                                    onClick={() => setStatus(selectedJob.id, selectedStatus)}
                                    className={dangerButtonClass}
                                >
                                    Clear status
                                </button>
                            </div>
                        )}
                    </aside>
                </div>
            )}
        </AppLayout>
    );
}
