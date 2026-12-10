import { Link, useForm } from '@inertiajs/react';
import { useState, type FormEvent, type KeyboardEvent } from 'react';
import { cardClass, inputClass, primaryButtonClass, secondaryButtonClass } from '../../Components/styles';
import AppLayout from '../../Layouts/AppLayout';
import type { SettingsForm, SourceGroupKey, SourceOption } from '../../types';

type Props = {
    settings: SettingsForm;
    defaults: {
        title_include_regex: string;
        title_exclude_regex: string;
    };
    groups: Record<SourceGroupKey, SourceOption[]>;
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

export default function Index({ settings, defaults, groups }: Props) {
    const form = useForm<SettingsForm>({
        ...settings,
        search_keywords: settings.search_keywords ?? [],
    });
    const [keywordDraft, setKeywordDraft] = useState('');

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.put('/settings', { preserveScroll: true });
    };

    const addKeyword = (raw: string) => {
        const value = raw.trim();
        if (value === '') {
            return;
        }

        const current = form.data.search_keywords;
        if (current.some((existing) => existing.toLowerCase() === value.toLowerCase())) {
            setKeywordDraft('');
            return;
        }

        form.setData('search_keywords', [...current, value]);
        setKeywordDraft('');
    };

    const removeKeyword = (value: string) => {
        if (form.data.search_keywords.length <= 1) {
            return;
        }

        form.setData(
            'search_keywords',
            form.data.search_keywords.filter((keyword) => keyword !== value),
        );
    };

    const onKeywordKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Enter' || event.key === ',') {
            event.preventDefault();
            addKeyword(keywordDraft);
        }
    };

    const toggleSource = (key: string, enabled: boolean) => {
        const current = form.data.enabled_sources;
        form.setData(
            'enabled_sources',
            enabled ? [...current, key] : current.filter((existing) => existing !== key),
        );
    };

    const setAllSources = (enabled: boolean) => {
        const everything = Object.values(groups)
            .flat()
            .map((source) => source.key);

        form.setData('enabled_sources', enabled ? everything : []);
    };

    return (
        <AppLayout title="Filters & Settings">
            <header className="mb-6">
                <h1 className="text-xl font-semibold text-slate-900">Filters & settings</h1>
                <p className="text-sm text-slate-500">
                    These rules are passed to the Python scrapers on every run. Keywords, remote/age, and sources are
                    shared with the{' '}
                    <Link href="/jobs" className="font-medium text-indigo-600 hover:text-indigo-500">
                        Job Feed
                    </Link>{' '}
                    filters.
                </p>
            </header>

            <form onSubmit={submit} className="grid gap-6 xl:grid-cols-2">
                <section className={`${cardClass} space-y-5 p-5`}>
                    <h2 className="font-semibold text-slate-900">Job filters</h2>

                    <div>
                        <label htmlFor="keyword-draft" className="mb-1 block text-sm font-medium text-slate-700">
                            Search keywords
                        </label>
                        <div className="mb-2 flex flex-wrap gap-1.5">
                            {form.data.search_keywords.map((keyword) => (
                                <button
                                    key={keyword}
                                    type="button"
                                    onClick={() => removeKeyword(keyword)}
                                    className="cursor-pointer rounded-md bg-slate-100 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-200"
                                    title="Remove keyword"
                                >
                                    {keyword} ×
                                </button>
                            ))}
                        </div>
                        <input
                            id="keyword-draft"
                            type="text"
                            placeholder="Add keyword and press Enter…"
                            className={inputClass}
                            value={keywordDraft}
                            onChange={(e) => setKeywordDraft(e.target.value)}
                            onKeyDown={onKeywordKeyDown}
                            onBlur={() => addKeyword(keywordDraft)}
                        />
                        {form.errors.search_keywords && (
                            <p className="mt-1 text-sm text-red-600">{form.errors.search_keywords}</p>
                        )}
                        <p className="mt-1 text-xs text-slate-500">
                            Used for board search URLs and title matching. Same list as Job Feed keywords.
                        </p>
                    </div>

                    <div className="space-y-2 text-sm text-slate-700">
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300"
                                checked={form.data.remote_only}
                                onChange={(e) => form.setData('remote_only', e.target.checked)}
                            />
                            Remote jobs only
                        </label>
                        <label className="flex items-center gap-2">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300"
                                checked={form.data.usa_only}
                                onChange={(e) => form.setData('usa_only', e.target.checked)}
                            />
                            US-based jobs only
                        </label>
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

                    <div>
                        <div className="mb-1 flex items-center justify-between">
                            <label htmlFor="title_include_regex" className="text-sm font-medium text-slate-700">
                                Title must match (regex)
                            </label>
                            <button
                                type="button"
                                onClick={() => form.setData('title_include_regex', defaults.title_include_regex)}
                                className="cursor-pointer text-xs font-medium text-indigo-600 hover:text-indigo-500"
                            >
                                Reset to default
                            </button>
                        </div>
                        <textarea
                            id="title_include_regex"
                            rows={3}
                            className={`${inputClass} font-mono text-xs`}
                            value={form.data.title_include_regex}
                            onChange={(e) => form.setData('title_include_regex', e.target.value)}
                        />
                        {form.errors.title_include_regex && (
                            <p className="mt-1 text-sm text-red-600">{form.errors.title_include_regex}</p>
                        )}
                    </div>

                    <div>
                        <div className="mb-1 flex items-center justify-between">
                            <label htmlFor="title_exclude_regex" className="text-sm font-medium text-slate-700">
                                Title must not match (regex)
                            </label>
                            <button
                                type="button"
                                onClick={() => form.setData('title_exclude_regex', defaults.title_exclude_regex)}
                                className="cursor-pointer text-xs font-medium text-indigo-600 hover:text-indigo-500"
                            >
                                Reset to default
                            </button>
                        </div>
                        <textarea
                            id="title_exclude_regex"
                            rows={3}
                            className={`${inputClass} font-mono text-xs`}
                            value={form.data.title_exclude_regex}
                            onChange={(e) => form.setData('title_exclude_regex', e.target.value)}
                        />
                        {form.errors.title_exclude_regex && (
                            <p className="mt-1 text-sm text-red-600">{form.errors.title_exclude_regex}</p>
                        )}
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
                        Saving only changes filters. Use the Scrape Monitor to run a scrape with the new rules.
                    </p>
                    <div className="flex gap-2">
                        <button
                            type="button"
                            onClick={() => form.reset()}
                            className={secondaryButtonClass}
                        >
                            Discard changes
                        </button>
                        <button type="submit" disabled={form.processing} className={primaryButtonClass}>
                            {form.processing ? 'Saving…' : 'Save settings'}
                        </button>
                    </div>
                </div>
            </form>
        </AppLayout>
    );
}
