import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { cardClass, primaryButtonClass, secondaryButtonClass, selectClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import type { RunDetail, RunSummary } from '../../types';

type SourceMeta = {
    name: string;
    group: string;
    requires_browser?: boolean;
    site_url?: string;
};

type Props = {
    runs: RunSummary[];
    selectedRun: RunDetail | null;
    providers: Record<string, string>;
    sources: Record<string, SourceMeta>;
    canInitiateScrapes: boolean;
};

const STATUS_STYLES: Record<string, string> = {
    queued: 'bg-slate-100 text-slate-700',
    running: 'bg-amber-50 text-amber-700',
    completed: 'bg-emerald-50 text-emerald-700',
    failed: 'bg-red-50 text-red-700',
};

const TYPE_LABELS: Record<string, string> = {
    ats_check: 'ATS check',
    ats_discovery: 'ATS discovery',
    source_scrape: 'Source scrape',
};

export default function Index({ runs, selectedRun, providers, sources, canInitiateScrapes }: Props) {
    const [checkAts, setCheckAts] = useState('all');
    const [checkLimit, setCheckLimit] = useState('');
    const [checkAllAges, setCheckAllAges] = useState(false);

    const [discoverAts, setDiscoverAts] = useState('all');
    const [discoverMaxPages, setDiscoverMaxPages] = useState('');

    const [sourceKey, setSourceKey] = useState('all');
    const [openBrowser, setOpenBrowser] = useState(true);
    const [awaitingUser, setAwaitingUser] = useState(false);

    const [busy, setBusy] = useState(false);
    const selectedSource = sourceKey === 'all' ? null : sources[sourceKey];
    const selectedNeedsBrowser = Boolean(selectedSource?.requires_browser);
    const siteUrl = selectedSource?.site_url?.trim() ?? '';
    const scrapingAllSources = sourceKey === 'all';

    // Keep the list and any open log fresh while runs are in flight.
    useEffect(() => {
        const interval = window.setInterval(() => {
            router.reload({ only: ['runs', 'selectedRun'] });
        }, 5000);

        return () => window.clearInterval(interval);
    }, []);

    const submit = (url: string, data: Record<string, string | number | boolean | null>) => {
        setBusy(true);
        router.post(url, data, {
            preserveScroll: true,
            onFinish: () => setBusy(false),
        });
    };

    const toggleLog = (runId: number) => {
        router.get(
            '/runs',
            selectedRun?.id === runId ? {} : { run: runId },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const sourceGroups = Object.entries(sources).reduce<Record<string, [string, SourceMeta][]>>((groups, entry) => {
        const group = entry[1].group;
        groups[group] = [...(groups[group] ?? []), entry];
        return groups;
    }, {});

    return (
        <AppLayout title="Scrape Monitor">
            <header className="mb-6">
                <h1 className="text-xl font-semibold text-slate-900">Scrape monitor</h1>
                <p className="text-sm text-slate-500">
                    {canInitiateScrapes
                        ? 'Kick off scrapes and watch the Python workers as they run. The list refreshes automatically.'
                        : 'Your feed updates from a daily scrape of each active ATS. Only admins can start a run manually.'}
                </p>
            </header>

            {!canInitiateScrapes ? (
                <section className={`${cardClass} mb-8 space-y-1 p-4`}>
                    <h2 className="font-semibold text-slate-900">Automatic scrapes</h2>
                    <p className="text-sm text-slate-600">
                        Each day, CareerSift checks every active ATS provider with your filters and adds matches to your
                        feed. Adjust filters under Settings.
                    </p>
                </section>
            ) : (
            <section className="mb-8 grid gap-4 lg:grid-cols-3">
                <form
                    className={`${cardClass} space-y-3 p-4`}
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit('/runs/ats-check', {
                            ats: checkAts,
                            limit: checkLimit ? Number(checkLimit) : null,
                            all_ages: checkAllAges,
                        });
                    }}
                >
                    <h2 className="font-semibold text-slate-900">Check ATS boards</h2>
                    <p className="text-xs text-slate-500">Re-scan known boards for one provider or all of them.</p>
                    <select
                        className={selectClass}
                        value={checkAts}
                        onChange={(e) => setCheckAts(e.target.value)}
                        aria-label="Provider to check"
                    >
                        <option value="all">ALL providers</option>
                        {Object.entries(providers).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <input
                        type="number"
                        min={1}
                        max={10000}
                        placeholder="Limit (optional)"
                        className={selectClass}
                        value={checkLimit}
                        onChange={(e) => setCheckLimit(e.target.value)}
                    />
                    <label className="flex items-center gap-2 text-sm text-slate-600">
                        <input
                            type="checkbox"
                            className="rounded border-slate-300"
                            checked={checkAllAges}
                            onChange={(e) => setCheckAllAges(e.target.checked)}
                        />
                        Include postings of any age
                    </label>
                    <button type="submit" disabled={busy || !checkAts} className={`${primaryButtonClass} w-full`}>
                        {checkAts === 'all' ? 'Start check (all)' : 'Start check'}
                    </button>
                </form>

                <form
                    className={`${cardClass} space-y-3 p-4`}
                    onSubmit={(e) => {
                        e.preventDefault();
                        submit('/runs/ats-discovery', {
                            ats: discoverAts,
                            max_pages: discoverMaxPages ? Number(discoverMaxPages) : null,
                        });
                    }}
                >
                    <h2 className="font-semibold text-slate-900">Discover boards</h2>
                    <p className="text-xs text-slate-500">Search for new company boards on one provider or all discoverable ones.</p>
                    <select
                        className={selectClass}
                        value={discoverAts}
                        onChange={(e) => setDiscoverAts(e.target.value)}
                        aria-label="Provider to discover"
                    >
                        <option value="all">ALL providers</option>
                        {Object.entries(providers).map(([key, label]) => (
                            <option key={key} value={key}>
                                {label}
                            </option>
                        ))}
                    </select>
                    <input
                        type="number"
                        min={1}
                        max={100}
                        placeholder="Max pages (optional)"
                        className={selectClass}
                        value={discoverMaxPages}
                        onChange={(e) => setDiscoverMaxPages(e.target.value)}
                    />
                    <button type="submit" disabled={busy || !discoverAts} className={`${primaryButtonClass} w-full`}>
                        {discoverAts === 'all' ? 'Start discovery (all)' : 'Start discovery'}
                    </button>
                </form>

                <form
                    className={`${cardClass} space-y-3 p-4 transition ${
                        awaitingUser
                            ? 'relative z-10 ring-4 ring-amber-400 ring-offset-2 ring-offset-amber-50 shadow-[0_0_0_9999px_rgba(15,23,42,0.45)]'
                            : ''
                    }`}
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (!scrapingAllSources && selectedNeedsBrowser && openBrowser && siteUrl && !awaitingUser) {
                            window.open(siteUrl, '_blank', 'noopener,noreferrer');
                            setAwaitingUser(true);
                            return;
                        }
                        if (awaitingUser) {
                            return;
                        }
                        submit('/runs/source', {
                            source: sourceKey,
                            headed: scrapingAllSources
                                ? false
                                : selectedNeedsBrowser
                                  ? openBrowser
                                  : false,
                        });
                    }}
                >
                    <h2 className="font-semibold text-slate-900">Scrape a source</h2>
                    <p className="text-xs text-slate-500">
                        Browser sources open the site home in a new tab, highlight this card, and wait for Yes before scraping.
                        API sources fetch JSON without a window. ALL queues every source (browser ones headless).
                    </p>
                    <select
                        className={selectClass}
                        value={sourceKey}
                        disabled={awaitingUser}
                        onChange={(e) => {
                            setSourceKey(e.target.value);
                            setAwaitingUser(false);
                        }}
                        aria-label="Source to scrape"
                    >
                        <option value="all">ALL sources</option>
                        {Object.entries(sourceGroups).map(([group, entries]) => (
                            <optgroup key={group} label={group.replace('_', ' ')}>
                                {entries.map(([key, meta]) => (
                                    <option key={key} value={key}>
                                        {meta.name}
                                        {meta.requires_browser ? ' (browser)' : ' (API)'}
                                    </option>
                                ))}
                            </optgroup>
                        ))}
                    </select>
                    {scrapingAllSources ? (
                        <p className="text-xs text-slate-500">
                            Queues every configured source. Browser sources run headless so they can all start without opening tabs.
                        </p>
                    ) : selectedNeedsBrowser ? (
                        <>
                            {siteUrl && (
                                <p className="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-600">
                                    Opens{' '}
                                    <a
                                        href={siteUrl}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="font-medium text-indigo-700 underline"
                                    >
                                        {siteUrl}
                                    </a>
                                    , then asks you to confirm Yes before scraping.
                                </p>
                            )}
                            <label className="flex items-start gap-2 text-sm text-slate-700">
                                <input
                                    type="checkbox"
                                    className="mt-0.5 rounded border-slate-300"
                                    checked={openBrowser}
                                    disabled={awaitingUser}
                                    onChange={(e) => {
                                        setOpenBrowser(e.target.checked);
                                        setAwaitingUser(false);
                                    }}
                                />
                                <span>
                                    Open site in a new browser tab and wait for Yes
                                    <span className="mt-0.5 block text-xs text-slate-500">
                                        Also runs Playwright headed locally (`php artisan queue:work
                                        --queue=default,browser`). Docker Horizon cannot show a window.
                                    </span>
                                </span>
                            </label>
                            {awaitingUser && (
                                <div
                                    className="space-y-3 rounded-lg border-2 border-amber-400 bg-amber-50 p-4 text-sm text-amber-950"
                                    role="alertdialog"
                                    aria-labelledby="scrape-confirm-title"
                                    aria-describedby="scrape-confirm-desc"
                                >
                                    <p id="scrape-confirm-title" className="font-semibold">
                                        Confirm scrape for {selectedSource?.name ?? sourceKey}?
                                    </p>
                                    <p id="scrape-confirm-desc" className="text-amber-900/90">
                                        The site tab is open. Finish cookies, login, or bot checks there, then choose Yes to start the scrape.
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            className={`${primaryButtonClass} min-w-24`}
                                            disabled={busy}
                                            onClick={() => {
                                                setAwaitingUser(false);
                                                submit('/runs/source', {
                                                    source: sourceKey,
                                                    headed: true,
                                                });
                                            }}
                                        >
                                            Yes
                                        </button>
                                        <button
                                            type="button"
                                            className={`${secondaryButtonClass} min-w-24`}
                                            onClick={() => setAwaitingUser(false)}
                                        >
                                            No
                                        </button>
                                        <button
                                            type="button"
                                            className={secondaryButtonClass}
                                            onClick={() => {
                                                if (siteUrl) {
                                                    window.open(siteUrl, '_blank', 'noopener,noreferrer');
                                                }
                                            }}
                                        >
                                            Re-open tab
                                        </button>
                                    </div>
                                </div>
                            )}
                        </>
                    ) : (
                        <p className="text-xs text-slate-500">
                            This source uses an API — no browser window will open.
                        </p>
                    )}
                    {!awaitingUser && (
                        <button type="submit" disabled={busy || !sourceKey} className={`${primaryButtonClass} w-full`}>
                            {scrapingAllSources
                                ? 'Scrape all sources'
                                : selectedNeedsBrowser && openBrowser
                                  ? 'Open site & wait'
                                  : 'Scrape source'}
                        </button>
                    )}
                </form>
            </section>
            )}

            <section className="grid gap-6 xl:grid-cols-[1fr_1fr]">
                <div className={`${cardClass} overflow-hidden`}>
                    <div className="border-b border-slate-200 px-4 py-3 font-semibold text-slate-900">Recent runs</div>
                    <ul className="divide-y divide-slate-100">
                        {runs.length === 0 && <li className="px-4 py-10 text-center text-sm text-slate-500">No runs yet.</li>}

                        {runs.map((run) => {
                            const isSelected = selectedRun?.id === run.id;

                            return (
                                <li key={run.id} className={`px-4 py-3 ${isSelected ? 'bg-indigo-50/50' : ''}`}>
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="text-sm font-medium text-slate-900">
                                                {TYPE_LABELS[run.type] ?? run.type}
                                                {run.target ? ` · ${run.target}` : ''}
                                            </p>
                                            <p className="text-xs text-slate-500">
                                                {run.created_ago ?? 'just now'}
                                                {run.triggered_by ? ` · ${run.triggered_by}` : ''}
                                                {run.duration_seconds !== null ? ` · ${run.duration_seconds}s` : ''}
                                            </p>
                                            <p className="mt-1 text-xs text-slate-600">
                                                {run.items_scanned !== null && `Scanned ${run.items_scanned}`}
                                                {run.jobs_found !== null && ` · Found ${run.jobs_found}`}
                                                {run.jobs_created !== null && ` · New ${run.jobs_created}`}
                                            </p>
                                            {run.error_message && (
                                                <p className="mt-1 text-xs text-red-600">{run.error_message}</p>
                                            )}
                                        </div>

                                        <div className="flex items-center gap-2">
                                            <span
                                                className={`rounded-full px-2 py-0.5 text-xs font-medium ${
                                                    STATUS_STYLES[run.status] ?? 'bg-slate-100 text-slate-700'
                                                }`}
                                            >
                                                {run.status}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => toggleLog(run.id)}
                                                className={secondaryButtonClass}
                                            >
                                                {isSelected ? 'Hide log' : 'View log'}
                                            </button>
                                        </div>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </div>

                <div className={`${cardClass} flex min-h-64 flex-col overflow-hidden`}>
                    <div className="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                        <span className="font-semibold text-slate-900">
                            {selectedRun ? `Log · run #${selectedRun.id}` : 'Log viewer'}
                        </span>
                        {selectedRun?.created_ago && (
                            <span className="text-xs text-slate-500">started {selectedRun.created_ago}</span>
                        )}
                    </div>
                    {selectedRun ? (
                        <pre className="max-h-[32rem] flex-1 overflow-auto bg-slate-950 p-4 text-xs leading-relaxed text-slate-100">
                            {selectedRun.output_log || 'No output captured yet.'}
                        </pre>
                    ) : (
                        <div className="flex flex-1 items-center justify-center p-10 text-sm text-slate-500">
                            Select a run to see its output.
                        </div>
                    )}
                </div>
            </section>
        </AppLayout>
    );
}
