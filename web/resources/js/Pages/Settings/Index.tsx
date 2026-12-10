import { Link, useForm, usePoll } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type KeyboardEvent } from 'react';
import { cardClass, inputClass, primaryButtonClass, secondaryButtonClass, selectClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import type { FirstScrapeProgress, SettingsForm, SourceGroupKey, SourceOption } from '../../types';

type Props = {
    settings: SettingsForm;
    defaults: {
        search_keywords: string[];
        title_include_keywords: string[];
        title_exclude_keywords: string[];
    };
    groups: Record<SourceGroupKey, SourceOption[]>;
    states: Record<string, string>;
    workArrangementOptions: string[];
    canStartFirstAtsScrape?: boolean;
    firstScrapeProgress?: FirstScrapeProgress | null;
};

const GROUP_META: { key: SourceGroupKey; label: string; hint: string }[] = [
    { key: 'api', label: 'API sources', hint: 'Fast JSON endpoints. No browser needed.' },
    { key: 'public_browser', label: 'Public browser sources', hint: 'Rendered with Playwright on the browser queue.' },
    {
        key: 'auth_browser',
        label: 'Logged-in browser sources',
        hint: 'Requires a saved login in scraper/.pw_profile.',
    },
];

type KeywordField = 'search_keywords' | 'title_include_keywords' | 'title_exclude_keywords';

export default function Index({
    settings,
    defaults,
    groups,
    states,
    workArrangementOptions,
    canStartFirstAtsScrape = false,
    firstScrapeProgress = null,
}: Props) {
    const form = useForm<SettingsForm>({
        ...settings,
        location_code: settings.location_code ?? (settings.usa_only ? 'US' : ''),
        work_arrangements: settings.work_arrangements ?? (settings.remote_only === false
            ? workArrangementOptions
            : ['Remote']),
        search_keywords: settings.search_keywords ?? [],
        title_include_keywords: settings.title_include_keywords ?? [],
        title_exclude_keywords: settings.title_exclude_keywords ?? [],
    });
    const [drafts, setDrafts] = useState<Record<KeywordField, string>>({
        search_keywords: '',
        title_include_keywords: '',
        title_exclude_keywords: '',
    });

    const scrapeInFlight = Boolean(firstScrapeProgress && !firstScrapeProgress.done);
    const { start: startProgressPoll, stop: stopProgressPoll } = usePoll(
        3000,
        { only: ['firstScrapeProgress', 'canStartFirstAtsScrape'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (scrapeInFlight) {
            startProgressPoll();
            return () => stopProgressPoll();
        }

        stopProgressPoll();
        return undefined;
    }, [scrapeInFlight, startProgressPoll, stopProgressPoll]);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put('/settings', { preserveScroll: true });
    };

    const submitFirstScrape = () => {
        form.post('/settings/first-scrape', { preserveScroll: true });
    };

    const addKeyword = (field: KeywordField, raw: string, { requireOne = false } = {}) => {
        const value = raw.trim();
        if (value === '') {
            return;
        }

        const current = form.data[field];
        if (current.some((existing) => existing.toLowerCase() === value.toLowerCase())) {
            setDrafts((prev) => ({ ...prev, [field]: '' }));
            return;
        }

        form.setData(field, [...current, value]);
        setDrafts((prev) => ({ ...prev, [field]: '' }));
        void requireOne;
    };

    const removeKeyword = (field: KeywordField, value: string, { requireOne = false } = {}) => {
        if (requireOne && form.data[field].length <= 1) {
            return;
        }

        form.setData(
            field,
            form.data[field].filter((keyword) => keyword !== value),
        );
    };

    const onKeywordKeyDown = (field: KeywordField, event: KeyboardEvent<HTMLInputElement>, requireOne = false) => {
        if (event.key === 'Enter' || event.key === ',') {
            event.preventDefault();
            addKeyword(field, drafts[field], { requireOne });
        }
    };

    const toggleSource = (key: string, enabled: boolean) => {
        const current = form.data.enabled_sources;
        form.setData(
            'enabled_sources',
            enabled ? [...current, key] : current.filter((existing) => existing !== key),
        );
    };

    const toggleWorkArrangement = (value: string, enabled: boolean) => {
        const current = form.data.work_arrangements;
        if (enabled) {
            form.setData('work_arrangements', [...current, value]);
            return;
        }

        if (current.length <= 1) {
            return;
        }

        form.setData(
            'work_arrangements',
            current.filter((existing) => existing !== value),
        );
    };

    const setAllSources = (enabled: boolean) => {
        const everything = Object.values(groups)
            .flat()
            .map((source) => source.key);

        form.setData('enabled_sources', enabled ? everything : []);
    };

    const keywordEditor = (
        field: KeywordField,
        label: string,
        hint: string,
        { requireOne = false }: { requireOne?: boolean } = {},
    ) => (
        <div>
            <div className="mb-1 flex items-center justify-between gap-2">
                <label htmlFor={`${field}-draft`} className="text-sm font-medium text-slate-700">
                    {label}
                </label>
                <button
                    type="button"
                    onClick={() => form.setData(field, defaults[field])}
                    className="cursor-pointer text-xs font-medium text-indigo-600 hover:text-indigo-500"
                >
                    Reset to default
                </button>
            </div>
            <div className="mb-2 flex flex-wrap gap-1.5">
                {form.data[field].map((keyword) => (
                    <button
                        key={keyword}
                        type="button"
                        onClick={() => removeKeyword(field, keyword, { requireOne })}
                        className="cursor-pointer rounded-md bg-slate-100 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-200"
                        title="Remove"
                    >
                        {keyword} ×
                    </button>
                ))}
                {form.data[field].length === 0 && (
                    <span className="text-xs text-slate-400">None yet — add terms below.</span>
                )}
            </div>
            <input
                id={`${field}-draft`}
                type="text"
                placeholder="Add term and press Enter…"
                className={inputClass}
                value={drafts[field]}
                onChange={(e) => setDrafts((prev) => ({ ...prev, [field]: e.target.value }))}
                onKeyDown={(e) => onKeywordKeyDown(field, e, requireOne)}
                onBlur={() => addKeyword(field, drafts[field], { requireOne })}
            />
            {form.errors[field] && <p className="mt-1 text-sm text-red-600">{form.errors[field]}</p>}
            <p className="mt-1 text-xs text-slate-500">{hint}</p>
        </div>
    );

    return (
        <AppLayout title="Job Scraper Filter">
            <header className="mb-6">
                <h1 className="text-xl font-semibold text-slate-900">Job Scraper Filter</h1>
                <p className="text-sm text-slate-500">
                    Choose what scrapers collect on the next daily run. Results show up on the{' '}
                    <Link href="/jobs" className="font-medium text-indigo-600 hover:text-indigo-500">
                        Job Feed
                    </Link>
                    .
                </p>
            </header>

            {canStartFirstAtsScrape && (
                <div className={`${cardClass} mb-6 border-indigo-200 bg-indigo-50/60 p-4`}>
                    <p className="text-sm font-medium text-indigo-950">One-time ATS scrape available</p>
                    <p className="mt-1 text-sm text-indigo-900/80">
                        Add your keywords and filters below, then hit Submit to scrape. Regular accounts get this once;
                        afterward matching continues on the daily schedule.
                    </p>
                </div>
            )}

            {firstScrapeProgress && (
                <div className={`${cardClass} mb-6 space-y-3 p-4`} aria-live="polite">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <p className="text-sm font-medium text-slate-900">
                            {firstScrapeProgress.done ? 'First ATS scrape finished' : 'First ATS scrape in progress'}
                        </p>
                        <p className="text-xs text-slate-500">
                            {firstScrapeProgress.completed + firstScrapeProgress.failed}/{firstScrapeProgress.total}{' '}
                            providers · {firstScrapeProgress.jobs_found.toLocaleString()} jobs found
                        </p>
                    </div>
                    <div
                        className="h-2.5 overflow-hidden rounded-full bg-slate-100"
                        role="progressbar"
                        aria-valuemin={0}
                        aria-valuemax={100}
                        aria-valuenow={firstScrapeProgress.percent}
                        aria-label="First ATS scrape progress"
                    >
                        <div
                            className={`h-full rounded-full transition-[width] duration-500 ${
                                firstScrapeProgress.done ? 'bg-emerald-600' : 'bg-indigo-600'
                            }`}
                            style={{ width: `${firstScrapeProgress.percent}%` }}
                        />
                    </div>
                    <p className="text-xs text-slate-500">
                        {firstScrapeProgress.done
                            ? firstScrapeProgress.failed > 0
                                ? `Done with ${firstScrapeProgress.failed} failed provider run${firstScrapeProgress.failed === 1 ? '' : 's'}. Check Job Feed for matches.`
                                : 'Done. Check Job Feed for matches from this scrape.'
                            : `${firstScrapeProgress.running} running · ${firstScrapeProgress.queued} queued`}
                    </p>
                </div>
            )}

            <form onSubmit={submit} className="grid gap-6 xl:grid-cols-2">
                <section className={`${cardClass} space-y-5 p-5`}>
                    <h2 className="font-semibold text-slate-900">Collection rules</h2>

                    {keywordEditor(
                        'search_keywords',
                        'Search keywords',
                        'Optional. Used for board/ATS search queries. Leave empty to skip keyword search terms.',
                    )}

                    {keywordEditor(
                        'title_include_keywords',
                        'Title must include',
                        'Optional. Keep a job if the title contains any of these terms (e.g. engineering manager). Leave empty to allow any title.',
                    )}

                    {keywordEditor(
                        'title_exclude_keywords',
                        'Title must not include',
                        'Optional. Drop a job if the title contains any of these terms. Clear “manager” here if you want engineering manager roles.',
                    )}

                    <div>
                        <label htmlFor="location_code" className="mb-1 block text-sm font-medium text-slate-700">
                            Location
                        </label>
                        <select
                            id="location_code"
                            className={selectClass}
                            value={form.data.location_code}
                            onChange={(e) => form.setData('location_code', e.target.value)}
                            autoComplete="address-level1"
                        >
                            <option value="">Anywhere</option>
                            <option value="US">United States (any state)</option>
                            {Object.entries(states).map(([code, name]) => (
                                <option key={code} value={code}>
                                    {name}
                                </option>
                            ))}
                        </select>
                        {form.errors.location_code && (
                            <p className="mt-1 text-sm text-red-600">{form.errors.location_code}</p>
                        )}
                        <p className="mt-1 text-xs text-slate-500">
                            Prefer jobs in this state when a listing includes a location. Remote US roles still match when
                            Remote is enabled below.
                        </p>
                    </div>

                    <div>
                        <p className="mb-2 text-sm font-medium text-slate-700">Work arrangement</p>
                        <div className="flex flex-wrap gap-3 text-sm text-slate-700">
                            {workArrangementOptions.map((option) => (
                                <label key={option} className="flex items-center gap-2">
                                    <input
                                        type="checkbox"
                                        className="rounded border-slate-300"
                                        checked={form.data.work_arrangements.includes(option)}
                                        onChange={(e) => toggleWorkArrangement(option, e.target.checked)}
                                    />
                                    {option}
                                </label>
                            ))}
                        </div>
                        {form.errors.work_arrangements && (
                            <p className="mt-1 text-sm text-red-600">{form.errors.work_arrangements}</p>
                        )}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor="max_post_age_days" className="mb-1 block text-sm font-medium text-slate-700">
                                Max post age (days)
                            </label>
                            <input
                                id="max_post_age_days"
                                type="number"
                                min={1}
                                max={365}
                                className={inputClass}
                                value={form.data.max_post_age_days}
                                onChange={(e) => form.setData('max_post_age_days', Number(e.target.value))}
                            />
                            {form.errors.max_post_age_days && (
                                <p className="mt-1 text-sm text-red-600">{form.errors.max_post_age_days}</p>
                            )}
                        </div>
                        <div>
                            <label htmlFor="max_workers" className="mb-1 block text-sm font-medium text-slate-700">
                                Max workers
                            </label>
                            <input
                                id="max_workers"
                                type="number"
                                min={1}
                                max={64}
                                className={inputClass}
                                value={form.data.max_workers}
                                onChange={(e) => form.setData('max_workers', Number(e.target.value))}
                            />
                            {form.errors.max_workers && (
                                <p className="mt-1 text-sm text-red-600">{form.errors.max_workers}</p>
                            )}
                        </div>
                    </div>
                </section>

                <section className={`${cardClass} space-y-5 p-5`}>
                    <div className="flex items-center justify-between">
                        <h2 className="font-semibold text-slate-900">Enabled sources</h2>
                        <div className="flex gap-2">
                            <button type="button" onClick={() => setAllSources(true)} className={secondaryButtonClass}>
                                Enable all
                            </button>
                            <button type="button" onClick={() => setAllSources(false)} className={secondaryButtonClass}>
                                Disable all
                            </button>
                        </div>
                    </div>

                    {GROUP_META.map((group) => {
                        const sources = groups[group.key] ?? [];

                        if (sources.length === 0) {
                            return null;
                        }

                        return (
                            <div key={group.key}>
                                <p className="text-sm font-medium text-slate-900">{group.label}</p>
                                <p className="mb-2 text-xs text-slate-500">{group.hint}</p>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {sources.map((source) => (
                                        <label
                                            key={source.key}
                                            className="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700 hover:bg-slate-50"
                                        >
                                            <input
                                                type="checkbox"
                                                className="rounded border-slate-300"
                                                checked={form.data.enabled_sources.includes(source.key)}
                                                onChange={(e) => toggleSource(source.key, e.target.checked)}
                                            />
                                            {source.name}
                                        </label>
                                    ))}
                                </div>
                            </div>
                        );
                    })}

                    {form.errors.enabled_sources && (
                        <p className="text-sm text-red-600">{form.errors.enabled_sources}</p>
                    )}
                </section>

                <div className="flex items-center justify-between gap-4 xl:col-span-2">
                    <p className="text-xs text-slate-500">
                        {canStartFirstAtsScrape
                            ? 'Save keeps your rules for the daily schedule. Submit to scrape starts your one-time ATS kickoff now.'
                            : 'Saving updates the next daily scrape. Matching jobs appear on Job Feed afterward.'}
                    </p>
                    <div className="flex flex-wrap justify-end gap-2">
                        <button
                            type="button"
                            onClick={() => form.reset()}
                            className={secondaryButtonClass}
                        >
                            Discard changes
                        </button>
                        <button type="submit" disabled={form.processing} className={secondaryButtonClass}>
                            {form.processing && !canStartFirstAtsScrape ? 'Saving…' : 'Save scraper filter'}
                        </button>
                        {canStartFirstAtsScrape && (
                            <button
                                type="button"
                                disabled={form.processing || scrapeInFlight}
                                className={primaryButtonClass}
                                onClick={submitFirstScrape}
                            >
                                {form.processing ? 'Starting…' : 'Submit to scrape'}
                            </button>
                        )}
                    </div>
                </div>
            </form>
        </AppLayout>
    );
}
